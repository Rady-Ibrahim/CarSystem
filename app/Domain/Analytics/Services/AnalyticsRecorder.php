<?php

namespace App\Domain\Analytics\Services;

use App\Domain\Analytics\Models\AnalyticsEvent;
use Illuminate\Support\Facades\Log;

class AnalyticsRecorder
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(string $event, ?int $userId = null, ?int $listingId = null, array $properties = [], mixed $occurredAt = null, ?string $anonymousId = null): void
    {
        try {
            AnalyticsEvent::query()->create([
                'event_name' => $event,
                'user_id' => $userId,
                'anonymous_id' => $this->anonymousHash($anonymousId),
                'listing_id' => $listingId,
                'properties' => $this->sanitize($properties),
                'occurred_at' => $occurredAt ?? now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('analytics_record_failed', [
                'event' => $event,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function anonymousHash(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return hash_hmac('sha256', trim($value), (string) config('app.key'));
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    public function sanitize(array $properties): array
    {
        $blocked = ['phone', 'mobile', 'otp', 'code', 'vin', 'plate', 'plate_number', 'plateNumber', 'token', 'email', 'password', 'secret', 'authorization'];

        $clean = [];

        foreach ($properties as $key => $value) {
            $lower = strtolower((string) $key);

            foreach ($blocked as $needle) {
                if (str_contains($lower, $needle)) {
                    continue 2;
                }
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitize($value);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
