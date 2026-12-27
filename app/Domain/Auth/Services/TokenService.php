<?php

namespace App\Domain\Auth\Services;

use App\Domain\Auth\Models\User;
use Carbon\CarbonInterface;

class TokenService
{
    /**
     * @return array{token: string, token_expires_at: CarbonInterface}
     */
    public function issue(User $user): array
    {
        $days = max(1, (int) config('listings.limits.token_expiry_days', 30));
        $expiresAt = now()->addDays($days);

        $token = $user->createToken('mobile', ['mobile'], $expiresAt);

        return [
            'token' => $token->plainTextToken,
            'token_expires_at' => $token->accessToken->expires_at,
        ];
    }
}
