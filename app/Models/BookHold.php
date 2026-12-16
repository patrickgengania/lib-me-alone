<?php

namespace App\Models;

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
            'pickup_deadline' => $this->pickup_deadline?->toIso8601String(),
            'position' => $this->book_copy_id ? null : 1 + static::where('book_id', $this->book_id)
                ->whereNull('book_copy_id')->where('id', '<', $this->id)
                ->whereIn('user_id', DB::table('users')->where('is_active', true)->select('id'))->count(),
        ];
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
