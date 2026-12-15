<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReadingEntry extends Model
{
    public const STATUSES = [
        'finished' => 'Finished',
        'reading' => 'Currently reading',
        'wishlist' => 'Wishlist',
    ];

    protected $fillable = ['user_id', 'book_id', 'status', 'rating', 'started_on', 'finished_on', 'review'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'started_on' => 'date:Y-m-d', 'finished_on' => 'date:Y-m-d'];
    }
}
