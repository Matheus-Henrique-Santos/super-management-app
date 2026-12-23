<?php

use App\Audit\Activity;
use App\Livewire\Audit\ActivityLog;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\LocalTime;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
    $this->manager = User::factory()->for($this->tenant)->manager()->create(['name' => 'Gil Gestor']);
});

it('sends guests to the login page', function () {
    $this->get(route('audit.index'))->assertRedirect(route('login'));
});

it('is only open to owners', function (string $role) {
    $user = User::factory()->for($this->tenant)->{$role}()->create();

    $this->actingAs($user)->get(route('audit.index'))->assertForbidden();
    $this->actingAs($user)->get(route('dashboard'))->assertDontSee(route('audit.index'), escape: false);
    Livewire::actingAs($user)->test(ActivityLog::class)->assertForbidden();
})->with(['manager', 'operator']);

it('lists who changed what, newest first, with the fields before and after', function () {
    $this->actingAs($this->owner);
    $product = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'name' => 'Caixa', 'min_stock' => 5, 'max_stock' => 10]);
    $product->update(['min_stock' => 8]);

    $this->get(route('audit.index'))
        ->assertOk()
        ->assertSeeLivewire(ActivityLog::class)
        ->assertSeeInOrder(['Alterou produto', 'CX-40 — Caixa', 'Estoque mínimo:', '5 → 8', 'Criou produto'])
        ->assertSee('Olga Dona')
        ->assertSee(route('audit.index'), escape: false);
});

it('filters by member, kind of record and period', function () {
    $this->actingAs($this->owner);
    Supplier::factory()->for($this->tenant)->create(['name' => 'Fornecedor da Olga', 'trade_name' => null]);

    $this->actingAs($this->manager);
    Warehouse::factory()->for($this->tenant)->create(['code' => 'CD-GIL', 'name' => 'Filial do Gil']);

    // an entry from last month, written without a signed-in member
    auth()->logout();
    $old = app(CurrentTenant::class)->runAs($this->tenant, fn () => Product::factory()->for($this->tenant)->create(['sku' => 'ANTIGO']));
    DB::table('activity_log')->insert([
        'tenant_id' => $this->tenant->id,
        'action' => 'created',
        'subject_type' => 'product',
        'subject_id' => $old->id,
        'subject_label' => 'Produto de novembro',
        'diff' => '{}',
        'created_at' => Carbon::parse('2026-11-10 15:00:00'),
    ]);

    $screen = Livewire::actingAs($this->owner)->test(ActivityLog::class);

    $screen->set('member', (string) $this->manager->id)
        ->assertSee('Filial do Gil')->assertDontSee('Fornecedor da Olga');

    $screen->set('member', '')->set('subject', 'supplier')
        ->assertSee('Fornecedor da Olga')->assertDontSee('Filial do Gil');

    $screen->set('subject', '')->set('member', 'sistema')
        ->assertSee('Produto de novembro')->assertDontSee('Filial do Gil');

    $screen->set('member', '')->set('from', '2026-11-01')->set('until', '2026-11-30')
        ->assertSee('Produto de novembro')->assertDontSee('Fornecedor da Olga');

    $screen->set('until', 'não é data')->call('clearFilters')
        ->assertSee('Fornecedor da Olga')->assertSee('Filial do Gil')->assertSee('Produto de novembro');
});

it('says the period is inverted instead of showing an empty log', function () {
    $this->actingAs($this->owner);
    Supplier::factory()->for($this->tenant)->create(['name' => 'Fornecedor da Olga', 'trade_name' => null]);
    $today = now(LocalTime::TIMEZONE)->format('Y-m-d');
    $yesterday = now(LocalTime::TIMEZONE)->subDay()->format('Y-m-d');

    Livewire::actingAs($this->owner)->test(ActivityLog::class)
        ->set('from', $today)->set('until', $yesterday)
        ->assertSee('O período está invertido')
        ->assertSeeHtml('aria-describedby="periodo-invertido"')
        ->assertDontSee('Nenhuma atividade encontrada.')
        ->assertDontSee('Fornecedor da Olga')
        ->set('from', $yesterday)->set('until', $today)
        ->assertDontSee('O período está invertido')
        ->assertDontSeeHtml('aria-invalid="true"')
        ->assertSee('Fornecedor da Olga');
});

it('never shows entries of another company', function () {
    $other = Tenant::factory()->create();
    app(CurrentTenant::class)->runAs($other, fn () => Supplier::factory()->for($other)->create(['name' => 'Fornecedor alheio', 'trade_name' => null]));

    Livewire::actingAs($this->owner)->test(ActivityLog::class)->assertDontSee('Fornecedor alheio');

    expect(Activity::withoutTenancy()->where('subject_label', 'Fornecedor alheio')->exists())->toBeTrue();
});
