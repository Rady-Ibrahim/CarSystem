<?php

namespace App\Domain\Auth\Services;

use Illuminate\Support\Facades\Log;
use RuntimeException;

class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        $masked = substr($phone, 0, 5).'****'.substr($phone, -2);

        if (app()->isProduction()) {
            throw new RuntimeException('The log SMS driver cannot deliver messages in production.');
        }

        Log::info('[SMS-DEV] SMS queued', ['to' => $masked]);
    }
}
