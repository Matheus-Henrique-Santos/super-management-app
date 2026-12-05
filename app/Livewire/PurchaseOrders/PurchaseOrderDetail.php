<?php

namespace App\Livewire\PurchaseOrders;

use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Purchasing\Exceptions\InvalidPurchaseOrderTransition;
use App\Purchasing\Exceptions\OverReceipt;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One purchase order: header, lines with what is still pending, deliveries already
 * registered, the send/cancel actions and the form to receive goods.
 *
 * The receipt form carries an idempotency key generated when it is shown and
 * renewed only after a receipt succeeds, so a double click or a retried request
 * records the delivery once.
 */
class PurchaseOrderDetail extends Component
{
    public PurchaseOrder $order;

    /** @var array<int|string, string> quantity typed per order line id */
    public array $quantities = [];

    #[Locked]
    public string $receiptKey = '';

    public function mount(PurchaseOrder $order): void
    {
        Gate::authorize('view', $order);

        $this->order = $order;
        $this->receiptKey = (string) Str::uuid();
    }

    public function submit(SubmitPurchaseOrder $submit): void
    {
        Gate::authorize('submit', $this->order);

        $this->attempt(fn () => $submit->handle($this->order), "Pedido {$this->order->code()} enviado ao fornecedor.");
    }

    public function cancel(CancelPurchaseOrder $cancel): void
    {
        Gate::authorize('cancel', $this->order);

        $this->attempt(fn () => $cancel->handle($this->order), "Pedido {$this->order->code()} cancelado.");
    }

    public function receive(ReceivePurchaseOrder $receive): void
    {
        Gate::authorize('receive', $this->order);

        $this->validate(
            ['quantities' => ['array'], 'quantities.*' => ['nullable', 'integer', 'min:0', 'max:1000000']],
            ['quantities.*.integer' => 'Informe um número inteiro.', 'quantities.*.min' => 'A quantidade não pode ser negativa.'],
        );

        $quantities = [];

        foreach ($this->quantities as $itemId => $quantity) {
            if ($quantity !== '' && (int) $quantity > 0) {
                $quantities[(int) $itemId] = (int) $quantity;
            }
        }

        if ($quantities === []) {
            $this->addError('quantities', 'Informe a quantidade recebida de ao menos um produto.');

            return;
        }

        try {
            $receive->handle($this->order, $quantities, $this->receiptKey, $this->user());
        } catch (OverReceipt $exception) {
            $this->addError("quantities.{$exception->itemId}", "Acima do pendente: faltam {$exception->pending}.");

            return;
        } catch (InvalidPurchaseOrderTransition $exception) {
            $this->addError('quantities', $exception->getMessage());

            return;
        } catch (InvalidPurchaseOrder $exception) {
            $this->addError('quantities', $exception->userMessage);

            return;
        }

        $this->reset('quantities');
        $this->order->loadMissing('warehouse');
        $this->receiptKey = (string) Str::uuid();

        session()->flash('status', "Recebimento registrado no pedido {$this->order->code()}; o estoque de {$this->order->warehouse->code} foi atualizado.");
    }

    public function render(): View
    {
        $this->order->load(['supplier', 'warehouse', 'creator', 'items.product', 'receipts.user', 'receipts.items']);

        return view('livewire.purchase-orders.purchase-order-detail', [
            'canSubmit' => Gate::allows('submit', $this->order) && $this->order->status->canTransitionTo(PurchaseOrderStatus::Submitted),
            'canCancel' => Gate::allows('cancel', $this->order) && $this->order->status->canTransitionTo(PurchaseOrderStatus::Cancelled),
            'canReceive' => Gate::allows('receive', $this->order) && $this->order->status->canReceive(),
        ]);
    }

    /**
     * Runs a status change; a transition another user already made shows up as a message.
     */
    private function attempt(callable $change, string $success): void
    {
        try {
            $change();
        } catch (InvalidPurchaseOrderTransition $exception) {
            session()->flash('error', $exception->getMessage());
            $this->order->refresh();

            return;
        }

        session()->flash('status', $success);
    }

    private function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
