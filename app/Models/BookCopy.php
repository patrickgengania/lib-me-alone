<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookCopy extends Model
{
    use SoftDeletes;

    public const CONDITIONS = ['Good', 'Damaged', 'Repair'];

    public const AVAILABLE = 'Available';

    public const LOANED = 'On Loan';

    public const HELD = 'On Hold';

    public const MISSING = 'Missing';

    public const LOST = 'Lost';

    public const RETIRED = 'Retired';

    public const DISPOSITIONS = [
        self::AVAILABLE => [self::MISSING, self::LOST, self::RETIRED],
        self::HELD => [self::MISSING, self::LOST, self::RETIRED],
        self::LOANED => [self::LOST],
        self::MISSING => [self::AVAILABLE, self::LOST, self::RETIRED],
        self::LOST => [self::AVAILABLE, self::RETIRED],
    ];

    protected $fillable = ['barcode', 'shelf_location', 'condition', 'status', 'status_reason'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function scopeLendable(Builder $query): void
    {
        $query->where('status', self::AVAILABLE)->where('condition', 'Good');
    }
}
