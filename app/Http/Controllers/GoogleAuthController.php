<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GoogleIdentity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class GoogleAuthController extends Controller
{
    public function start(Request $request, GoogleIdentity $google): Response
    {
        return $this->begin($request, $google);
    }

    public function link(Request $request, GoogleIdentity $google): Response
    {
        return $this->begin($request, $google, $request->user()->id);
    }

    public function callback(Request $request, GoogleIdentity $google): RedirectResponse
    {
        $flow = $request->session()->pull('google_oauth');
        $destination = $request->user() ? 'profile' : 'login';
        $state = $request->query('state');
        if (! GoogleIdentity::configured() || ! $flow || $flow['user_id'] !== $request->user()?->id
            || ! is_string($state) || ! hash_equals($flow['state'], $state)
            || $flow['started_at'] <= now()->subMinutes(10)->timestamp) {
            return redirect()->route($destination)->with('error', 'Google sign-in expired or could not be verified. Start again.');
        }

        if ($request->query->has('error')) {
            return redirect()->route($destination)->with('error', 'Google sign-in was cancelled or denied.');
        }

        $code = $request->query('code');
        $identity = is_string($code) && $code !== '' && strlen($code) <= 4096 ? $google->identity($code, $flow) : null;
        if (! $identity) {
            return redirect()->route($destination)->with('error', 'Google sign-in could not be verified. Try again.');
        }

        try {
            $result = DB::transaction(fn () => $flow['user_id']
                ? $this->linkAccount($flow['user_id'], $identity)
                : $this->findOrCreateAccount($identity), 3);
        } catch (UniqueConstraintViolationException) {
            $result = 'This Google account or email address is already in use. Start again or sign in with email.';
        }

        if (is_string($result)) {
            return redirect()->route($destination)->with('error', $result);
        }

        if ($flow['user_id']) {
            return redirect()->route('profile')->with('success', 'Google account connected.');
        }

        Auth::login($result);
        $request->session()->regenerate(true);
        Inertia::clearHistory();

        return redirect()->route($result->needsProfileSetup() ? 'profile' : 'library')
            ->with(['success' => "Welcome, {$result->name}", 'study_motion' => 'enter']);
    }

    private function begin(Request $request, GoogleIdentity $google, ?int $userId = null): Response
    {
        if (! GoogleIdentity::configured()) {
            return redirect()->route($userId ? 'profile' : 'login')->with('error', 'Google sign-in is unavailable until the library sets up its Google client.');
        }

        $flow = [
            'state' => Str::random(64),
            'nonce' => Str::random(64),
            'verifier' => Str::random(64),
            'started_at' => now()->timestamp,
            'user_id' => $userId,
        ];
        $request->session()->put('google_oauth', $flow);

        return Inertia::location($google->authorizationUrl($flow));
    }

    private function linkAccount(int $userId, array $identity): User|string
    {
        $user = User::lockForUpdate()->findOrFail($userId);
        if (! $user->is_active || mb_strtolower($user->email) !== $identity['email']) {
            return 'Choose the Google account with the same email address as your library account.';
        }
        if ($user->google_subject !== null && $user->google_subject !== $identity['subject']) {
            return 'Your library account already has a different Google account connected.';
        }

        $user->forceFill(['google_subject' => $identity['subject']])->save();

        return $user;
    }

    private function findOrCreateAccount(array $identity): User|string
    {
        $user = User::where('google_subject', $identity['subject'])->lockForUpdate()->first();
        if ($user) {
            return $user->is_active ? $user : 'This account is inactive. Contact the library desk for help.';
        }

        if (User::where('email', $identity['email'])->exists()) {
            return 'Sign in with email first, then connect Google under Profile to keep your existing library account.';
        }

        $user = new User(['name' => $identity['name'], 'email' => $identity['email'], 'password' => Str::random(64)]);
        $user->forceFill(['google_subject' => $identity['subject'], 'email_verified_at' => now()])->save();

        return $user;
    }
}
