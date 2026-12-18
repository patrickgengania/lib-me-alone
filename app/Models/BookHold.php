<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class BookHold extends Model
{
    protected $fillable = ['user_id', 'book_copy_id', 'pickup_deadline'];

    protected function casts(): array
    {
        return ['pickup_deadline' => 'datetime'];
    }

    public function pickupDetails(): array
    {
        return [
            'status' => $this->pickup_deadline?->lessThanOrEqualTo(now()) ? 'expired' : ($this->book_copy_id ? 'ready' : 'waiting'),
            'pickup_deadline' => $this->pickup_deadline?->toIso8601String(),
            'position' => $this->book_copy_id ? null : 1 + static::where('book_id', $this->book_id)
                ->whereNull('book_copy_id')->where('id', '<', $this->id)
                ->whereIn('user_id', DB::table('users')->where('is_active', true)->select('id'))->count(),
        ];
    }

    public function reservationDetails(): array
    {
        return ['id' => $this->id, 'book' => $this->book, ...$this->pickupDetails()];
    }

    public function scopeBlocksRenewal(Builder $query): void
    {
        $query->whereIn('user_id', User::where('is_active', true)->select('id'))
            ->where(fn (Builder $holds) => $holds->whereNull('book_copy_id')->orWhereNull('pickup_deadline')
                ->orWhere('pickup_deadline', '>', now()));
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }
}
