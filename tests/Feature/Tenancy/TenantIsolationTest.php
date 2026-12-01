<?php

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Exceptions\TenancyViolation;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Note;

beforeEach(function () {
    Note::createTable();

    $this->tenantA = Tenant::factory()->create(['name' => 'Empresa A']);
    $this->tenantB = Tenant::factory()->create(['name' => 'Empresa B']);
    $this->userA = User::factory()->for($this->tenantA)->create();
    $this->userB = User::factory()->for($this->tenantB)->create();

    $tenancy = app(CurrentTenant::class);
    $this->noteA = $tenancy->runAs($this->tenantA, fn () => Note::create(['title' => 'Nota da A']));
    $this->noteB = $tenancy->runAs($this->tenantB, fn () => Note::create(['title' => 'Nota da B']));
});

it('fills tenant_id from the current tenant on create', function () {
    expect($this->noteA->tenant_id)->toBe($this->tenantA->id)
        ->and($this->noteB->tenant_id)->toBe($this->tenantB->id)
        ->and($this->noteA->tenant->is($this->tenantA))->toBeTrue();
});

it('only returns records of the authenticated user tenant', function () {
    $this->actingAs($this->userA);

    expect(Note::pluck('title')->all())->toBe(['Nota da A'])
        ->and(Note::find($this->noteB->id))->toBeNull()
        ->and(Note::count())->toBe(1);
});

it('cannot update or delete another tenant records through queries', function () {
    $this->actingAs($this->userA);

    expect(Note::whereKey($this->noteB->id)->update(['title' => 'invadido']))->toBe(0)
        ->and(Note::whereKey($this->noteB->id)->delete())->toBe(0)
        ->and(Note::withoutTenancy()->find($this->noteB->id)?->title)->toBe('Nota da B');
});

it('answers 404 when route model binding points to another tenant record', function () {
    Route::middleware(['web', 'auth'])->get('/_test/notes/{note}', fn (Note $note) => $note->title);

    $this->actingAs($this->userA)->get("/_test/notes/{$this->noteA->id}")->assertOk()->assertSee('Nota da A');
    $this->actingAs($this->userA)->get("/_test/notes/{$this->noteB->id}")->assertNotFound();
});

it('fails closed when there is no tenant in context', function () {
    expect(app(CurrentTenant::class)->check())->toBeFalse()
        ->and(Note::count())->toBe(0)
        ->and(Note::withoutTenancy()->count())->toBe(2);
});

it('refuses to create a record without a tenant in context', function () {
    Note::create(['title' => 'órfã']);
})->throws(TenancyViolation::class, 'without a current tenant');

it('refuses to create a record for another tenant', function () {
    $this->actingAs($this->userA);

    (new Note(['title' => 'intrusa']))->forceFill(['tenant_id' => $this->tenantB->id])->save();
})->throws(TenancyViolation::class, 'while acting as tenant');

it('never lets a record move to another tenant', function () {
    $this->actingAs($this->userA);

    $this->noteA->forceFill(['tenant_id' => $this->tenantB->id])->save();
})->throws(TenancyViolation::class, 'cannot be changed');

it('does not accept tenant_id through mass assignment', function () {
    $this->actingAs($this->userA);

    Note::create(['title' => 'x', 'tenant_id' => $this->tenantB->id]);
})->throws(MassAssignmentException::class);

it('restores the previous tenant after runAs, even when the callback throws', function () {
    $tenancy = app(CurrentTenant::class);
    $this->actingAs($this->userA);

    expect($tenancy->runAs($this->tenantB, fn () => Note::pluck('title')->all()))->toBe(['Nota da B'])
        ->and($tenancy->id())->toBe($this->tenantA->id);

    expect(fn () => $tenancy->runAs($this->tenantB, fn () => throw new RuntimeException('boom')))
        ->toThrow(RuntimeException::class);

    expect($tenancy->id())->toBe($this->tenantA->id)
        ->and($tenancy->get()?->is($this->tenantA))->toBeTrue();
});

it('never lets a user move to another tenant', function () {
    $this->userA->forceFill(['tenant_id' => $this->tenantB->id])->save();
})->throws(TenancyViolation::class);

it('does not accept tenant_id on users through mass assignment', function () {
    new User(['name' => 'x', 'email' => 'x@example.com', 'password' => 'secret123', 'tenant_id' => $this->tenantB->id]);
})->throws(MassAssignmentException::class);
