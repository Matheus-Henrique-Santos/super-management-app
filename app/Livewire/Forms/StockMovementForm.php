<?php

namespace App\Livewire\Forms;

use App\Enums\StockOperation;
use App\Models\Product;
use App\Models\Warehouse;
use Closure;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Input of the stock board. It only validates what the user typed; balances are
 * checked by StockLedger under lock, where the answer cannot go stale.
 *
 * For receipts, issues and transfers `quantity` is how much moves; for an
 * adjustment it is the quantity physically counted.
 */
class StockMovementForm extends Form
{
    public string $operation = 'receipt';

    public string $productId = '';

    public string $quantity = '';

    public string $targetWarehouseId = '';

    public string $reason = '';

    /** Set by the board from the selected warehouse right before validating; never user input. */
    public int $sourceWarehouseId = 0;

    public function operation(): StockOperation
    {
        return StockOperation::from($this->operation);
    }

    public function product(): Product
    {
        return Product::query()->findOrFail((int) $this->productId);
    }

    public function targetWarehouse(): Warehouse
    {
        return Warehouse::query()->findOrFail((int) $this->targetWarehouseId);
    }

    public function quantity(): int
    {
        return (int) $this->quantity;
    }

    /**
     * Keeps the operation and the product, so a run of similar movements is quick to type.
     */
    public function clearAfterSave(): void
    {
        $this->reset('quantity', 'targetWarehouseId', 'reason');
        $this->resetValidation();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $operation = StockOperation::tryFrom($this->operation);

        return [
            'operation' => ['required', Rule::enum(StockOperation::class)],
            'productId' => ['required', 'integer', $this->visible(Product::class)],
            'quantity' => ['required', 'integer', $operation === StockOperation::Adjustment ? 'min:0' : 'min:1', 'max:1000000000'],
            'targetWarehouseId' => $operation === StockOperation::Transfer
                ? ['required', 'integer', Rule::notIn([(string) $this->sourceWarehouseId]), $this->visible(Warehouse::class)]
                : ['nullable'],
            'reason' => [$operation === StockOperation::Adjustment ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'targetWarehouseId.not_in' => 'Escolha uma filial de destino diferente da origem.',
            'reason.required' => 'Informe o motivo do ajuste.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'operation' => 'operação',
            'productId' => 'produto',
            'quantity' => $this->operation === StockOperation::Adjustment->value ? 'quantidade contada' : 'quantidade',
            'targetWarehouseId' => 'filial de destino',
            'reason' => 'motivo',
        ];
    }

    /**
     * The id must be visible through the tenant scope (and, for products, not in the trash).
     *
     * @param  class-string<Product|Warehouse>  $model
     */
    private function visible(string $model): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($model): void {
            if (! is_numeric($value) || ! $model::query()->whereKey((int) $value)->exists()) {
                $fail('Selecione um item válido.');
            }
        };
    }
}
