<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class LibraryNotifications
{
    public static function send(int $member, string $key, string $message, string $url): void
    {
        DB::table('library_notifications')->upsert([
            'user_id' => $member, 'event_key' => $key, 'message' => $message,
            'url' => $url, 'created_at' => now(),
        ], ['user_id', 'event_key'], ['event_key']);
    }

    public static function staff(string $key, string $message, string $url): void
    {
        foreach (User::where('role', 'admin')->where('is_active', true)->pluck('id') as $id) {
            self::send($id, $key, $message, $url);
        }
    }
}
