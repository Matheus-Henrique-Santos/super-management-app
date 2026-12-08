<?php

namespace App\Http\Requests\Team;

use App\Enums\TenantRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRoleRequest extends FormRequest
{
    /**
     * Own bag: the invitation form on the same page also has a "role" field, and
     * an error here must not show up under it.
     *
     * @var string
     */
    protected $errorBag = 'member';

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
            'role.required' => 'Escolha um papel.',
            'role.enum' => 'Papel inválido.',
        ];
    }
}
