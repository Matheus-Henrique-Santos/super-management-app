<?php

namespace App\Livewire\Forms;

use App\Enums\BrazilianState;
use App\Models\Warehouse;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Warehouse form shared by the create and edit screens.
 */
class WarehouseForm extends Form
{
    public ?Warehouse $warehouse = null;

    public string $code = '';

    public string $name = '';

    public string $city = '';

    public string $state = '';

    public function setWarehouse(Warehouse $warehouse): void
    {
        $this->warehouse = $warehouse;
        $this->code = $warehouse->code;
        $this->name = $warehouse->name;
        $this->city = (string) $warehouse->city;
        $this->state = (string) $warehouse->state?->value;
    }

    public function persist(): Warehouse
    {
        $this->code = Warehouse::normalizeCode($this->code);
        $this->name = trim($this->name);
        $this->city = trim($this->city);

        $this->validate();

        $warehouse = $this->warehouse ?? new Warehouse;

        $warehouse->fill([
            'code' => $this->code,
            'name' => $this->name,
            'city' => $this->city ?: null,
            'state' => $this->state ?: null,
        ]);

        try {
            $warehouse->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['form.code' => self::duplicateMessage()]);
        }

        $this->setWarehouse($warehouse);

        return $warehouse;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:'.Warehouse::CODE_PATTERN, $this->uniqueCode()],
            'name' => ['required', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::enum(BrazilianState::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'code.regex' => 'Use até 12 letras, números ou hífens, começando por letra ou número.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'code' => 'código',
            'name' => 'nome',
            'city' => 'cidade',
            'state' => 'UF',
        ];
    }

    private function uniqueCode(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = Warehouse::query()
                ->where('code', $value)
                ->when($this->warehouse?->exists, fn ($query) => $query->whereKeyNot($this->warehouse?->getKey()))
                ->exists();

            if ($taken) {
                $fail(self::duplicateMessage());
            }
        };
    }

    private static function duplicateMessage(): string
    {
        return 'Já existe uma filial com este código.';
    }
}
