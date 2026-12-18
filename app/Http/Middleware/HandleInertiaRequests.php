<?php

namespace App\Http\Middleware;

use App\Services\GoogleIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        Inertia::encryptHistory($request->user() !== null);

        return [
            ...parent::share($request),
            'auth' => ['user' => fn () => $request->user()?->only('id', 'name', 'email', 'role', 'avatar_url')],
            'googleSignIn' => fn () => GoogleIdentity::configured(),
            'libraryTimezone' => config('library.timezone'),
            'unreadNotifications' => fn () => $request->user()
                ? DB::table('library_notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->count()
                : 0,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'studyMotion' => fn () => $request->session()->get('study_motion'),
                'checkoutResolution' => fn () => $request->session()->get('checkoutResolution'),
                'checkinResult' => fn () => $request->session()->get('checkinResult'),
            ],
        ];
    }
}
