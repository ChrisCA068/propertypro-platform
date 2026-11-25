<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare inputs before validation for backward compatibility with legacy 'name'.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('name') && (! $this->filled('first_name') || ! $this->filled('last_name'))) {
            $parts = explode(' ', trim((string)$this->input('name')), 2);
            $this->merge([
                'first_name' => $this->input('first_name') ?: ($parts[0] ?? 'User'),
                'last_name'  => $this->input('last_name') ?: ($parts[1] ?? 'Member'),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['required', 'string', 'max:100'],
            'name'       => ['nullable', 'string', 'max:255'],
            'email'      => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone'      => ['nullable', 'string', 'max:30', 'unique:users,phone'],
            'password'   => ['required', 'confirmed', Password::defaults()],
            'ref'        => ['nullable', 'string', 'max:32'],
            'role'       => ['prohibited'], // Privileged roles prohibited in public investor registration
        ];
    }
}
