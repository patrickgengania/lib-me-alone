<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinePayment extends Model
{
    public const METHODS = ['cash', 'card', 'transfer', 'other'];

    protected $fillable = ['recorded_by', 'submission_key', 'amount_cents', 'balance_after_cents', 'method', 'reference'];

    protected $hidden = ['submission_key'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'balance_after_cents' => 'integer'];
    }

    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(Borrowing::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
