<?php

namespace App\Http\Requests\Team;

use App\Enums\TenantRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-team') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // E-mails are unique across the whole platform: one person, one company.
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'role' => ['required', Rule::enum(TenantRole::class)],
        ];
    }

    public function role(): TenantRole
    {
        return TenantRole::from($this->string('role')->toString());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Informe o e-mail da pessoa convidada.',
            'email.email' => 'Informe um e-mail válido.',
            'email.max' => 'O e-mail pode ter no máximo :max caracteres.',
            'email.unique' => 'Este e-mail já tem uma conta no Super Gestão.',
            'role.required' => 'Escolha o papel da pessoa convidada.',
            'role.enum' => 'Papel inválido.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        $this->merge(['email' => is_string($email) ? mb_strtolower(trim($email)) : $email]);
    }
}
