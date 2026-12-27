<?php

namespace App\Domain\Auth\Events;

use Illuminate\Foundation\Events\Dispatchable;

class AccountAnonymized
{
    use Dispatchable;

    public function __construct(public readonly int $userId) {}
}
