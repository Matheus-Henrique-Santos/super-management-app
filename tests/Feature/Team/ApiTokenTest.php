<?php

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\IssueApiToken;
use App\Actions\Team\RemoveMember;
use App\Enums\ApiAbility;
use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
    $this->manager = User::factory()->for($this->tenant)->manager()->create();
    $this->operator = User::factory()->for($this->tenant)->operator()->create();
});

it('lets owners issue a token whose secret is shown once and stored only as a hash', function () {
    $this->actingAs($this->owner);

    $response = $this->post(route('team.tokens.store'), [
        'name' => 'ERP da matriz',
        'abilities' => ['catalog:read', 'stock:read'],
        'expires_in_days' => 90,
    ]);

    $response->assertRedirect(route('team.tokens.index'));
    $plain = session('plainTextToken');

    // "<id>|sg_<secret>": the prefix lets secret scanners spot a leaked token.
    expect($plain)->toMatch('/^\d+\|sg_\w+$/');

    $token = PersonalAccessToken::query()->sole();
    [, $secret] = explode('|', $plain, 2);

    expect($token->name)->toBe('ERP da matriz')
        ->and($token->abilities)->toBe(['catalog:read', 'stock:read'])
        ->and($token->token)->toBe(hash('sha256', $secret))
        ->and($token->tokenable->is($this->owner))->toBeTrue()
        ->and($token->expires_at->isSameDay(now()->addDays(90)))->toBeTrue();

    $this->get(route('team.tokens.index'))->assertOk()->assertSee($plain);

    $this->get(route('team.tokens.index'))
        ->assertOk()
        ->assertSee('ERP da matriz')
        ->assertDontSee($secret);
});

it('issues tokens without expiry when none is chosen', function () {
    $this->actingAs($this->owner)
        ->post(route('team.tokens.store'), ['name' => 'Planilha', 'abilities' => ['purchasing:read']])
        ->assertSessionHasNoErrors();

    expect(PersonalAccessToken::query()->sole()->expires_at)->toBeNull();
});

it('rejects tokens without abilities, with unknown ones or with the wildcard', function (array $payload, string $errorKey) {
    $this->actingAs($this->owner)
        ->post(route('team.tokens.store'), ['name' => 'Integração', ...$payload])
        ->assertSessionHasErrors($errorKey);

    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'no abilities' => [[], 'abilities'],
    'unknown ability' => [['abilities' => ['stock:write']], 'abilities.0'],
    'wildcard' => [['abilities' => ['*']], 'abilities.0'],
    'odd expiry' => [['abilities' => ['stock:read'], 'expires_in_days' => 7], 'expires_in_days'],
]);

it('keeps token management away from managers and operators', function (string $member) {
    $this->actingAs($this->{$member});

    $this->get(route('team.tokens.index'))->assertForbidden();
    $this->post(route('team.tokens.store'), ['name' => 'X', 'abilities' => ['stock:read']])->assertForbidden();

    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with(['manager', 'operator']);

it('refuses to issue tokens for non-owners even when called directly', function () {
    app(IssueApiToken::class)->handle($this->manager, 'X', [ApiAbility::StockRead]);
})->throws(InvalidArgumentException::class);

it('lets owners revoke a token of their company', function () {
    $token = $this->owner->createToken('Antigo', ['stock:read'])->accessToken;

    $this->actingAs($this->owner)
        ->delete(route('team.tokens.destroy', $token))
        ->assertRedirect(route('team.tokens.index'));

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('never shows or revokes tokens of another company', function () {
    $otherTenant = Tenant::factory()->create();
    $otherOwner = User::factory()->for($otherTenant)->owner()->create();
    $foreign = $otherOwner->createToken('Integração alheia', ['stock:read'])->accessToken;

    $this->actingAs($this->owner);

    $this->get(route('team.tokens.index'))->assertOk()->assertDontSee('Integração alheia');
    $this->delete(route('team.tokens.destroy', $foreign))->assertNotFound();

    expect(PersonalAccessToken::query()->whereKey($foreign->id)->exists())->toBeTrue();
});

it('revokes the tokens of a member who stops being an owner or leaves', function () {
    $secondOwner = User::factory()->for($this->tenant)->owner()->create();
    $secondOwner->createToken('Do segundo dono', ['stock:read']);
    $this->owner->createToken('Do primeiro dono', ['stock:read']);

    $this->actingAs($this->owner);

    app(ChangeMemberRole::class)->handle($secondOwner, TenantRole::Manager);
    expect($secondOwner->tokens()->count())->toBe(0)
        ->and($this->owner->tokens()->count())->toBe(1);

    $thirdOwner = User::factory()->for($this->tenant)->owner()->create();
    $thirdOwner->createToken('Do terceiro dono', ['stock:read']);
    app(RemoveMember::class)->handle($thirdOwner);

    expect(PersonalAccessToken::query()->pluck('name')->all())->toBe(['Do primeiro dono']);
});

it('links the token screen from the team page for owners only', function () {
    $this->actingAs($this->owner)->get(route('team.index'))->assertSee(route('team.tokens.index'), escape: false);
    $this->actingAs($this->manager)->get(route('team.index'))->assertDontSee(route('team.tokens.index'), escape: false);
});
