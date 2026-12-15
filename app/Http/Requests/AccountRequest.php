<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        $email = ['required', 'string', 'email', 'max:254'];
        $password = ['bail', 'required', 'string', 'max:72', Password::min(8), 'confirmed',
            function (string $attribute, string $value, \Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Choose a password that fits within 72 bytes and contains no null characters.');
                }
            },
        ];
        $name = ['required', 'string', 'max:120'];

        return match ($this->route()->getName()) {
            'login.store' => ['email' => $email, 'password' => ['required', 'string', 'max:72'], 'remember' => ['sometimes', 'boolean']],
            'register.store' => [
                'name' => $name,
                'email' => [...$email, Rule::unique('users', 'email')],
                'password' => $password,
            ],
            'password.email' => ['email' => $email],
            'password.update' => ['email' => $email, 'token' => ['required', 'string', 'max:255'], 'password' => $password],
            'admin.profile.update', 'user.profile.update' => ['name' => $name],
            'admin.profile.password', 'user.profile.password' => [
                'current_password' => ['required', 'string', 'current_password'],
                'password' => [...$password, 'different:current_password'],
            ],
        };
    }
}
