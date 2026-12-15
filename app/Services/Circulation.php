<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Circulation
{
    public static function date(): Carbon
    {
        return today(config('library.timezone'));
    }

    public function request(User $member, Book $book): Borrowing
    {
        return DB::transaction(function () use ($member, $book) {
            $book = Book::query()->lockForUpdate()->findOrFail($book->id);
            $member = User::query()->lockForUpdate()->findOrFail($member->id);
            $this->ensure($member->is_active, 'This member account is inactive.');
            $this->ensure($book->status === 'active' && $book->available_quantity > 0, 'No copies are currently available.');
            $this->ensure(! $book->borrowings()->where('user_id', $member->id)->whereIn('status', Borrowing::OPEN)->exists(),
                'You already have a request or loan for this title.');

            return $book->borrowings()->create([
                'user_id' => $member->id,
                'request_date' => self::date(),
                'status' => 'pending',
            ]);
        }, 3);
    }

    public function transition(Borrowing $borrowing, string $action, ?string $reason = null): void
    {
        DB::transaction(function () use ($borrowing, $action, $reason) {
            $book = Book::withTrashed()->lockForUpdate()->findOrFail($borrowing->book_id);
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);
            $date = self::date();

            if ($action === 'return') {
                $this->ensure($borrowing->status === 'borrowed', 'Only an active loan can be returned.');
                $book->increment('available_quantity');
                $borrowing->update(['status' => 'returned', 'returned_date' => $date]);

                return;
            }

            $this->ensure($borrowing->status === 'pending', 'This request has already been processed.');

            if ($action === 'approve') {
                $member = User::query()->lockForUpdate()->findOrFail($borrowing->user_id);
                $this->ensure($member->is_active, 'This member account is inactive.');
                $this->ensure(! $book->trashed() && $book->status === 'active' && $book->available_quantity > 0,
                    'No copies are currently available.');
                $book->decrement('available_quantity');
                $borrowing->update([
                    'status' => 'borrowed',
                    'approved_date' => $date,
                    'borrowed_date' => $date,
                    'due_date' => $date->copy()->addDays(14),
                ]);

                return;
            }

            $borrowing->update([
                'status' => match ($action) {
                    'reject' => 'rejected',
                    'cancel' => 'cancelled',
                },
                'rejection_reason' => $reason,
            ]);
        }, 3);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['action' => $message]);
        }
    }
}
