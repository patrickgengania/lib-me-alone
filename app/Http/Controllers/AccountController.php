<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function login(AccountRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        if (! Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'We couldn’t sign you in with those credentials.']);
        }

        $request->session()->regenerate();

        return $this->dashboard()->with(['success' => 'You are signed in.', 'study_motion' => 'enter']);
    }

    public function register(AccountRequest $request): RedirectResponse
    {
        $user = User::create($request->validated());
        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return $this->dashboard()->with('success', 'Your library account is ready.');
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

        return redirect()->route('library')->with([
            'success' => 'Leaving the study — session closed',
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
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $this->clearSessions($user);
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return redirect()->route('login')->with('success', 'Password reset. Sign in with your new password.');
    }

    public function update(AccountRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return back()->with('success', 'Profile updated.');
    }

    public function changePassword(AccountRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill(['password' => $request->validated('password'), 'remember_token' => Str::random(60)])->save();
        $this->clearSessions($user, $request->session()->getId());
        $request->session()->regenerate();

        return back()->with('success', 'Password updated.');
    }

    private function clearSessions(User $user, ?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)
                ->when($except, fn ($query) => $query->where('id', '<>', $except))
                ->delete();
        }
    }
}
