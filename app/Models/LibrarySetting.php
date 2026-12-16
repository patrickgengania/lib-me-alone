<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LibrarySetting extends Model
{
    public const DEFAULTS = [
        'loan_days' => 14, 'max_renewals' => 2, 'hold_pickup_hours' => 48, 'daily_fine_rate' => 0.25,
        'max_active_loans' => 5, 'max_outstanding_fine' => 10,
    ];

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['name', 'value'];

    public static function values(): array
    {
        return array_replace(self::DEFAULTS, self::pluck('value', 'name')->all());
    }
}
