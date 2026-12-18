<?php

namespace App\Http\Requests;

use App\Rules\MailDomain;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $email = ['bail', 'required', 'string', 'max:254', 'email:rfc'];
        $password = ['bail', 'required', 'string', 'min:8', 'max:72',
            function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Choose a password that fits within 72 bytes and contains no null characters.');
                }
                foreach ([
                    '/[A-Z]/' => 'Include at least 1 uppercase letter (A-Z).',
                    '/[a-z]/' => 'Include at least 1 lowercase letter (a-z).',
                    '/[0-9].*[0-9]/s' => 'Include at least 2 numbers (0-9).',
                    '/[!@#$%^&*]/' => 'Include at least 1 special character (!@#$%^&*).',
                ] as $pattern => $message) {
                    if (! preg_match($pattern, $value)) {
                        $fail($message);
                    }
                }
            },
        ];
        $confirmation = ['bail', 'required', 'string', 'same:password'];
        $name = ['required', 'string', 'max:120'];

        return match ($this->route()->getName()) {
            'login.store' => ['email' => $email, 'password' => ['required', 'string', 'max:72'], 'remember' => ['sometimes', 'boolean']],
            'register.store' => [
                'name' => $name,
                'email' => [...$email, Rule::unique('users', 'email'), app(MailDomain::class)],
                'password' => $password,
                'password_confirmation' => $confirmation,
            ],
            'password.email' => ['email' => $email],
            'password.update' => [
                'email' => $email,
                'token' => ['required', 'string', 'max:255'],
                'password' => $password,
                'password_confirmation' => $confirmation,
            ],
            'profile.update', 'admin.profile.update', 'user.profile.update' => $this->profileRules($name, $email),
            'profile.password', 'admin.profile.password', 'user.profile.password' => [
                'current_password' => ['required', 'string', 'current_password'],
                'password' => [...$password, 'different:current_password'],
                'password_confirmation' => $confirmation,
            ],
        };
    }

    public function messages(): array
    {
        return ['password_confirmation.same' => 'Passwords must match.'];
    }

    private function profileRules(array $name, array $email): array
    {
        $changingEmail = $this->has('email') && $this->input('email') !== $this->user()->email;
        $needsSetup = $this->user()->needsProfileSetup();

        return [
            'name' => $name,
            'email' => ['sometimes', ...$email, Rule::unique('users', 'email')->ignore($this->user()),
                ...($changingEmail ? [app(MailDomain::class)] : [])],
            'current_password' => $changingEmail ? ['required', 'string', 'current_password'] : ['exclude'],
            'display_name' => [...($needsSetup ? ['required'] : ['sometimes', 'nullable']), 'string', 'max:80'],
            'phone' => [...($needsSetup ? ['required'] : ['sometimes', 'nullable']),
                'string', 'max:32', 'regex:/\A[0-9+(). \-]+\z/'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'favorite_genre' => ['sometimes', 'nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ];
    }
}
