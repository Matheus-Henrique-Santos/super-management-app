<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * A purchase order line may leave the unit cost blank only when the supplier has a
 * cost registered for the product (product_supplier); otherwise the cost is required.
 */
final class SupplierCostAvailable implements ValidationRule
{
    /** Runs even when the field is empty, which is exactly the case it checks. */
    public bool $implicit = true;

    public function __construct(
        private readonly int $supplierId,
        private readonly int $productId,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A typed amount (form) or integer cents (API) means the cost was given.
        if (is_int($value) || (is_string($value) && trim($value) !== '')) {
            return;
        }

        // Missing supplier or product is reported by their own fields.
        if ($this->supplierId <= 0 || $this->productId <= 0) {
            return;
        }

        $registered = DB::table('product_supplier')
            ->where('supplier_id', $this->supplierId)
            ->where('product_id', $this->productId)
            ->exists();

        if (! $registered) {
            $fail('Este fornecedor não tem custo cadastrado para o produto; informe o custo unitário.');
        }
    }
}
