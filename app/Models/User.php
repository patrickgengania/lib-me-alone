<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    private const LIBRARY_CARD_PREFIX = 'LBMA';

    protected $attributes = ['role' => 'user', 'is_active' => true];

    protected $fillable = ['name', 'email', 'password', 'display_name', 'phone', 'bio', 'favorite_genre'];

    protected $hidden = ['password', 'remember_token', 'google_subject'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'profile_setup_deferred_at' => 'datetime',
        ];
    }

    public function needsProfileSetup(): bool
    {
        return $this->role === 'user' && $this->profile_setup_deferred_at === null
            && (blank($this->display_name) || (blank($this->phone) && blank($this->student_id)));
    }

    public function libraryCardNumber(): string
    {
        return self::LIBRARY_CARD_PREFIX.str_pad((string) $this->getKey(), 4, '0', STR_PAD_LEFT);
    }

    public static function idFromLibraryLookup(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $number = strtoupper(trim((string) $value));
        if (str_starts_with($number, self::LIBRARY_CARD_PREFIX)) {
            $number = substr($number, strlen(self::LIBRARY_CARD_PREFIX));
        }

        return ctype_digit($number) ? (filter_var(ltrim($number, '0'), FILTER_VALIDATE_INT) ?: null) : null;
    }

    public function clearDatabaseSessions(?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $this->id)
                ->when($except, fn ($query) => $query->where('id', '<>', $except))
                ->delete();
        }
    }

    public function borrowings(): HasMany
    {
        return $this->hasMany(Borrowing::class);
    }
}
