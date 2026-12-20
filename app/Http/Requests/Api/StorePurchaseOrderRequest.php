<?php

namespace App\Http\Requests\Api;

use App\Models\PurchaseOrder;
use App\Rules\SupplierCostAvailable;
use App\Support\LocalTime;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Draft purchase order sent by an integration. Same rules as the screen
 * (PurchaseOrderForm): records of the token's company only, one line per
 * product, and a cost either given in cents or registered with the supplier.
 */
class StorePurchaseOrderRequest extends FormRequest
{
    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 1_000_000;

    public function authorize(): bool
    {
        return $this->user()?->can('create', PurchaseOrder::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->id();

        $rules = [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
            'expected_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::today()->toDateString()],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_LINES],
            'items.*' => ['required', 'array:product_id,quantity,unit_cost_cents'],
            'items.*.product_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
        ];

        $items = $this->input('items');

        if (is_array($items)) {
            foreach ($items as $index => $item) {
                $rules["items.{$index}.unit_cost_cents"] = [
                    'nullable',
                    'integer',
                    'min:0',
                    'max:'.Money::MAX_UNIT_CENTS,
                    new SupplierCostAvailable(
                        $this->integer('supplier_id'),
                        is_array($item) && is_numeric($item['product_id'] ?? null) ? (int) $item['product_id'] : 0,
                    ),
                ];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.product_id.distinct' => 'Cada produto entra uma única vez; some as quantidades na mesma linha.',
            'items.*.product_id.exists' => 'Produto inexistente ou inativo nesta empresa.',
            'supplier_id.exists' => 'Fornecedor inexistente ou inativo nesta empresa.',
            'warehouse_id.exists' => 'Filial inexistente nesta empresa.',
            'expected_on.after_or_equal' => 'A previsão de entrega não pode estar no passado.',
        ];
    }
}
