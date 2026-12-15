<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = mb_strtolower(config('library.admin_email'));
        $user = User::where('email', $email)->first();
        if ($user) {
            if ($user->role !== 'admin') {
                throw new RuntimeException('The configured administrator email is already used by a member.');
            }

            return;
        }

        $password = config('library.admin_password');
        if (! $password && app()->environment('local', 'testing')) {
            $password = 'FolioDesk!2026';
        }

        Validator::make(['email' => $email, 'password' => $password], [
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
        ])->validate();

        $admin = new User([
            'name' => 'Library Administrator',
            'email' => $email,
            'password' => $password,
        ]);
        $admin->forceFill(['role' => 'admin', 'is_active' => true])->save();
    }
}
