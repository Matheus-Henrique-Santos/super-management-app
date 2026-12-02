<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AcceptInvitationRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'seu nome', 'password' => 'senha'];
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
            'password.confirmed' => 'A confirmação da senha não confere.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        $this->merge(['name' => is_string($name) ? trim($name) : $name]);
    }
}
