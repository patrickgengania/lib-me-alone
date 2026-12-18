<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\LibrarySetting;
use App\Models\ReadingEntry;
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

    public function desk(User $member, Book $book, string $action, ?int $copyId, ?array $expected = null, bool $preview = false): array
    {
        return DB::transaction(function () use ($member, $book, $action, $copyId, $expected, $preview): array {
            $book = Book::withTrashed()->lockForUpdate()->findOrFail($book->id);
            $member = User::query()->lockForUpdate()->findOrFail($member->id);
            $open = $book->borrowings()->where('user_id', $member->id)->whereIn('status', Borrowing::OPEN)->lockForUpdate()->get();
            $loan = $open->firstWhere('status', 'borrowed');
            if ($action === 'in') {
                $this->ensure($loan && (! $copyId || $loan->book_copy_id === $copyId), 'No matching active loan was found.');
                $copy = $loan->copy;
                if ($preview) {
                    $this->ensure($copy !== null, 'This loan has no assigned copy. Open Borrowing requests to review it.');
                }
                $details = $this->deskDetails($member, $book, $copy, $loan->due_date?->toDateString(), $loan->id);
                $this->verifyDeskPreview($details, $expected);
                if (! $preview) {
                    $this->checkIn($book, $loan);
                    $details['destination'] = $this->returnDestination($book, $copy?->fresh());
                }

                return $details;
            }

            CheckoutBlocked::unless(! $loan, CheckoutBlocked::LOANS, 'This member already has an active loan for the title.');
            $pending = $open->firstWhere('status', 'pending');
            if ($preview) {
                // Resolve expired and queued holds exactly as checkout would, then discard those changes.
                DB::beginTransaction();
                try {
                    return $this->checkOut($book, $member, $pending, $copyId, preview: true);
                } finally {
                    DB::rollBack();
                }
            }

            $copyId ??= isset($expected['copy_id']) ? (int) $expected['copy_id'] : null;

            return $this->checkOut($book, $member, $pending, $copyId, $expected);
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
            $this->ensure(! $book->holds()->blocksRenewal()->exists(),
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

    private function checkOut(Book $book, User $member, ?Borrowing $loan, ?int $copyId = null, ?array $expected = null, bool $preview = false): array
    {
        CheckoutBlocked::unless($member->is_active, CheckoutBlocked::ACCOUNT, 'This member’s account is inactive.');
        CheckoutBlocked::unless(! $book->trashed() && $book->status === 'active', CheckoutBlocked::TITLE,
            $book->trashed() ? 'This title has been removed from the catalog.' : 'This title is inactive.');
        $settings = LibrarySetting::values();
        $rate = FineLedger::cents($settings['daily_fine_rate']);
        $limit = (int) $settings['max_active_loans'];
        CheckoutBlocked::unless($member->borrowings()->where('status', 'borrowed')->count() < $limit, CheckoutBlocked::LOANS,
            "This member has reached the limit of {$limit} active loans.");
        $balance = $this->fines->balance($member, $rate);
        $fineLimit = FineLedger::cents($settings['max_outstanding_fine']);
        CheckoutBlocked::unless($balance <= $fineLimit, CheckoutBlocked::FINES,
            sprintf('This member owes ₱%s. The checkout limit is ₱%s.', number_format($balance / 100, 2), number_format($fineLimit / 100, 2)));
        $this->holds->allocate($book);
        $hold = $book->holds()->where('user_id', $member->id)->whereNotNull('book_copy_id')->first();
        $copy = $hold ? $hold->copy : $book->copies()->lendable()->when($copyId, fn ($query) => $query->whereKey($copyId))->orderBy('id')->first();
        if (! $copy || ($copyId && $copy->id !== $copyId)) {
            throw $this->copyCheckoutBlocker($book, $copyId, $hold?->copy);
        }
        $date = self::date();
        $dueDate = $date->copy()->addDays((int) $settings['loan_days']);
        $details = $this->deskDetails($member, $book, $copy, $dueDate->toDateString());
        $this->verifyDeskPreview($details, $expected);
        if ($preview) {
            return $details;
        }

        $loan ??= $this->newRequest($member, $book);
        $copy->update(['status' => BookCopy::LOANED]);
        $hold?->delete();
        $loan->update([
            'status' => 'borrowed', 'approved_date' => $date, 'borrowed_date' => $date, 'book_copy_id' => $copy->id,
            'due_date' => $dueDate, 'original_due_date' => $dueDate,
            'daily_fine_cents' => $rate,
        ]);
        $this->updateReadingStatus($loan, 'reading');
        $book->syncAvailability();
        ActivityLog::create(['actor_id' => auth()->id(), 'description' => "Approved loan for {$book->title}"]);
        LibraryNotifications::send($member->id, "approve:{$loan->id}", "Your loan for {$book->title} was approved.", '/user/borrowings');

        return $details;
    }

    private function copyCheckoutBlocker(Book $book, ?int $copyId, ?BookCopy $pickupCopy): CheckoutBlocked
    {
        $requestedCopy = $copyId ? $book->copies()->find($copyId) : null;
        if ($requestedCopy?->status === BookCopy::HELD) {
            return CheckoutBlocked::because(CheckoutBlocked::HOLDS, 'This copy is reserved for another member.');
        }
        if ($pickupCopy) {
            return CheckoutBlocked::because(CheckoutBlocked::HOLDS, "This member has a different copy reserved for pickup. Scan {$pickupCopy->barcode}.");
        }
        if (! $copyId && $book->holds()->whereNotNull('book_copy_id')->exists()) {
            return CheckoutBlocked::because(CheckoutBlocked::HOLDS, 'No copy is available for checkout. This title has copies reserved for other members.');
        }

        $message = match ($requestedCopy?->status) {
            BookCopy::LOANED => 'This copy is already on loan.',
            BookCopy::MISSING => 'This copy is marked missing.',
            BookCopy::LOST => 'This copy is marked lost.',
            BookCopy::RETIRED => 'This copy has been retired.',
            BookCopy::AVAILABLE => match ($requestedCopy->condition) {
                'Repair' => 'This copy is in repair.',
                'Damaged' => 'This copy is marked damaged.',
                default => 'This copy is currently unavailable.',
            },
            default => $copyId ? 'This copy is no longer available.' : 'No physical copies are currently available for checkout.',
        };

        return CheckoutBlocked::because(CheckoutBlocked::COPIES, $message);
    }

    /** @return array{member_name: string, member_id: int, library_card_number: string, book_title: string, copy_id: int|null, barcode: string|null, due_date: string|null, loan_id: int|null} */
    private function deskDetails(User $member, Book $book, ?BookCopy $copy, ?string $dueDate, ?int $loanId = null): array
    {
        return [
            'member_name' => $member->name, 'member_id' => $member->id,
            'library_card_number' => $member->libraryCardNumber(), 'book_title' => $book->title,
            'copy_id' => $copy?->id, 'barcode' => $copy?->barcode, 'due_date' => $dueDate, 'loan_id' => $loanId,
        ];
    }

    private function verifyDeskPreview(array $details, ?array $expected): void
    {
        if ($expected !== null) {
            $this->ensure($details['copy_id'] === (int) $expected['copy_id']
                && $details['barcode'] === $expected['barcode']
                && $details['due_date'] === ($expected['due_date'] ?? null)
                && $details['loan_id'] === (isset($expected['loan_id']) ? (int) $expected['loan_id'] : null),
                'The transaction has changed. Preview it again before confirming.');
        }
    }

    private function checkIn(Book $book, Borrowing $loan): void
    {
        $this->ensure($loan->status === 'borrowed', 'Only an active loan can be returned.');
        $receivedAt = now();
        $loan->returned_date = $receivedAt->copy()->setTimezone(config('library.timezone'))->toDateString();
        $fine = $this->fines->chargedCents($loan, FineLedger::cents(LibrarySetting::values()['daily_fine_rate'])) / 100;
        $loan->update(['status' => 'returned', 'returned_at' => $receivedAt, 'fine_amount' => $fine]);
        $this->updateReadingStatus($loan, 'finished');
        $loan->copy()->update(['status' => BookCopy::AVAILABLE]);
        $this->holds->allocate($book);
        ActivityLog::create(['actor_id' => auth()->id(), 'description' => "Checked in {$book->title}"]);
        LibraryNotifications::staff("return:{$loan->id}", "{$book->title} was checked in.", '/admin/borrowing-history');
    }

    private function returnDestination(Book $book, ?BookCopy $copy): string
    {
        return match (true) {
            $copy === null || $copy->trashed() => 'Set aside for inventory review.',
            $copy->status === BookCopy::HELD => 'Set aside at the pickup desk for the waiting member.',
            $copy->condition !== 'Good' => 'Set aside for condition review.',
            $book->trashed() || $book->status !== 'active' => 'Set aside for catalog review.',
            filled($copy->shelf_location) => "Reshelve at {$copy->shelf_location}.",
            default => 'Assign a shelf location before reshelving.',
        };
    }

    private function updateReadingStatus(Borrowing $loan, string $status): void
    {
        ReadingEntry::upsert([[
            'user_id' => $loan->user_id,
            'book_id' => $loan->book_id,
            'status' => $status,
        ]], ['user_id', 'book_id'], ['status', 'updated_at']);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['action' => $message]);
        }
    }
}
