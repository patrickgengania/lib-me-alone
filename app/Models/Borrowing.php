<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
    ];

    protected function casts(): array
    {
        return array_fill_keys(['request_date', 'approved_date', 'borrowed_date', 'due_date', 'returned_date', 'lost_date'], 'date:Y-m-d') + [
            'requested_at' => 'datetime', 'fine_waived_at' => 'datetime', 'fine_amount' => 'decimal:2', 'renewals' => 'integer',
            'daily_fine_cents' => 'integer', 'fine_waived_cents' => 'integer',
        ];
    }

    public function finePayments(): HasMany
    {
        return $this->hasMany(FinePayment::class);
    }

    public function scopeWithPaidFines(Builder $query): void
    {
        $query->withSum('finePayments as paid_cents', 'amount_cents');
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
