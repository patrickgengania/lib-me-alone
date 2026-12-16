<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Borrowing;
use App\Models\FinePayment;
use App\Models\LibrarySetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FineLedger
{
    public static function cents(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public function chargedCents(Borrowing $loan, int $defaultRate): int
    {
        if ($loan->fine_amount !== null) {
            return self::cents($loan->fine_amount);
        }

        if (! $loan->due_date || ! in_array($loan->status, ['borrowed', 'returned', 'lost'], true)) {
            return 0;
        }

        $end = ($loan->lost_date ?? $loan->returned_date ?? Circulation::date())->toDateString();
        $days = max(0, (int) $loan->due_date->diffInDays(Carbon::parse($end), false));

        return ($loan->daily_fine_cents ?? $defaultRate) * $days;
    }

    /**
     * @return array{charged_cents: int, paid_cents: int, waived_cents: int, balance_cents: int}
     */
    public function amounts(Borrowing $loan, int $defaultRate): array
    {
        $charged = $this->chargedCents($loan, $defaultRate);
        $paid = (int) (array_key_exists('paid_cents', $loan->getAttributes()) ? $loan->paid_cents : $loan->finePayments()->sum('amount_cents'));
        $waived = $loan->fine_waived_at
            ? min(max(0, $charged - $paid), $loan->fine_waived_cents ?? $charged)
            : 0;

        return [
            'charged_cents' => $charged,
            'paid_cents' => $paid,
            'waived_cents' => $waived,
            'balance_cents' => max(0, $charged - $paid - $waived),
        ];
    }

    public function chargeableLoans(User $user): Builder
    {
        return Borrowing::query()->whereBelongsTo($user)->where(fn (Builder $query) => $query
            ->where('fine_amount', '>', 0)
            ->orWhere(fn (Builder $active) => $active->where('status', 'borrowed')->where('due_date', '<', Circulation::date()->toDateString()))
            ->orWhere(fn (Builder $returned) => $returned->where('status', 'returned')->whereColumn('returned_date', '>', 'due_date')));
    }

    public function balance(User $user, int $defaultRate): int
    {
        return $this->chargeableLoans($user)->withPaidFines()->lazyById(200)
            ->sum(fn (Borrowing $loan) => $this->amounts($loan, $defaultRate)['balance_cents']);
    }

    public function recordPayment(Borrowing $borrowing, User $operator, array $data): FinePayment
    {
        return DB::transaction(function () use ($borrowing, $operator, $data) {
            User::lockForUpdate()->findOrFail($borrowing->user_id);
            $loan = Borrowing::withPaidFines()->lockForUpdate()->findOrFail($borrowing->id);
            $paid = self::cents($data['amount']);
            $existing = FinePayment::where('submission_key', $data['submission_key'])->first();
            if ($existing) {
                if ($existing->borrowing_id !== $loan->id || $existing->recorded_by !== $operator->id
                    || $existing->amount_cents !== $paid || $existing->method !== $data['method']
                    || $existing->reference !== ($data['reference'] ?? null)) {
                    throw ValidationException::withMessages(['amount' => 'This payment was already submitted. Open the member record to start a new payment.']);
                }

                return $existing;
            }

            $balance = $this->amounts($loan, self::cents(LibrarySetting::values()['daily_fine_rate']))['balance_cents'];
            if ($paid < 1 || $paid > $balance) {
                throw ValidationException::withMessages(['amount' => 'Enter a payment up to the outstanding fine balance.']);
            }

            $payment = $loan->finePayments()->create([
                'recorded_by' => $operator->id,
                'submission_key' => $data['submission_key'],
                'amount_cents' => $paid,
                'balance_after_cents' => $balance - $paid,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
            ]);
            ActivityLog::create(['actor_id' => $operator->id, 'description' => "Recorded fine payment #{$payment->id} for {$loan->book->title}"]);

            return $payment;
        }, 3);
    }

    public function waive(Borrowing $borrowing, User $operator): void
    {
        DB::transaction(function () use ($borrowing, $operator) {
            User::lockForUpdate()->findOrFail($borrowing->user_id);
            $loan = Borrowing::withPaidFines()->lockForUpdate()->findOrFail($borrowing->id);
            $amounts = $this->amounts($loan, self::cents(LibrarySetting::values()['daily_fine_rate']));
            if ($amounts['balance_cents'] === 0) {
                throw ValidationException::withMessages(['action' => 'There is no outstanding fine on this loan.']);
            }

            $loan->update([
                'fine_waived_at' => now(),
                'fine_waived_cents' => $amounts['waived_cents'] + $amounts['balance_cents'],
            ]);
            ActivityLog::create(['actor_id' => $operator->id, 'description' => "Waived fine for {$loan->book->title}"]);
        }, 3);
    }
}
