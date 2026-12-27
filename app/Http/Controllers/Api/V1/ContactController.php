<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Admin\Services\SettingsService;
use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Auth\Models\User;
use App\Domain\Engagement\Models\ContactEvent;
use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
    public function store(Request $request, string $listing, SettingsService $settings, AnalyticsRecorder $analytics): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $model = Listing::query()->published()->with('user')->where('public_id', $listing)->first();

        if ($model === null) {
            throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
        }

        $owner = $model->user;

        if ($owner === null || ! is_string($owner->phone) || $owner->phone === '') {
            throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
        }

        $limit = max(1, $settings->int('contact_reveal_daily_limit', (int) config('listings.limits.contact_reveal_daily_limit', 30)));

        if ((int) $owner->id === (int) $user->id) {
            return ApiResponse::success([
                'phone' => $owner->phone,
                'whatsapp_url' => 'https://wa.me/'.ltrim($owner->phone, '+'),
                'remaining_today' => $limit,
            ]);
        }

        $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        $uaHash = $request->userAgent() ? hash_hmac('sha256', (string) $request->userAgent(), (string) config('app.key')) : null;

        $remaining = DB::transaction(function () use ($user, $model, $limit, $ipHash, $uaHash, $analytics): int {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $windowStart = now()->copy()->subDay();

            $count = ContactEvent::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', $windowStart)
                ->count();

            if ($count >= $limit) {
                $oldest = ContactEvent::query()
                    ->where('user_id', $user->id)
                    ->where('created_at', '>=', $windowStart)
                    ->min('created_at');

                $retryAfter = max(1, strtotime((string) $oldest) + 86400 - now()->getTimestamp());
                $analytics->record('listing_contact_reveal_limit_hit', $user->id, $model->id);

                throw new DomainException(
                    ErrorCode::CONTACT_RATE_LIMITED,
                    headers: ['Retry-After' => (string) $retryAfter],
                    retryAfter: $retryAfter,
                );
            }

            ContactEvent::query()->create([
                'listing_id' => $model->id,
                'user_id' => $user->id,
                'ip_hash' => $ipHash,
                'user_agent_hash' => $uaHash,
                'channel' => 'phone',
            ]);

            return $limit - ($count + 1);
        });

        $analytics->record('listing_contact_revealed', $user->id, $model->id, ['channel' => 'phone']);

        return ApiResponse::success([
            'phone' => $owner->phone,
            'whatsapp_url' => 'https://wa.me/'.ltrim($owner->phone, '+'),
            'remaining_today' => $remaining,
        ]);
    }
}
