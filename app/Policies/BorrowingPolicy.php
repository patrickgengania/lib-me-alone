<?php

namespace App\Policies;

use App\Models\Borrowing;
use App\Models\User;

class BorrowingPolicy
{
    public function cancel(User $user, Borrowing $borrowing): bool
    {
        return $user->id === $borrowing->user_id;
    }

    public function requestReturn(User $user, Borrowing $borrowing): bool
    {
        return $user->id === $borrowing->user_id;
    }
}
