<?php

namespace App\Livewire\Forms;

use App\Actions\Catalog\SyncProductSuppliers;
use App\Enums\ProductUnit;
use App\Models\Product;
use App\Models\Supplier;
use App\Rules\ValidMoney;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Product form shared by the create and edit screens, including the purchasing
 * terms per supplier. Fields hold what the user typed (prices in Brazilian
 * notation, quantities as text); they are normalized, validated and only then
 * converted to cents and integers.
 */
class ProductForm extends Form
{
    public const MAX_SUPPLIERS = 20;

    public const MAX_QUANTITY = 1_000_000;

    public ?Product $product = null;

    public string $sku = '';

    public string $name = '';

    public string $description = '';

    public string $unit = 'un';

    public string $price = '';

    public string $minStock = '0';

    public string $maxStock = '';

    public string $lengthMm = '';

    public string $widthMm = '';

    public string $heightMm = '';

    public string $weightG = '';

    /** @var list<array{supplierId: string, cost: string, leadTimeDays: string, supplierSku: string}> */
    public array $supplierLinks = [];

    public function setProduct(Product $product): void
    {
        $this->product = $product;
        $this->sku = $product->sku;
        $this->name = $product->name;
        $this->description = (string) $product->description;
        $this->unit = $product->unit->value;
        $this->price = $product->price()->toInput();
        $this->minStock = (string) $product->min_stock;
        $this->maxStock = (string) $product->max_stock;
        $this->lengthMm = (string) $product->length_mm;
        $this->widthMm = (string) $product->width_mm;
        $this->heightMm = (string) $product->height_mm;
        $this->weightG = (string) $product->weight_g;

        $this->supplierLinks = $product->suppliers()->orderBy('name')->get()
            ->map(fn (Supplier $supplier): array => [
                'supplierId' => (string) $supplier->id,
                'cost' => $supplier->terms->cost()->toInput(),
                'leadTimeDays' => (string) $supplier->terms->lead_time_days,
                'supplierSku' => (string) $supplier->terms->supplier_sku,
            ])
            ->values()
            ->all();
    }

    public function addSupplierLink(): void
    {
        if (count($this->supplierLinks) < self::MAX_SUPPLIERS) {
            $this->supplierLinks[] = ['supplierId' => '', 'cost' => '', 'leadTimeDays' => '', 'supplierSku' => ''];
        }
    }

    public function removeSupplierLink(int $index): void
    {
        unset($this->supplierLinks[$index]);
        $this->supplierLinks = array_values($this->supplierLinks);
    }

