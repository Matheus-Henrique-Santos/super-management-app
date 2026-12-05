<?php

namespace App\Http\Requests\Team;

use App\Enums\ApiAbility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreApiTokenRequest extends FormRequest
{
    /** Expiry choices offered on the form, in days. */
    public const EXPIRY_OPTIONS = [30, 90, 365];

    public function authorize(): bool
    {
        return $this->user()?->can('manage-api-tokens') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['required', 'string', 'distinct', Rule::enum(ApiAbility::class)],
            'expires_in_days' => ['nullable', 'integer', Rule::in(self::EXPIRY_OPTIONS)],
        ];
    }

    /**
     * @return list<ApiAbility>
     */
    public function abilities(): array
    {
        /** @var list<string> $values */
        $values = $this->validated('abilities');

        return array_map(fn (string $value): ApiAbility => ApiAbility::from($value), $values);
    }

    public function expiresInDays(): ?int
    {
        return $this->filled('expires_in_days') ? $this->integer('expires_in_days') : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'abilities.required' => 'Escolha ao menos uma permissão para o token.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'abilities' => 'permissões',
            'abilities.*' => 'permissão',
            'expires_in_days' => 'validade',
        ];
    }
}
