<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Auth\Models\DeviceToken;

interface PushSender
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function send(DeviceToken $device, string $title, string $body, array $data = []): ?string;
}