    public function persist(): Product
    {
        $this->sku = Product::normalizeSku($this->sku);
        $this->name = trim($this->name);
        $this->description = trim($this->description);

        $this->price = trim($this->price);
        $this->minStock = trim($this->minStock);
        $this->maxStock = trim($this->maxStock);
        $this->lengthMm = trim($this->lengthMm);
        $this->widthMm = trim($this->widthMm);
        $this->heightMm = trim($this->heightMm);
        $this->weightG = trim($this->weightG);

        $this->supplierLinks = array_values(array_map(fn (array $link): array => [
            'supplierId' => trim($link['supplierId']),
            'cost' => trim($link['cost']),
            'leadTimeDays' => trim($link['leadTimeDays']),
            'supplierSku' => trim($link['supplierSku']),
        ], $this->supplierLinks));

        $this->validate();

        $product = $this->product ?? new Product;

        $product->fill([
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description ?: null,
            'unit' => $this->unit,
            'price_cents' => Money::parse($this->price)->cents,
            'min_stock' => (int) $this->minStock,
            'max_stock' => self::intOrNull($this->maxStock),
            'length_mm' => self::intOrNull($this->lengthMm),
            'width_mm' => self::intOrNull($this->widthMm),
            'height_mm' => self::intOrNull($this->heightMm),
            'weight_g' => self::intOrNull($this->weightG),
        ]);

        $terms = [];

        foreach ($this->supplierLinks as $link) {
            $terms[(int) $link['supplierId']] = [
                'cost' => Money::parse($link['cost']),
                'lead_time_days' => (int) $link['leadTimeDays'],
                'supplier_sku' => $link['supplierSku'] ?: null,
            ];
        }

        try {
            DB::transaction(function () use ($product, $terms): void {
                $product->save();
                app(SyncProductSuppliers::class)->handle($product, $terms);
            });
        } catch (UniqueConstraintViolationException) {
            // Two people registering the same SKU at the same time: the index decides.
            throw ValidationException::withMessages(['form.sku' => self::duplicateMessage()]);
        }

        $this->setProduct($product);

        return $product;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $quantity = ['integer', 'min:0', 'max:'.self::MAX_QUANTITY];
        $dimension = ['nullable', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY];

        return [
            'sku' => ['required', 'string', 'max:40', 'regex:'.Product::SKU_PATTERN, $this->uniqueSku()],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', Rule::enum(ProductUnit::class)],
            'price' => ['required', 'string', new ValidMoney],
            'minStock' => ['required', ...$quantity],
            'maxStock' => ['nullable', ...$quantity, $this->notBelowMinimum()],
            'lengthMm' => $dimension,
            'widthMm' => $dimension,
            'heightMm' => $dimension,
            'weightG' => $dimension,
            'supplierLinks' => ['array', 'max:'.self::MAX_SUPPLIERS],
            'supplierLinks.*.supplierId' => [
                'required',
                'integer',
                'distinct',
                // Only active suppliers of this company; the action re-checks before writing.
                Rule::exists('suppliers', 'id')
                    ->where('tenant_id', app(CurrentTenant::class)->id())
                    ->whereNull('deleted_at'),
            ],
            'supplierLinks.*.cost' => ['required', 'string', new ValidMoney],
            'supplierLinks.*.leadTimeDays' => ['required', 'integer', 'min:0', 'max:365'],
            'supplierLinks.*.supplierSku' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'sku.regex' => 'Use só letras, números, ponto, hífen e sublinhado no SKU.',
            'supplierLinks.*.supplierId.distinct' => 'Este fornecedor já está na lista.',
            'supplierLinks.*.supplierId.exists' => 'Escolha um fornecedor ativo da sua empresa.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'sku' => 'SKU',
            'name' => 'nome',
            'description' => 'descrição',
            'unit' => 'unidade',
            'price' => 'preço de venda',
            'minStock' => 'estoque mínimo',
            'maxStock' => 'estoque máximo',
            'lengthMm' => 'comprimento',
            'widthMm' => 'largura',
            'heightMm' => 'altura',
            'weightG' => 'peso',
            'supplierLinks' => 'fornecedores',
            'supplierLinks.*.supplierId' => 'fornecedor',
            'supplierLinks.*.cost' => 'custo',
            'supplierLinks.*.leadTimeDays' => 'prazo de entrega',
            'supplierLinks.*.supplierSku' => 'código no fornecedor',
        ];
    }

    private function notBelowMinimum(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_numeric($value) && is_numeric($this->minStock) && (int) $value < (int) $this->minStock) {
                $fail('O estoque máximo não pode ser menor que o mínimo.');
            }
        };
    }

    /**
     * Unique among this company's products, trashed ones included (they still hold the SKU).
     */
    private function uniqueSku(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = Product::withTrashed()
                ->where('sku', $value)
                ->when($this->product?->exists, fn ($query) => $query->whereKeyNot($this->product?->getKey()))
                ->exists();

            if ($taken) {
                $fail(self::duplicateMessage());
            }
        };
    }

    private static function intOrNull(string $value): ?int
    {
        return $value === '' ? null : (int) $value;
    }

    private static function duplicateMessage(): string
    {
        return 'Já existe um produto com este SKU. Se ele foi excluído, restaure-o na lixeira.';
    }
}
