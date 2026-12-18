<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AccountController extends Controller
{
    public function login(AccountRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        if (! Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'We couldn’t sign you in with those credentials.']);
        }

        return $this->finishSignIn($request, $request->user());
    }

    public function register(AccountRequest $request): RedirectResponse
    {
        try {
            $user = User::create($request->validated());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email is already in use.']);
        }
        event(new Registered($user));
        Auth::login($user);

        return $this->finishSignIn($request, $user);
    }

    public function dashboard(): RedirectResponse
    {
        return redirect()->route('library');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect()->route('login')->with([
            'success' => 'See you again!',
            'study_motion' => 'exit',
        ]);
    }

    public function sendReset(AccountRequest $request): RedirectResponse
    {
        Password::sendResetLink($request->validated());

        return back()->with('success', 'If an account matches that email, you’ll receive a password reset link.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('Auth', ['mode' => 'reset', 'token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(AccountRequest $request): RedirectResponse
    {
        $status = Password::reset(
            $request->safe()->only(['email', 'password', 'token']) + ['password_confirmation' => $request->input('password_confirmation')],
            function (User $user, string $password) {
                $this->replacePassword($user, $password);
                $user->clearDatabaseSessions();
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return redirect()->route('login')->with('success', 'Password reset. Sign in with your new password.');
    }

    public function profile(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile', [
            'profile' => $user->only('display_name', 'phone', 'bio', 'favorite_genre'),
            'googleConnected' => $user->google_subject !== null,
            'setupRequired' => $user->needsProfileSetup(),
            'libraryCard' => $user->role === 'user' ? [
                'number' => $user->libraryCardNumber(),
                'issued' => $user->created_at?->format('M Y'),
            ] : null,
        ]);
    }

    public function deferProfileSetup(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->needsProfileSetup()) {
            User::whereKey($user->id)->whereNull('profile_setup_deferred_at')
                ->update(['profile_setup_deferred_at' => now()]);
        }

        return redirect()->route('library')->with('success', 'You can finish your profile from Account settings.');
    }

    public function update(AccountRequest $request): RedirectResponse
    {
        $account = $request->user();
        $email = $request->validated('email');
        $emailChanged = $email !== null && $email !== $account->email;
        $fields = $request->safe()->except(['email', 'current_password', 'avatar']);
        $avatar = $request->file('avatar');
        $name = $avatar?->store('', 'avatars');
        if ($avatar && ! $name) {
            throw ValidationException::withMessages(['avatar' => 'The avatar could not be saved. Try again.']);
        }

        $previous = null;
        try {
            $user = DB::transaction(function () use ($account, $email, $emailChanged, $fields, $name, &$previous) {
                $current = User::lockForUpdate()->findOrFail($account->id);
                if ($email !== null && ($current->email !== $account->email || $current->password !== $account->password)) {
                    throw ValidationException::withMessages(['email' => 'Your account changed. Reload your profile and try again.']);
                }

                $current->fill($fields);
                if ($emailChanged) {
                    Password::deleteToken($current);
                    $current->forceFill([
                        'email' => $email,
                        'email_verified_at' => null,
                        'remember_token' => Str::random(60),
                    ]);
                }
                if ($name) {
                    $previous = $current->avatar_url;
                    $current->avatar_url = Storage::disk('avatars')->url($name);
                }
                $current->save();
                if ($emailChanged) {
                    Password::deleteToken($current);
                }

                return $current;
            }, 3);
        } catch (Throwable $exception) {
            if ($name) {
                Storage::disk('avatars')->delete($name);
            }
            if ($emailChanged && $exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => 'This email is already in use.']);
            }
            throw $exception;
        }

        if ($name && str_starts_with($previous ?? '', '/uploads/avatars/')) {
            Storage::disk('avatars')->delete(basename($previous));
        }

        if ($emailChanged) {
            Auth::setUser($user);
            $user->clearDatabaseSessions($request->session()->getId());
            $request->session()->regenerate(true);
            Inertia::clearHistory();
        }

        if ($account->needsProfileSetup() && ! $user->needsProfileSetup()) {
            return redirect()->route('library')->with('success', 'Profile setup complete.');
        }

        return back()->with('success', 'Profile updated.');
    }

    public function changePassword(AccountRequest $request): RedirectResponse
    {
        $user = $request->user();
        $this->replacePassword($user, $request->validated('password'), $user->password);
        $user->clearDatabaseSessions($request->session()->getId());
        $request->session()->regenerate(true);

        return back()->with('success', 'Password updated.');
    }

    private function replacePassword(User $user, string $password, ?string $expected = null): void
    {
        DB::transaction(function () use ($user, $password, $expected) {
            $current = User::lockForUpdate()->findOrFail($user->id);
            if ($expected !== null && $current->password !== $expected) {
                throw ValidationException::withMessages(['current_password' => 'Your password changed. Try again.']);
            }

            $current->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        }, 3);
    }

    private function finishSignIn(Request $request, User $user): RedirectResponse
    {
        $request->session()->regenerate(true);
        Inertia::clearHistory();

        return redirect()->route($user->needsProfileSetup() ? 'profile' : 'library')
            ->with(['success' => "Welcome, {$user->name}", 'study_motion' => 'enter']);
    }
}
