<?php

use App\Enums\TenantRole;
use App\Models\Invitation;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Notification::fake();

    $this->tenant = Tenant::factory()->create(['name' => 'Distribuidora Norte']);
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
});

function sentInvitationUrl(string $email): string
{
    $url = null;

    Notification::assertSentOnDemand(TeamInvitation::class, function (TeamInvitation $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url) {
        if ($notifiable->routeNotificationFor('mail') !== $email) {
            return false;
        }

        $url = $notification->acceptUrl;

        return true;
    });

    return $url;
}

function acceptForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Nina Nova',
        'password' => 'senha-forte-123',
        'password_confirmation' => 'senha-forte-123',
    ], $overrides);
}

it('lets an owner invite someone and e-mails a signed link', function () {
    $this->actingAs($this->owner)
        ->post(route('team.invitations.store'), ['email' => ' Nina@Example.com ', 'role' => 'manager'])
        ->assertRedirect(route('team.index'))
        ->assertSessionHasNoErrors();

    $invitation = Invitation::sole();

    expect($invitation->tenant_id)->toBe($this->tenant->id)
        ->and($invitation->email)->toBe('nina@example.com')
        ->and($invitation->role)->toBe(TenantRole::Manager)
        ->and($invitation->invited_by_id)->toBe($this->owner->id)
        ->and($invitation->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)))->toBeTrue();

    $url = sentInvitationUrl('nina@example.com');

    expect($url)->toContain('/convites/'.$invitation->id)->toContain('signature=');

    $this->get(route('team.index'))->assertSee('nina@example.com')->assertSee('Gestor');
});

it('describes the company, inviter and role in the e-mail', function () {
    $this->actingAs($this->owner)->post(route('team.invitations.store'), ['email' => 'nina@example.com', 'role' => 'operator']);

    Notification::assertSentOnDemand(TeamInvitation::class, function (TeamInvitation $notification, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $notification->toMail($notifiable);

        return $channels === ['mail']
            && str_contains($mail->subject, 'Distribuidora Norte')
            && str_contains(implode(' ', $mail->introLines), 'Olga Dona convidou você para a equipe Distribuidora Norte como Operador')
            && $mail->actionUrl === $notification->acceptUrl;
    });
});

