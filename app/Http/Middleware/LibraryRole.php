<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class LibraryRole
{
    public function handle(Request $request, Closure $next, ?string $role = null): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Inertia::clearHistory();

            return redirect()->route('library')->with('error', 'This account is inactive. Contact the library desk for help.');
        }

        abort_unless($role === null || $user?->role === $role, 403);

        if ($user?->needsProfileSetup() && ! $request->routeIs('profile', 'profile.*', 'user.profile', 'user.profile.*')) {
            return redirect()->route('profile', status: $request->isMethodSafe() ? 302 : 303);
        }

        return $next($request);
    }
}
