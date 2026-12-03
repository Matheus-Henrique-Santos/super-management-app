<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\ReorderSuggestionsReady;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    $this->tenant = Tenant::factory()->create(['name' => 'Empresa Alfa']);
    $this->owner = User::factory()->for($this->tenant)->owner()->create();
    $this->manager = User::factory()->for($this->tenant)->manager()->create();
    $this->operator = User::factory()->for($this->tenant)->operator()->create();

    app(CurrentTenant::class)->runAs($this->tenant, function () {
        $warehouse = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
        $supplier = Supplier::factory()->for($this->tenant)->create();
        $product = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'name' => 'Caixa 40x30', 'min_stock' => 50, 'max_stock' => 200]);
        app(SyncProductSuppliers::class)->handle($product, [$supplier->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 5]]);
    });

    // A company with nothing to reorder.
    $this->calm = Tenant::factory()->create();
    $this->calmOwner = User::factory()->for($this->calm)->owner()->create();
});

it('alerts owners and managers of companies with something to reorder', function () {
    $this->artisan('stock:reorder-suggestions')
        ->expectsOutputToContain("{$this->tenant->slug}: 1 sugestão(ões), 2 destinatário(s).")
        ->expectsOutputToContain("{$this->calm->slug}: nada abaixo do mínimo.")
        ->assertSuccessful();

    Notification::assertSentTo([$this->owner, $this->manager], ReorderSuggestionsReady::class,
        function (ReorderSuggestionsReady $notification): bool {
            return $notification->companyName === 'Empresa Alfa'
                && $notification->total === 1
                && $notification->lines === ['MATRIZ · CX-40 Caixa 40x30: saldo 0, a caminho 0, mínimo 50, sugerido 200']
                && $notification->url === route('replenishment.index');
        });
    Notification::assertNotSentTo([$this->operator, $this->calmOwner], ReorderSuggestionsReady::class);
});

it('is queued and lists only a preview in the e-mail', function () {
    $lines = array_map(fn (int $i): string => "linha {$i}", range(1, ReorderSuggestionsReady::PREVIEW_LINES));
    $notification = new ReorderSuggestionsReady('Empresa Alfa', 14, $lines, 'https://example.com/reposicao');
    $mail = $notification->toMail($this->owner);

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($mail->subject)->toBe('14 itens precisam de reposição — Empresa Alfa')
        ->and($mail->actionUrl)->toBe('https://example.com/reposicao')
        ->and($mail->introLines)->toContain('- linha 1', '- linha 10', '… e mais 4.');
});

it('limits the run to one company and supports a dry run', function () {
    $this->artisan('stock:reorder-suggestions', ['--tenant' => $this->tenant->slug, '--dry-run' => true])
        ->expectsOutputToContain("{$this->tenant->slug}: 1 sugestão(ões)")
        ->doesntExpectOutputToContain($this->calm->slug)
        ->assertSuccessful();

    Notification::assertNothingSent();
});

it('fails for an unknown company', function () {
    $this->artisan('stock:reorder-suggestions', ['--tenant' => 'nao-existe'])->assertFailed();
});

it('is scheduled every morning in Brazilian time', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'stock:reorder-suggestions'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 7 * * *')
        ->and($event->timezone)->toBe('America/Sao_Paulo')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});
