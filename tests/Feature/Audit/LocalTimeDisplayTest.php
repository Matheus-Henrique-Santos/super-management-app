<?php

use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Audit\Activity;
use App\Enums\AuditSubject;
use App\Enums\TenantRole;
use App\Livewire\Audit\ActivityLog;
use App\Livewire\PurchaseOrders\PurchaseOrderDetail;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
    $this->supplier = Supplier::factory()->for($this->tenant)->create(['name' => 'Paulista Embalagens Ltda']);
    $this->warehouse = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ', 'name' => 'Matriz Campinas']);
    $this->product = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40']);

    $this->actingAs($this->owner);
});

it('formats moments in the company time zone and leaves calendar dates alone', function () {
    $moment = Carbon::parse('2026-12-05 17:30:00', 'UTC');

    expect(LocalTime::dateTime($moment))->toBe('05/12/2026 14:30')
        ->and(LocalTime::shortDateTime($moment))->toBe('05/12 14:30')
        ->and(LocalTime::dateTime('2026-12-06 01:15:00'))->toBe('05/12/2026 22:15')
        ->and(LocalTime::date('2026-12-06 01:15:00'))->toBe('05/12/2026')
        ->and(LocalTime::calendarDate('2026-12-10'))->toBe('10/12/2026')
        ->and(LocalTime::calendarDate(Carbon::parse('2026-12-10 00:00:00', 'UTC')))->toBe('10/12/2026')
        ->and(LocalTime::dateTime(null))->toBe('—')
        ->and(LocalTime::dateTime(null, 'Nunca'))->toBe('Nunca');
});

it('shows the same local time for an order on its page and in the audit log', function () {
    $this->travelTo(Carbon::parse('2026-12-05 17:30:00', 'UTC'));

    $order = app(CreatePurchaseOrder::class)->handle($this->supplier, $this->warehouse, [
        ['product' => $this->product, 'quantity' => 10, 'unit_cost' => Money::parse('2,00')],
    ], $this->owner);
    $order = app(SubmitPurchaseOrder::class)->handle($order);

    Livewire::test(PurchaseOrderDetail::class, ['order' => $order])
        ->assertSee('05/12/2026 14:30')
        ->assertDontSee('05/12/2026 17:30');

    Livewire::test(ActivityLog::class)
        ->assertSee('05/12/2026 14:30')
        ->assertDontSee('17:30')
        ->assertSee('Rascunho → Enviado')
        ->assertSee('Enviado em:')
        ->assertSee('Fornecedor:')
        ->assertSee('Paulista Embalagens Ltda')
        ->assertSee('Matriz Campinas')
        ->assertDontSee('supplier_id')
        ->assertDontSee('submitted_at')
        ->assertDontSee('(id)');
});

it('shows roles by name, names removed records and formats dates inside the diff', function () {
    $member = User::factory()->for($this->tenant)->operator()->create(['name' => 'Rui Operador']);
    $member->forceFill(['role' => TenantRole::Manager])->save();

    DB::table('activity_log')->insert([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->owner->id,
        'user_name' => 'Olga Dona',
        'action' => 'updated',
        'subject_type' => AuditSubject::PurchaseOrder->value,
        'subject_id' => 999,
        'subject_label' => 'PC-000999',
        'diff' => json_encode([
            'before' => ['supplier_id' => 987654, 'expected_on' => '2026-12-10 00:00:00'],
            'after' => ['supplier_id' => $this->supplier->id, 'expected_on' => '2026-12-12'],
        ]),
        'created_at' => Carbon::parse('2026-12-04 12:00:00', 'UTC'),
    ]);

    Livewire::test(ActivityLog::class)
        ->assertSee('Papel:')
        ->assertSee('Operador → Gestor')
        ->assertDontSee('operator → manager')
        ->assertSee('#987654 (removido) → Paulista Embalagens Ltda')
        ->assertSee('10/12/2026 → 12/12/2026');
});

