<?php

namespace App\Http\Requests\Tenant\Admin\User;

use App\Models\User;
use App\Services\Authorisation\Enums\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('user')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($this->route('user')),
            ],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in(array_column($this->user()?->assignableRoles() ?? [], 'value'))],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'roles.*.in' => __('users.validation.role_not_allowed'),
        ];
    }

    /**
     * The only Super Admin has to stay one
     *
     * @return array<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->route('user');

                if (
                    $this->has('roles')
                    && ! in_array(Role::SuperAdmin->value, $this->array('roles'), true)
                    && $user instanceof User
                    && $user->isOnlySuperAdmin()
                ) {
                    $validator->errors()->add('roles', __('users.validation.only_super_admin'));
                }
            },
        ];
    }
}
