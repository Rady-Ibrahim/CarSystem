<?php

namespace App\Domain\Auth\Events;

use App\Domain\Auth\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class AccountAnonymized
{
    use Dispatchable;

    public function __construct(public readonly int $userId)
    {
    }
}
