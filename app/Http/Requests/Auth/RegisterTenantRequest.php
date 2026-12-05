<?php

namespace App\Http\Requests\Auth;

use App\Rules\ValidCnpj;
use App\Support\Cnpj;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RegisterTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'min:2', 'max:120'],
            'cnpj' => ['nullable', 'string', 'size:14', new ValidCnpj, 'unique:tenants,cnpj'],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_name' => 'nome da empresa',
            'cnpj' => 'CNPJ',
            'name' => 'seu nome',
            'email' => 'e-mail',
            'password' => 'senha',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'Informe o campo :attribute.',
            'min' => 'O campo :attribute precisa ter pelo menos :min caracteres.',
            'max' => 'O campo :attribute pode ter no máximo :max caracteres.',
            'email' => 'Informe um e-mail válido.',
            'email.unique' => 'Já existe uma conta com este e-mail.',
            'cnpj.size' => 'O CNPJ precisa ter 14 caracteres.',
            'cnpj.unique' => 'Já existe uma empresa cadastrada com este CNPJ.',
            'password.confirmed' => 'A confirmação da senha não confere.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $cnpj = $this->input('cnpj');

        $this->merge([
            'company_name' => is_string($this->input('company_name')) ? trim($this->input('company_name')) : $this->input('company_name'),
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            // Accept "12.345.678/0001-95" or the alphanumeric "12.ABC.345/01DE-35" as typed;
            // stored without punctuation, letters uppercased, check digits verified.
            'cnpj' => is_string($cnpj) ? (Cnpj::normalize($cnpj) ?: null) : $cnpj,
        ]);
    }
}
