<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const ALLOWED = [
        'listing_viewed', 'listing_shared', 'listing_contact_clicked', 'contact_cta_clicked',
        'favourite_toggled', 'filter_applied', 'search_filter_used', 'search_performed',
        'app_open', 'notification_opened', 'screen_viewed',
    ];

    public function store(Request $request, AnalyticsRecorder $analytics): JsonResponse
    {
        $data = $request->validate([
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.name' => ['required', 'string', 'in:'.implode(',', self::ALLOWED)],
            'events.*.occurred_at' => ['required', 'date'],
            'events.*.properties' => ['sometimes', 'array'],
            'events.*.anonymous_id' => ['sometimes', 'nullable', 'string', 'max:128'],
        ]);

        $user = $request->user('sanctum');
        $events = $data['events'];
        $accepted = 0;

        foreach ($events as $event) {
            $occurredAt = CarbonImmutable::parse($event['occurred_at']);
            $listingId = null;

            if (isset($event['properties']['listing_id']) && is_string($event['properties']['listing_id'])) {
                $listingId = Listing::query()
                    ->where('public_id', $event['properties']['listing_id'])
                    ->value('id');
                unset($event['properties']['listing_id']);
            }

            $analytics->record(
                $event['name'],
                $user?->id,
                $listingId ? (int) $listingId : null,
                $event['properties'] ?? [],
                $occurredAt,
                $event['anonymous_id'] ?? null,
            );
            $accepted++;
        }

        return ApiResponse::success(['accepted' => $accepted], 202);
    }
}
