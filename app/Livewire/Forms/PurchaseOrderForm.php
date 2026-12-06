<?php

namespace App\Livewire\Forms;

use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Rules\SupplierCostAvailable;
use App\Rules\ValidMoney;
use App\Support\LocalTime;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * New purchase order: supplier, destination warehouse and lines. A line left
 * without a cost takes the one registered for the product with that supplier;
 * validation says so up front when there is none.
 */
class PurchaseOrderForm extends Form
{
    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 1_000_000;

    public string $supplierId = '';

    public string $warehouseId = '';

    public string $expectedOn = '';

    public string $notes = '';

    /** @var list<array{productId: string, quantity: string, unitCost: string}> */
    public array $lines = [['productId' => '', 'quantity' => '', 'unitCost' => '']];

    public function addLine(): void
    {
        if (count($this->lines) < self::MAX_LINES) {
            $this->lines[] = ['productId' => '', 'quantity' => '', 'unitCost' => ''];
        }
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function persist(User $user): PurchaseOrder
    {
        $this->validate();

        $productIds = [];

        foreach ($this->lines as $line) {
            $productIds[] = (int) $line['productId'];
        }

        // With trashed: a product deleted after validation must reach the action, which refuses it.
        $products = Product::withTrashed()->whereKey($productIds)->get()->keyBy('id');

        $lines = [];

        foreach ($this->lines as $line) {
            $lines[] = [
                'product' => $products->get((int) $line['productId']) ?? abort(404),
                'quantity' => (int) $line['quantity'],
                'unit_cost' => trim($line['unitCost']) === '' ? null : Money::parse($line['unitCost']),
            ];
        }

        return app(CreatePurchaseOrder::class)->handle(
            Supplier::withTrashed()->findOrFail((int) $this->supplierId),
            Warehouse::query()->findOrFail((int) $this->warehouseId),
            $lines,
            $user,
            $this->notes,
            $this->expectedOn !== '' ? Carbon::parse($this->expectedOn) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->id();

        return [
            'supplierId' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'warehouseId' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
            'expectedOn' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::today()->toDateString()],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.productId' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
            ...$this->costRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'lines.required' => 'Inclua ao menos um produto.',
            'lines.*.productId.distinct' => 'Este produto já está no pedido; ajuste a quantidade na linha existente.',
            'lines.*.productId.exists' => 'Escolha um produto ativo da sua empresa.',
            'supplierId.exists' => 'Escolha um fornecedor ativo da sua empresa.',
            'warehouseId.exists' => 'Escolha uma filial da sua empresa.',
            'expectedOn.after_or_equal' => 'A previsão de entrega não pode estar no passado.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'supplierId' => 'fornecedor',
            'warehouseId' => 'filial de entrega',
            'expectedOn' => 'previsão de entrega',
            'notes' => 'observações',
            'lines' => 'produtos',
            'lines.*.productId' => 'produto',
            'lines.*.quantity' => 'quantidade',
            'lines.*.unitCost' => 'custo unitário',
        ];
    }

    /**
     * One rule per line, since each line checks its own product against the supplier.
     *
     * @return array<string, list<mixed>>
     */
    private function costRules(): array
    {
        $rules = [];

        foreach ($this->lines as $index => $line) {
            $rules["lines.{$index}.unitCost"] = [
                'nullable',
                'string',
                new ValidMoney,
                new SupplierCostAvailable((int) $this->supplierId, (int) $line['productId']),
            ];
        }

        return $rules;
    }
}
