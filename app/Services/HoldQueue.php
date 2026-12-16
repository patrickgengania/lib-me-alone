<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookHold;
use App\Models\LibrarySetting;
use Illuminate\Support\Facades\DB;

class HoldQueue
{
    // The caller holds the title lock throughout allocation.
    public function allocate(Book $book): void
    {
        $expired = $book->holds()->whereNotNull('book_copy_id')->where(function ($query) {
            $query->where('pickup_deadline', '<=', now())
                ->orWhereIn('user_id', DB::table('users')->where('is_active', false)->select('id'));
        })->get();

        foreach ($expired as $hold) {
            $this->release($hold);
        }

        if (! $book->trashed() && $book->status === 'active') {
            $hours = (int) LibrarySetting::values()['hold_pickup_hours'];
            $waiting = $book->holds()->whereNull('book_copy_id')
                ->whereIn('user_id', DB::table('users')->where('is_active', true)->select('id'))
                ->lazyById(100);

            // Fetch each next copy after the previous assignment has been written.
            foreach ($waiting as $hold) {
                $copy = $book->copies()->lendable()->orderBy('id')->first();
                if (! $copy) {
                    break;
                }
                $copy->update(['status' => BookCopy::HELD]);
                $hold->update(['book_copy_id' => $copy->id, 'pickup_deadline' => now()->addHours($hours)]);
                LibraryNotifications::send($hold->user_id, 'hold-ready:'.str()->ulid(), "{$book->title} is ready for pickup.", "/user/books/{$book->id}");
            }

            if ($book->copies()->lendable()->exists()) {
                $alerts = DB::table('member_books')->where('book_id', $book->id)->where('availability_alert', true);
                foreach ((clone $alerts)->pluck('user_id') as $member) {
                    LibraryNotifications::send($member, 'available:'.$book->id.':'.str()->ulid(),
                        "{$book->title} is available.", "/user/books/{$book->id}");
                }
                $alerts->update(['availability_alert' => false]);
            }
        }

        $book->syncAvailability();
    }

    public function release(BookHold $hold): void
    {
        $hold->copy()->update(['status' => BookCopy::AVAILABLE]);
        $hold->delete();
    }
}
