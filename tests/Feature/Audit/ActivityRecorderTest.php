<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Actions\Team\ChangeMemberRole;
use App\Audit\Activity;
use App\Audit\Exceptions\ImmutableActivity;
use App\Enums\AuditAction;
use App\Enums\AuditSubject;
use App\Enums\TenantRole;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
    $this->actingAs($this->owner);
});

function lastActivity(): Activity
{
    return Activity::query()->latest('id')->firstOrFail();
}

it('records who created a record and with which values', function () {
    $supplier = Supplier::factory()->for($this->tenant)->create(['name' => 'Papelaria Central LTDA', 'trade_name' => 'Central']);

    $entry = lastActivity();

    expect($entry->action)->toBe(AuditAction::Created)
        ->and($entry->subject_type)->toBe(AuditSubject::Supplier)
        ->and($entry->subject_id)->toBe($supplier->id)
        ->and($entry->subject_label)->toBe('Central')
        ->and($entry->user_id)->toBe($this->owner->id)
        ->and($entry->actorName())->toBe('Olga Dona')
        ->and($entry->tenant_id)->toBe($this->tenant->id)
        ->and($entry->diff['after'])->toMatchArray(['name' => 'Papelaria Central LTDA', 'trade_name' => 'Central'])
        ->and($entry->diff['after'])->not->toHaveKeys(['id', 'tenant_id', 'created_at', 'updated_at']);
});

it('records only the fields that changed, before and after', function () {
    $product = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'name' => 'Caixa', 'price_cents' => 1000, 'min_stock' => 5]);

    $product->update(['price_cents' => 1250, 'name' => 'Caixa']);

    $entry = lastActivity();

    expect($entry->action)->toBe(AuditAction::Updated)
        ->and($entry->subject_label)->toBe('CX-40 — Caixa')
        ->and($entry->diff)->toBe(['before' => ['price_cents' => 1000], 'after' => ['price_cents' => 1250]])
        ->and($entry->changedFields())->toBe([['field' => 'Preço', 'before' => Money::fromCents(1000)->format(), 'after' => Money::fromCents(1250)->format()]]);
});

it('records nothing when a save changes nothing worth auditing', function () {
    $product = Product::factory()->for($this->tenant)->create();
    $count = Activity::query()->count();

    $product->save();
    $product->touch();

    expect(Activity::query()->count())->toBe($count);
});

it('never logs passwords or tokens of team members', function () {
    $member = User::factory()->for($this->tenant)->operator()->create(['name' => 'Otto']);
    $created = lastActivity();

    $member->update(['password' => 'uma-senha-nova-bem-longa']);
    $member->forceFill(['remember_token' => 'abc'])->save();

    expect(lastActivity()->id)->toBe($created->id)
        ->and($created->subject_type)->toBe(AuditSubject::Member)
        ->and($created->diff['after'])->not->toHaveKeys(['password', 'remember_token']);

    app(ChangeMemberRole::class)->handle($member, TenantRole::Manager);

    expect(lastActivity()->diff)->toBe(['before' => ['role' => 'operator'], 'after' => ['role' => 'manager']]);
});

it('records soft deletes and restores', function () {
    $supplier = Supplier::factory()->for($this->tenant)->create();

    $supplier->delete();
    expect(lastActivity()->action)->toBe(AuditAction::Deleted)
        ->and(lastActivity()->diff['before'])->toHaveKey('name');

    $supplier->restore();
    expect(lastActivity()->action)->toBe(AuditAction::Restored)
        ->and(Activity::query()->forSubject(AuditSubject::Supplier, $supplier->id)->orderBy('id')->pluck('action')->all())
        ->toBe([AuditAction::Created, AuditAction::Deleted, AuditAction::Restored]);
});

it('follows a purchase order through its status changes', function () {
    $supplier = Supplier::factory()->for($this->tenant)->create();
    $warehouse = Warehouse::factory()->for($this->tenant)->create();
    $product = Product::factory()->for($this->tenant)->create();
    app(SyncProductSuppliers::class)->handle($product, [$supplier->id => ['cost' => Money::parse('2,50'), 'lead_time_days' => 2]]);

    $order = app(CreatePurchaseOrder::class)->handle($supplier, $warehouse, [['product' => $product, 'quantity' => 10]]);
    app(SubmitPurchaseOrder::class)->handle($order);

    $entries = Activity::query()->forSubject(AuditSubject::PurchaseOrder, $order->id)->orderBy('id')->get();

    expect($entries->pluck('action')->all())->toContain(AuditAction::Created, AuditAction::Updated)
        ->and($entries->last()->subject_label)->toBe($order->code())
        ->and($entries->last()->diff['after']['status'])->toBe('submitted');
});

it('attributes writes made without a signed-in member to the system', function () {
    auth()->logout();
    $other = Tenant::factory()->create();

    $warehouse = app(CurrentTenant::class)->runAs($other, fn () => Warehouse::factory()->for($other)->create(['code' => 'CD']));

    $entry = Activity::withoutTenancy()->forSubject(AuditSubject::Warehouse, $warehouse->id)->firstOrFail();

    expect($entry->tenant_id)->toBe($other->id)
        ->and($entry->user_id)->toBeNull()
        ->and($entry->actorName())->toBe('Sistema');
});

it('never credits a member with changes made in another company', function () {
    $other = Tenant::factory()->create();

    $warehouse = app(CurrentTenant::class)->runAs($other, fn () => Warehouse::factory()->for($other)->create());

    expect(Activity::withoutTenancy()->forSubject(AuditSubject::Warehouse, $warehouse->id)->firstOrFail()->user_id)->toBeNull();
});

it('shows each company only its own log', function () {
    $other = Tenant::factory()->create();
    app(CurrentTenant::class)->runAs($other, fn () => Supplier::factory()->for($other)->create(['name' => 'Fornecedor alheio', 'trade_name' => null]));
    Supplier::factory()->for($this->tenant)->create(['name' => 'Fornecedor nosso', 'trade_name' => null]);

    $labels = Activity::query()->pluck('subject_label')->all();

    expect($labels)->toContain('Fornecedor nosso')->not->toContain('Fornecedor alheio');
});

it('refuses to change or delete log entries', function () {
    Supplier::factory()->for($this->tenant)->create();
    $entry = lastActivity();

    expect(fn () => $entry->forceFill(['subject_label' => 'outro'])->save())->toThrow(ImmutableActivity::class)
        ->and(fn () => $entry->delete())->toThrow(ImmutableActivity::class);
});

it('refuses raw SQL rewrites of the log on PostgreSQL', function () {
    Supplier::factory()->for($this->tenant)->create();

    expect(fn () => DB::table('activity_log')->update(['subject_label' => 'adulterado']))->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'the trigger only exists on PostgreSQL');
