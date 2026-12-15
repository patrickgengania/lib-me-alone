<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Borrowing extends Model
{
    use HasFactory;

    public const OPEN = ['pending', 'borrowed'];

    public const CLOSED = ['returned', 'rejected', 'cancelled'];

    protected $fillable = [
        'book_id', 'user_id', 'request_date', 'approved_date', 'borrowed_date',
        'due_date', 'returned_date', 'status', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return array_fill_keys(['request_date', 'approved_date', 'borrowed_date', 'due_date', 'returned_date'], 'date:Y-m-d');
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
