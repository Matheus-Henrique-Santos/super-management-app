<?php

namespace App\Livewire\Forms;

use App\Enums\BrazilianState;
use App\Models\Supplier;
use App\Rules\ValidCnpj;
use App\Support\Cnpj;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Supplier form shared by the create and edit screens. Fields hold what the
 * user typed; values are normalized before validation and saved through the
 * model casts (CNPJ as 14 characters, UF as enum).
 */
class SupplierForm extends Form
{
    public ?Supplier $supplier = null;

    public string $name = '';

    public string $tradeName = '';

    public string $cnpj = '';

    public string $email = '';

    public string $phone = '';

    public string $city = '';

    public string $state = '';

    public function setSupplier(Supplier $supplier): void
    {
        $this->supplier = $supplier;
        $this->name = $supplier->name;
        $this->tradeName = (string) $supplier->trade_name;
        $this->cnpj = $supplier->cnpj->formatted();
        $this->email = (string) $supplier->email;
        $this->phone = (string) $supplier->phone;
        $this->city = (string) $supplier->city;
        $this->state = (string) $supplier->state?->value;
    }

    public function persist(): Supplier
    {
        $this->name = trim($this->name);
        $this->tradeName = trim($this->tradeName);
        $this->email = mb_strtolower(trim($this->email));
        $this->phone = trim($this->phone);
        $this->city = trim($this->city);

        $this->validate();

        $supplier = $this->supplier ?? new Supplier;

        $supplier->fill([
            'name' => $this->name,
            'trade_name' => $this->tradeName ?: null,
            'cnpj' => Cnpj::fromString($this->cnpj),
            'email' => $this->email ?: null,
            'phone' => $this->phone ?: null,
            'city' => $this->city ?: null,
            'state' => $this->state ?: null,
        ]);

        try {
            $supplier->save();
        } catch (UniqueConstraintViolationException) {
            // Two people registering the same CNPJ at the same time: the index decides.
            throw ValidationException::withMessages(['form.cnpj' => self::duplicateMessage()]);
        }

        $this->setSupplier($supplier);

        return $supplier;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'tradeName' => ['nullable', 'string', 'max:150'],
            'cnpj' => ['required', 'string', new ValidCnpj, $this->uniqueCnpj()],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::enum(BrazilianState::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'razão social',
            'tradeName' => 'nome fantasia',
            'cnpj' => 'CNPJ',
            'email' => 'e-mail',
            'phone' => 'telefone',
            'city' => 'cidade',
            'state' => 'UF',
        ];
    }

    /**
     * Unique among this company's suppliers, trashed ones included (they still hold the CNPJ).
     * The tenant scope limits the lookup; other companies may register the same supplier.
     */
    private function uniqueCnpj(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $cnpj = is_string($value) ? Cnpj::tryFrom($value) : null;

            if ($cnpj === null) {
                return;
            }

            $taken = Supplier::withTrashed()
                ->where('cnpj', $cnpj->value)
                ->when($this->supplier?->exists, fn ($query) => $query->whereKeyNot($this->supplier?->getKey()))
                ->exists();

            if ($taken) {
                $fail(self::duplicateMessage());
            }
        };
    }

    private static function duplicateMessage(): string
    {
        return 'Já existe um fornecedor com este CNPJ. Se ele foi excluído, restaure-o na lixeira.';
    }
}