it('rejects invitations to e-mails that already have an account', function () {
    $someoneElse = User::factory()->create(['email' => 'ja@example.com']);

    $this->actingAs($this->owner)
        ->post(route('team.invitations.store'), ['email' => 'JA@example.com', 'role' => 'operator'])
        ->assertSessionHasErrors('email');

    expect(Invitation::withoutTenancy()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('rejects an unknown role', function () {
    $this->actingAs($this->owner)
        ->post(route('team.invitations.store'), ['email' => 'nina@example.com', 'role' => 'admin'])
        ->assertSessionHasErrors('role');

    expect(Invitation::withoutTenancy()->count())->toBe(0);
});

it('replaces a previous invitation to the same address', function () {
    $this->actingAs($this->owner);
    $this->post(route('team.invitations.store'), ['email' => 'nina@example.com', 'role' => 'operator']);
    $firstUrl = sentInvitationUrl('nina@example.com');

    $this->post(route('team.invitations.store'), ['email' => 'nina@example.com', 'role' => 'manager']);

    expect(Invitation::sole()->role)->toBe(TenantRole::Manager);

    auth()->logout();
    $this->get($firstUrl)->assertNotFound();
});

it('creates the user in the inviting company with the invited role', function () {
    $this->actingAs($this->owner)->post(route('team.invitations.store'), ['email' => 'nina@example.com', 'role' => 'manager']);
    $url = sentInvitationUrl('nina@example.com');
    auth()->logout();

    $this->get($url)
        ->assertOk()
        ->assertSee('Distribuidora Norte')
        ->assertSee('nina@example.com')
        ->assertSee('Gestor');

    $this->post($url, acceptForm(['tenant_id' => 999, 'role' => 'owner', 'email' => 'outro@example.com']))
        ->assertRedirect(route('dashboard'));

    $user = User::query()->where('email', 'nina@example.com')->sole();

    expect($user->tenant_id)->toBe($this->tenant->id)
        ->and($user->role)->toBe(TenantRole::Manager)
        ->and($user->name)->toBe('Nina Nova')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('senha-forte-123', $user->password))->toBeTrue()
        ->and(User::query()->where('email', 'outro@example.com')->exists())->toBeFalse()
        ->and(Invitation::withoutTenancy()->sole()->accepted_at)->not->toBeNull();

    $this->assertAuthenticatedAs($user);
    $this->get(route('team.index'))->assertOk()->assertSee('Olga Dona');
});

it('validates the acceptance form', function () {
    $invitation = Invitation::factory()->for($this->tenant)->create();
    $url = $invitation->acceptUrl();

    $this->from($url)->post($url, acceptForm(['password_confirmation' => 'outra-coisa']))
        ->assertRedirect($url)
        ->assertSessionHasErrors('password');

    expect(User::count())->toBe(1);
});

it('cannot be used twice', function () {
    $invitation = Invitation::factory()->for($this->tenant)->create(['email' => 'nina@example.com']);
    $url = $invitation->acceptUrl();

    $this->post($url, acceptForm())->assertRedirect(route('dashboard'));
    auth()->logout();

    $this->get($url)->assertStatus(410)->assertSee('Convite indisponível');
    $this->post($url, acceptForm(['name' => 'Impostor']))->assertStatus(410);

    expect(User::query()->where('email', 'nina@example.com')->count())->toBe(1);
});

it('rejects a link whose signature has expired', function () {
    $invitation = Invitation::factory()->for($this->tenant)->create();
    $url = $invitation->acceptUrl();

    $this->travel(Invitation::VALID_FOR_DAYS + 1)->days();

    $this->get($url)->assertForbidden();
    $this->post($url, acceptForm())->assertForbidden();

    expect(User::count())->toBe(1);
});

it('rejects an expired invitation even with a valid signature', function () {
    $invitation = Invitation::factory()->for($this->tenant)->expired()->create();
    $url = URL::temporarySignedRoute('invitations.accept', now()->addDay(), ['invitation' => $invitation->id]);

    $this->get($url)->assertStatus(410);
    $this->post($url, acceptForm())->assertStatus(410);

    expect(User::count())->toBe(1);
});

it('rejects tampered links', function () {
    $mine = Invitation::factory()->for($this->tenant)->create();
    $other = Invitation::factory()->for($this->tenant)->create();

    $tampered = str_replace("/convites/{$mine->id}?", "/convites/{$other->id}?", $mine->acceptUrl());

    $this->get($tampered)->assertForbidden();
    $this->post($tampered, acceptForm())->assertForbidden();
    $this->get(route('invitations.accept', $mine))->assertForbidden();

    expect(User::count())->toBe(1);
});

it('stops working once revoked', function () {
    $invitation = Invitation::factory()->for($this->tenant)->create(['email' => 'nina@example.com']);
    $url = $invitation->acceptUrl();

    $this->actingAs($this->owner)
        ->delete(route('team.invitations.destroy', $invitation))
        ->assertRedirect(route('team.index'));
    auth()->logout();

    $this->get($url)->assertNotFound();
    $this->post($url, acceptForm())->assertStatus(410);

    expect(User::query()->where('email', 'nina@example.com')->exists())->toBeFalse();
});

it('refuses to accept when the e-mail got an account in the meantime', function () {
    $invitation = Invitation::factory()->for($this->tenant)->create(['email' => 'nina@example.com']);
    User::factory()->create(['email' => 'nina@example.com']);

    $this->post($invitation->acceptUrl(), acceptForm())
        ->assertStatus(410)
        ->assertSee('Já existe uma conta com este e-mail.');

    expect(Invitation::withoutTenancy()->sole()->accepted_at)->toBeNull();
});
