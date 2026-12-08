<?php

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\RemoveMember;
use App\Enums\TenantRole;
use App\Exceptions\TeamRuleViolation;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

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
        ->assertSessionHasErrorsIn('member', 'role');

    expect($this->operator->fresh()->role)->toBe(TenantRole::Operator);
});

it('shows a role error of a member above the table, not under the invitation form', function () {
    $this->actingAs($this->owner)
        ->from(route('team.index'))
        ->followingRedirects()
        ->patch(route('team.members.update', $this->operator), ['role' => 'superuser'])
        ->assertOk()
        ->assertSee('<div class="alerta-erro" role="alert">Papel inválido.</div>', escape: false)
        ->assertDontSee('id="erro-role"', escape: false)
        ->assertDontSee('aria-invalid', escape: false);
});

it('lets an owner remove a member', function () {
    $this->actingAs($this->owner)
        ->delete(route('team.members.destroy', $this->operator))
        ->assertRedirect(route('team.index'));

    expect(User::find($this->operator->id))->toBeNull();
});

it('removes a member who recorded stock movements and keeps the movements', function () {
    $product = Product::factory()->for($this->tenant)->create();
    $warehouse = Warehouse::factory()->for($this->tenant)->create();
    $movement = app(StockLedger::class)->receive($product, $warehouse, 10, 'Entrada', $this->operator);

    $this->actingAs($this->owner)
        ->delete(route('team.members.destroy', $this->operator))
        ->assertRedirect(route('team.index'));

    expect(User::query()->find($this->operator->id))->toBeNull();

    app(CurrentTenant::class)->runAs($this->tenant, function () use ($movement) {
        $kept = StockMovement::query()->findOrFail($movement->id);

        expect($kept->user_id)->toBeNull()
            ->and($kept->quantity)->toBe(10);
    });
});

it('still refuses any other change to a stock movement', function () {
    $product = Product::factory()->for($this->tenant)->create();
    $warehouse = Warehouse::factory()->for($this->tenant)->create();
    $movement = app(StockLedger::class)->receive($product, $warehouse, 10, 'Entrada', $this->operator);

    expect(fn () => DB::table('stock_movements')->where('id', $movement->id)->update(['user_id' => null, 'quantity' => 99]))
        ->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'The append-only trigger exists only on PostgreSQL.');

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
