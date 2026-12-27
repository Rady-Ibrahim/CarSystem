<?php

namespace App\Domain\Auth\Services;

use Illuminate\Support\Facades\Log;

class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        $masked = substr($phone, 0, 5).'****'.substr($phone, -2);

        if (app()->isProduction()) {
            Log::warning('[SMS-LOG] Not configured in production', ['to' => $masked]);

            return;
        }

        Log::info('[SMS-DEV] '.$message, ['to' => $masked]);
    }
}
