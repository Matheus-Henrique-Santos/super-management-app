<?php

use App\Models\Invitation;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
    $this->manager = User::factory()->for($this->tenant)->manager()->create(['name' => 'Gil Gestor']);
    $this->operator = User::factory()->for($this->tenant)->operator()->create(['name' => 'Otto Operador']);
});

it('requires authentication for team pages', function () {
    $this->get(route('team.index'))->assertRedirect(route('login'));
    $this->post(route('team.invitations.store'), ['email' => 'x@example.com', 'role' => 'operator'])->assertRedirect(route('login'));
});

it('shows the team with management controls to owners', function () {
    $this->actingAs($this->owner)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSeeInOrder(['Gil Gestor', 'Olga Dona', 'Otto Operador'])
        ->assertSee(route('team.invitations.store'), escape: false)
        ->assertSee(route('team.members.update', $this->operator), escape: false);
});

it('shows the team read-only to managers', function () {
    $this->actingAs($this->manager)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('Olga Dona')
        ->assertSee('Proprietário')
        ->assertDontSee(route('team.invitations.store'), escape: false)
        ->assertDontSee(route('team.members.destroy', $this->operator), escape: false);
});

it('forbids managers from changing the team', function () {
    $invitation = Invitation::factory()->for($this->tenant)->create();
    $this->actingAs($this->manager);

    $this->post(route('team.invitations.store'), ['email' => 'novo@example.com', 'role' => 'operator'])->assertForbidden();
    $this->delete(route('team.invitations.destroy', $invitation))->assertForbidden();
    $this->patch(route('team.members.update', $this->operator), ['role' => 'manager'])->assertForbidden();
    $this->delete(route('team.members.destroy', $this->operator))->assertForbidden();

    expect($this->operator->fresh()->role->value)->toBe('operator')
        ->and(Invitation::withoutTenancy()->whereKey($invitation->id)->exists())->toBeTrue();
});

it('forbids operators from every team page', function () {
    $this->actingAs($this->operator);

    $this->get(route('team.index'))->assertForbidden();
    $this->post(route('team.invitations.store'), ['email' => 'novo@example.com', 'role' => 'owner'])->assertForbidden();
    $this->patch(route('team.members.update', $this->operator), ['role' => 'owner'])->assertForbidden();

    expect($this->operator->fresh()->role->value)->toBe('operator')
        ->and(Invitation::withoutTenancy()->count())->toBe(0);
});

it('only shows the team link to roles that can see the team', function () {
    $this->actingAs($this->manager)->get(route('dashboard'))->assertSee(route('team.index'), escape: false);
    $this->actingAs($this->operator)->get(route('dashboard'))->assertDontSee(route('team.index'), escape: false);
});

it('never lists members or invitations of another company', function () {
    $other = Tenant::factory()->create();
    User::factory()->for($other)->owner()->create(['name' => 'Estranho Externo']);
    Invitation::factory()->for($other)->create(['email' => 'segredo@example.com']);

    $this->actingAs($this->owner)
        ->get(route('team.index'))
        ->assertOk()
        ->assertDontSee('Estranho Externo')
        ->assertDontSee('segredo@example.com');
});

it('treats members and invitations of another company as missing', function () {
    $other = Tenant::factory()->create();
    $stranger = User::factory()->for($other)->owner()->create();
    $foreignInvitation = Invitation::factory()->for($other)->create();

    $this->actingAs($this->owner);

    $this->patch(route('team.members.update', $stranger), ['role' => 'operator'])->assertNotFound();
    $this->delete(route('team.members.destroy', $stranger))->assertNotFound();
    $this->delete(route('team.invitations.destroy', $foreignInvitation))->assertNotFound();

    expect($stranger->fresh()?->role->value)->toBe('owner')
        ->and(Invitation::withoutTenancy()->whereKey($foreignInvitation->id)->exists())->toBeTrue();
});
