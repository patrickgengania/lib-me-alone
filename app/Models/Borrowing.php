<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Borrowing extends Model
{
    use HasFactory;

    public const OPEN = ['pending', 'borrowed'];

    public const CLOSED = ['returned', 'lost', 'rejected', 'cancelled'];

    protected $fillable = [
        'book_id', 'user_id', 'request_date', 'approved_date', 'borrowed_date',
        'due_date', 'returned_date', 'status', 'rejection_reason', 'book_copy_id',
        'requested_at', 'renewals', 'fine_amount', 'fine_waived_at', 'fine_waived_cents', 'daily_fine_cents', 'lost_date',
        'original_due_date', 'return_requested_at', 'returned_at',
    ];

    protected function casts(): array
    {
        return array_fill_keys(['request_date', 'approved_date', 'borrowed_date', 'due_date', 'returned_date', 'lost_date', 'original_due_date'], 'date:Y-m-d') + [
            'requested_at' => 'datetime', 'fine_waived_at' => 'datetime', 'fine_amount' => 'decimal:2', 'renewals' => 'integer',
            'return_requested_at' => 'datetime', 'returned_at' => 'datetime',
            'daily_fine_cents' => 'integer', 'fine_waived_cents' => 'integer',
        ];
    }

    protected function returnStatus(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->status !== 'returned' || ! $this->returned_date || ! $this->due_date) {
                return null;
            }

            return match ($this->returned_date->toDateString() <=> $this->due_date->toDateString()) {
                -1 => 'returned_early',
                0 => 'returned_on_time',
                1 => 'returned_late',
            };
        });
    }

    public function finePayments(): HasMany
    {
        return $this->hasMany(FinePayment::class);
    }

    public function scopeWithPaidFines(Builder $query): void
    {
        $query->withSum('finePayments as paid_cents', 'amount_cents');
    }

    public function scopeAwaitingReturn(Builder $query): void
    {
        $query->where('status', 'borrowed')->whereNotNull('return_requested_at');
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class)->withTrashed();
    }
}
