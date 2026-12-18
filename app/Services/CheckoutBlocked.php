<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class CheckoutBlocked extends ValidationException
{
    public const ACCOUNT = 'account';

    public const LOANS = 'loans';

    public const FINES = 'fines';

    public const TITLE = 'title';

    public const COPIES = 'copies';

    public const HOLDS = 'holds';

    public readonly string $reason;

    public static function because(string $reason, string $message): self
    {
        $exception = self::withMessages(['action' => $message]);
        $exception->reason = $reason;

        return $exception;
    }

    public static function unless(bool $condition, string $reason, string $message): void
    {
        if (! $condition) {
            throw self::because($reason, $message);
        }
    }
}
