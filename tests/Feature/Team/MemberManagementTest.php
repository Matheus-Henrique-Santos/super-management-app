<?php

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\RemoveMember;
use App\Enums\TenantRole;
use App\Exceptions\TeamRuleViolation;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
    $this->operator = User::factory()->for($this->tenant)->operator()->create(['name' => 'Otto Operador']);
});

it('lets an owner change a member role', function () {
    $this->actingAs($this->owner)
        ->patch(route('team.members.update', $this->operator), ['role' => 'manager'])
        ->assertRedirect(route('team.index'))
        ->assertSessionHas('status', 'Otto Operador agora é Gestor.');

    expect($this->operator->fresh()->role)->toBe(TenantRole::Manager);
});

it('validates the new role', function () {
    $this->actingAs($this->owner)
        ->patch(route('team.members.update', $this->operator), ['role' => 'superuser'])
        ->assertSessionHasErrors('role');

    expect($this->operator->fresh()->role)->toBe(TenantRole::Operator);
});

it('lets an owner remove a member', function () {
    $this->actingAs($this->owner)
        ->delete(route('team.members.destroy', $this->operator))
        ->assertRedirect(route('team.index'));

    expect(User::find($this->operator->id))->toBeNull();
});

it('does not let the last owner step down or leave', function () {
    $this->actingAs($this->owner);

    $this->patch(route('team.members.update', $this->owner), ['role' => 'manager'])
        ->assertRedirect(route('team.index'))
        ->assertSessionHasErrors(['team' => 'A empresa precisa de pelo menos um proprietário. Promova outra pessoa antes.']);

    $this->delete(route('team.members.destroy', $this->owner))->assertSessionHasErrors('team');

    expect($this->owner->fresh()->role)->toBe(TenantRole::Owner);
    $this->assertAuthenticatedAs($this->owner);
});

it('lets an owner step down once another owner exists', function () {
    $this->actingAs($this->owner);

    $this->patch(route('team.members.update', $this->operator), ['role' => 'owner'])->assertSessionHasNoErrors();
    $this->patch(route('team.members.update', $this->owner), ['role' => 'manager'])->assertSessionHasNoErrors();

    expect($this->owner->fresh()->role)->toBe(TenantRole::Manager)
        ->and($this->operator->fresh()->role)->toBe(TenantRole::Owner);
});

it('signs out an owner who removes themselves', function () {
    User::factory()->for($this->tenant)->owner()->create();

    $this->actingAs($this->owner)
        ->delete(route('team.members.destroy', $this->owner))
        ->assertRedirect(route('site.index'));

    $this->assertGuest();
    expect(User::find($this->owner->id))->toBeNull();
});

it('counts owners per company', function () {
    $otherTenant = Tenant::factory()->create();
    User::factory()->for($otherTenant)->owner()->create();

    expect(fn () => app(RemoveMember::class)->handle($this->owner))->toThrow(TeamRuleViolation::class)
        ->and(fn () => app(ChangeMemberRole::class)->handle($this->owner, TenantRole::Operator))->toThrow(TeamRuleViolation::class);

    expect($this->owner->fresh()->role)->toBe(TenantRole::Owner);
});

it('keeps role out of mass assignment', function () {
    $user = new User(['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-123']);

    expect($user->isFillable('role'))->toBeFalse()
        ->and(fn () => new User(['role' => 'owner']))->toThrow(MassAssignmentException::class);
});
