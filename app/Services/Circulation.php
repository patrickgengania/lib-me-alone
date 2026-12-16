<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\LibrarySetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Circulation
{
    public function __construct(private HoldQueue $holds, private FineLedger $fines) {}

    public static function date(): Carbon
    {
        return today(config('library.timezone'));
    }

    public static function dueSoonThrough(): Carbon
    {
        // Date-only loans are due through the end of their local due date.
        return now(config('library.timezone'))->addRealHours(48)->startOfDay()->subDay();
    }

    public function request(User $member, Book $book): Borrowing
    {
        return DB::transaction(function () use ($member, $book) {
            $book = Book::query()->lockForUpdate()->findOrFail($book->id);
            $member = User::query()->lockForUpdate()->findOrFail($member->id);
            $this->holds->allocate($book);
            $this->ensure($member->is_active, 'This member account is inactive.');
            $this->ensure($book->status === 'active' && ($book->available_quantity > 0
                || $book->holds()->where('user_id', $member->id)->whereNotNull('book_copy_id')->exists()), 'No copies are currently available.');
            $this->ensure(! $book->borrowings()->where('user_id', $member->id)->whereIn('status', Borrowing::OPEN)->exists(),
                'You already have a request or loan for this title.');

            $loan = $this->newRequest($member, $book);
            LibraryNotifications::staff("request:{$loan->id}", "{$member->name} requested {$book->title}.", '/admin/borrowings?status=pending');

            return $loan;
        }, 3);
    }

    public function requestReturn(Borrowing $loan): void
    {
        DB::transaction(function () use ($loan) {
            $loan = Borrowing::lockForUpdate()->findOrFail($loan->id);
            $this->ensure($loan->status === 'borrowed', 'Only an active loan can be returned.');
            $this->ensure($loan->return_requested_at === null, 'A return has already been requested for this loan.');

            $loan->update(['return_requested_at' => now()]);
            LibraryNotifications::staff("return-request:{$loan->id}", "{$loan->user->name} requested to return {$loan->book->title}.",
                route('admin.borrowings.index', ['status' => 'return_requested'], absolute: false));
        }, 3);
    }

    public function transition(Borrowing $borrowing, string $action, ?string $reason = null): void
    {
        DB::transaction(function () use ($borrowing, $action, $reason) {
            $book = Book::withTrashed()->lockForUpdate()->findOrFail($borrowing->book_id);
            $member = User::query()->lockForUpdate()->findOrFail($borrowing->user_id);
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);

            if ($action === 'return') {
                $this->checkIn($book, $borrowing);

                return;
            }

            $this->ensure($borrowing->status === 'pending', 'This request has already been processed.');
            if ($action === 'approve') {
                $this->checkOut($book, $member, $borrowing);

                return;
            }

            $borrowing->update(['status' => $action === 'reject' ? 'rejected' : 'cancelled', 'rejection_reason' => $reason]);
            if ($action === 'reject') {
                $hold = $book->holds()->where('user_id', $borrowing->user_id)->first();
                if ($hold?->book_copy_id) {
                    $this->holds->release($hold);
                    $this->holds->allocate($book);
                }
                LibraryNotifications::send($borrowing->user_id, "decline:{$borrowing->id}", "Your request for {$book->title} was declined.", '/user/borrowing-history');
            }
        }, 3);
    }

    public function desk(User $member, Book $book, string $action, ?int $copyId): void
    {
        DB::transaction(function () use ($member, $book, $action, $copyId) {
            $book = Book::withTrashed()->lockForUpdate()->findOrFail($book->id);
            $member = User::query()->lockForUpdate()->findOrFail($member->id);
            $open = $book->borrowings()->where('user_id', $member->id)->whereIn('status', Borrowing::OPEN)->lockForUpdate()->get();
            $loan = $open->firstWhere('status', 'borrowed');
            if ($action === 'in') {
                $this->ensure($loan && (! $copyId || $loan->book_copy_id === $copyId), 'No matching active loan was found.');
                $this->checkIn($book, $loan);

                return;
            }

            $this->ensure(! $loan, 'This member already has an active loan for the title.');
            $this->checkOut($book, $member, $open->firstWhere('status', 'pending') ?? $this->newRequest($member, $book), $copyId);
        }, 3);
    }

    public function renew(User $member, Borrowing $loan): void
    {
        abort_unless($member->id === $loan->user_id, 403);
        DB::transaction(function () use ($loan) {
            $book = Book::query()->lockForUpdate()->findOrFail($loan->book_id);
            User::query()->lockForUpdate()->findOrFail($loan->user_id);
            $loan = Borrowing::lockForUpdate()->findOrFail($loan->id);
            $settings = LibrarySetting::values();
            $this->holds->allocate($book);
            $this->ensure($loan->status === 'borrowed' && $loan->due_date && $loan->due_date->toDateString() >= self::date()->toDateString(),
                'Only current, non-overdue loans can be renewed.');
            $this->ensure($loan->renewals < (int) $settings['max_renewals'], 'The renewal limit for this loan has been reached.');
            $this->ensure(! $book->holds()->whereIn('user_id', User::where('is_active', true)->select('id'))->exists(),
                'This title has an active hold.');
            $loan->update([
                'original_due_date' => $loan->renewals === 0 ? $loan->due_date : $loan->original_due_date,
                'renewals' => $loan->renewals + 1,
                'due_date' => $loan->due_date->copy()->addDays((int) $settings['loan_days']),
            ]);
        }, 3);
    }

    public function changeCopyStatus(Book $book, BookCopy $copy, string $status, string $reason): void
    {
        DB::transaction(function () use ($book, $copy, $status, $reason) {
            $book = Book::lockForUpdate()->findOrFail($book->id);
            $copy = $book->copies()->findOrFail($copy->id);
            $previous = $copy->status;
            $this->ensure(in_array($status, BookCopy::DISPOSITIONS[$previous] ?? [], true), 'This copy’s current status does not allow that change.');

            if ($previous === BookCopy::LOANED) {
                $identity = $book->borrowings()->where('book_copy_id', $copy->id)->where('status', 'borrowed')->first();
                $this->ensure($identity !== null, 'The active loan for this copy could not be found.');
                User::lockForUpdate()->findOrFail($identity->user_id);
                $loan = Borrowing::lockForUpdate()->findOrFail($identity->id);
                $rate = FineLedger::cents(LibrarySetting::values()['daily_fine_rate']);
                $loan->update([
                    'status' => 'lost', 'lost_date' => self::date(),
                    'fine_amount' => $this->fines->chargedCents($loan, $rate) / 100,
                ]);
                LibraryNotifications::send($loan->user_id, "lost:{$loan->id}", "The library recorded {$book->title} as lost. Contact the library desk if you find it.", '/user/borrowing-history');
            }

            if ($previous === BookCopy::HELD) {
                $hold = $book->holds()->where('book_copy_id', $copy->id)->first();
                if ($hold) {
                    $hold->update(['book_copy_id' => null, 'pickup_deadline' => null]);
                    LibraryNotifications::send($hold->user_id, 'hold-requeued:'.Str::ulid(),
                        "Your pickup copy of {$book->title} became unavailable. Your place in line was kept.", '/user/borrowings');
                }
            }

            $copy->update(['status' => $status, 'status_reason' => $reason]);
            $this->holds->allocate($book);
            ActivityLog::create(['actor_id' => auth()->id(),
                'description' => Str::limit("Copy {$copy->barcode}: {$previous} to {$status}. {$reason}", 255, '')]);
        }, 3);
    }

    public function maintain(): void
    {
        Book::whereHas('holds')->eachById(function (Book $book) {
            DB::transaction(function () use ($book) {
                $this->holds->allocate(Book::lockForUpdate()->findOrFail($book->id));
            }, 3);
        });

        Borrowing::with('book')->where('status', 'borrowed')->where('due_date', '<=', self::dueSoonThrough()->toDateString())
            ->eachById(function (Borrowing $loan) {
                $due = $loan->due_date->toDateString();
                $kind = $due < self::date()->toDateString() ? 'overdue' : 'due-soon';
                $message = $kind === 'overdue' ? "{$loan->book->title} is overdue." : "{$loan->book->title} is due on {$due}.";
                LibraryNotifications::send($loan->user_id, "{$kind}:{$loan->id}:{$due}", $message, '/user/borrowings');
            });
    }

    private function newRequest(User $member, Book $book): Borrowing
    {
        return $book->borrowings()->create([
            'user_id' => $member->id, 'request_date' => self::date(), 'requested_at' => now(), 'status' => 'pending',
        ]);
    }

    private function checkOut(Book $book, User $member, Borrowing $loan, ?int $copyId = null): void
    {
        $this->ensure($member->is_active, 'This member account is inactive.');
        $this->ensure(! $book->trashed() && $book->status === 'active', 'This title is unavailable.');
        $settings = LibrarySetting::values();
        $rate = FineLedger::cents($settings['daily_fine_rate']);
        $limit = (int) $settings['max_active_loans'];
        $this->ensure($member->borrowings()->where('status', 'borrowed')->count() < $limit,
            "This member has reached the limit of {$limit} active loans.");
        $this->ensure($this->fines->balance($member, $rate) <= FineLedger::cents($settings['max_outstanding_fine']),
            'This member’s outstanding fines exceed the checkout limit.');
        $this->holds->allocate($book);
        $hold = $book->holds()->where('user_id', $member->id)->whereNotNull('book_copy_id')->first();
        $copy = $hold ? $hold->copy : $book->copies()->lendable()->when($copyId, fn ($query) => $query->whereKey($copyId))->orderBy('id')->first();
        $this->ensure($copy && (! $copyId || $copy->id === $copyId), 'No matching copy is available for this member.');
        $copy->update(['status' => BookCopy::LOANED]);
        $hold?->delete();
        $date = self::date();
        $dueDate = $date->copy()->addDays((int) $settings['loan_days']);
        $loan->update([
            'status' => 'borrowed', 'approved_date' => $date, 'borrowed_date' => $date, 'book_copy_id' => $copy->id,
            'due_date' => $dueDate, 'original_due_date' => $dueDate,
            'daily_fine_cents' => $rate,
        ]);
        $book->syncAvailability();
        ActivityLog::create(['actor_id' => auth()->id(), 'description' => "Approved loan for {$book->title}"]);
        LibraryNotifications::send($member->id, "approve:{$loan->id}", "Your loan for {$book->title} was approved.", '/user/borrowings');
    }

    private function checkIn(Book $book, Borrowing $loan): void
    {
        $this->ensure($loan->status === 'borrowed', 'Only an active loan can be returned.');
        $receivedAt = now();
        $loan->returned_date = $receivedAt->copy()->setTimezone(config('library.timezone'))->toDateString();
        $fine = $this->fines->chargedCents($loan, FineLedger::cents(LibrarySetting::values()['daily_fine_rate'])) / 100;
        $loan->update(['status' => 'returned', 'returned_at' => $receivedAt, 'fine_amount' => $fine]);
        $loan->copy()->update(['status' => BookCopy::AVAILABLE]);
        $this->holds->allocate($book);
        ActivityLog::create(['actor_id' => auth()->id(), 'description' => "Checked in {$book->title}"]);
        LibraryNotifications::staff("return:{$loan->id}", "{$book->title} was checked in.", '/admin/borrowing-history');
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['action' => $message]);
        }
    }
}