it('names who created an order, even after they left the team', function () {
    $draft = fn (User $by) => app(CreatePurchaseOrder::class)->handle($this->supplier, $this->warehouse, [
        ['product' => $this->product, 'quantity' => 1, 'unit_cost' => Money::parse('1,00')],
    ], $by);
    $former = User::factory()->for($this->tenant)->manager()->create(['name' => 'Gil Gestor']);

    $draft($this->owner);
    $this->actingAs($former);
    $draft($former);
    $this->actingAs($this->owner);
    $former->delete();

    // Someone of another company, whose name must never show up here.
    $stranger = User::factory()->for(Tenant::factory()->create())->owner()->create(['name' => 'Pessoa Alheia']);
    DB::table('activity_log')->insert([
        'tenant_id' => $this->tenant->id,
        'action' => 'created',
        'subject_type' => AuditSubject::PurchaseOrder->value,
        'subject_id' => 997,
        'subject_label' => 'PC-000997',
        'diff' => json_encode(['after' => ['created_by' => $stranger->id]]),
        'created_at' => now(),
    ]);

    $text = preg_replace('/\s+/', ' ', strip_tags(Livewire::test(ActivityLog::class)->html()));

    expect($text)->toContain('Criado por: Olga Dona')
        ->toContain('Criado por: Gil Gestor')
        ->toContain("Criado por: #{$stranger->id} (removido)")
        ->not->toContain('created_by')
        ->not->toContain('Pessoa Alheia');
});

it('loads the names of referenced records in a fixed number of queries', function () {
    $draft = fn () => app(CreatePurchaseOrder::class)->handle($this->supplier, $this->warehouse, [
        ['product' => $this->product, 'quantity' => 1, 'unit_cost' => Money::parse('1,00')],
    ], $this->owner);

    $queriesToRender = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ActivityLog::class)->assertSee('Paulista Embalagens Ltda');

        return count(DB::getQueryLog());
    };

    $draft();
    $few = $queriesToRender();

    foreach (range(1, 5) as $ignored) {
        $draft();
    }

    expect($queriesToRender())->toBe($few)
        ->and(Activity::query()->count())->toBeGreaterThan(6);
});

it('shows odd stored dates as they are instead of breaking the audit screen', function () {
    DB::table('activity_log')->insert([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->owner->id,
        'user_name' => 'Olga Dona',
        'action' => 'updated',
        'subject_type' => AuditSubject::PurchaseOrder->value,
        'subject_id' => 998,
        'subject_label' => 'PC-000998',
        'diff' => json_encode([
            'before' => [
                'submitted_at' => 'tomorrow',
                'received_at' => '2026-12-05',
                'expected_on' => 'sem data',
                'cancelled_at' => '2026-02-31 10:00:00',
            ],
            'after' => [
                'submitted_at' => '2026-12-06T01:15:00Z',
                'received_at' => '2026-12-06 01:15:00',
                'expected_on' => '2026-12-12',
                'cancelled_at' => null,
            ],
        ]),
        'created_at' => Carbon::parse('2026-12-04 12:00:00', 'UTC'),
    ]);

    $fields = collect(Activity::query()->where('subject_id', 998)->sole()->changedFields())
        ->mapWithKeys(fn (array $row): array => [$row['field'] => $row['before'].' → '.$row['after']]);

    expect($fields->all())->toBe([
        'Enviado em' => 'tomorrow → 05/12/2026 22:15',
        'Recebido em' => '05/12/2026 → 05/12/2026 22:15',
        'Previsão de entrega' => 'sem data → 12/12/2026',
        'Cancelado em' => '2026-02-31 10:00:00 → —',
    ]);

    Livewire::test(ActivityLog::class)
        ->assertOk()
        ->assertSee('PC-000998')
        ->assertSee('tomorrow → 05/12/2026 22:15');
});
