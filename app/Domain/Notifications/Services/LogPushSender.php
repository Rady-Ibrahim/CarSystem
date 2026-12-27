<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Auth\Models\DeviceToken;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LogPushSender implements PushSender
{
    public function send(DeviceToken $device, string $title, string $body, array $data = []): ?string
    {
        if (app()->isProduction()) {
            Log::warning('[PUSH-LOG] Not configured in production', [
                'device_id' => $device->public_id,
                'platform' => $device->platform,
            ]);

            return null;
        }

        Log::info('[PUSH-DEV] '.$title, [
            'device_id' => $device->public_id,
            'platform' => $device->platform,
            'body' => $body,
            'data' => $data,
        ]);

        return 'log-'.Str::ulid();
    }
}
