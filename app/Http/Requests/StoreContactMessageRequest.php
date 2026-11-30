<?php

namespace App\Http\Requests;

use App\Enums\ContactReason;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContactMessageRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:50'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[\d\s().-]{8,20}$/'],
            'email' => ['required', 'email', 'max:80'],
            'reason' => ['required', Rule::enum(ContactReason::class)],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'phone' => 'telefone',
            'email' => 'e-mail',
            'reason' => 'motivo do contato',
            'message' => 'mensagem',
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
            'phone.regex' => 'Informe um telefone válido, com DDD.',
            'reason.enum' => 'Escolha um motivo de contato válido.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
        ]);
    }
}
