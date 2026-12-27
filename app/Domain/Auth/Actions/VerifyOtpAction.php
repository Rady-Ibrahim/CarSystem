<?php

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Services\TokenService;
use App\Domain\Auth\Models\DeviceToken;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\OtpService;
use App\Domain\Analytics\Services\AnalyticsRecorder;

class VerifyOtpAction
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly TokenService $tokens,
        private readonly AnalyticsRecorder $analytics,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function execute(array $data, ?string $ip = null, ?string $userAgent = null): array
    {
        $result = $this->otp->verify(
            (string) $data['phone'],
            (string) $data['code'],
            OtpPurpose::Login,
            isset($data['name']) ? (string) $data['name'] : null,
            $ip,
        );

        $user = $result['user'];
        $issued = $this->tokens->issue($user);

        $device = $data['device'] ?? null;

        if (is_array($device) && ! empty($device['token'])) {
            DeviceToken::query()->updateOrCreate(
                ['token' => (string) $device['token']],
                [
                    'user_id' => $user->id,
                    'platform' => (string) ($device['platform'] ?? 'android'),
                    'app_version' => isset($device['app_version']) ? (string) $device['app_version'] : null,
                    'is_active' => true,
                    'last_used_at' => now(),
                ],
            );
        }

        $this->analytics->record($result['created'] ? 'user_registered' : 'user_logged_in', $user->id);

        return [
            'token' => $issued['token'],
            'token_expires_at' => $issued['token_expires_at'],
            'user' => $user,
            'created' => $result['created'],
        ];
    }
}
