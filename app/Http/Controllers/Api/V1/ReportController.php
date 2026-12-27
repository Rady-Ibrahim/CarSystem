<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Admin\Services\SettingsService;
use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Engagement\Models\Report;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function store(
        ReportRequest $request,
        string $listing,
        SettingsService $settings,
        ListingWorkflow $workflow,
        AnalyticsRecorder $analytics,
        NotificationService $notifications,
    ): JsonResponse {
        $user = $request->user();

        $model = Listing::query()->published()->where('public_id', $listing)->first();

        if ($model === null) {
            throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
        }

        $data = $request->validated();
        $limit = max(1, $settings->int('report_daily_limit', (int) config('listings.limits.report_daily_limit', 10)));
        $threshold = max(1, $settings->int('report_auto_hide_threshold', (int) config('listings.limits.report_auto_hide_threshold', 3)));

        $autoSuspended = false;

        $report = DB::transaction(function () use ($model, $user, $data, $limit, $threshold, $workflow, &$autoSuspended): Report {
            $locked = Listing::query()->whereKey($model->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ListingStatus::Published) {
                throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
            }

            $duplicate = Report::query()
                ->where('listing_id', $locked->id)
                ->where('reporter_user_id', $user->id)
                ->exists();

            if ($duplicate) {
                throw new DomainException(ErrorCode::REPORT_DUPLICATE);
            }

            $windowStart = now()->copy()->subDay();
            $count = Report::query()
                ->where('reporter_user_id', $user->id)
                ->where('created_at', '>=', $windowStart)
                ->count();

            if ($count >= $limit) {
                $oldest = Report::query()
                    ->where('reporter_user_id', $user->id)
                    ->where('created_at', '>=', $windowStart)
                    ->min('created_at');

                $retryAfter = max(1, strtotime((string) $oldest) + 86400 - now()->getTimestamp());

                throw new DomainException(
                    ErrorCode::REPORT_RATE_LIMITED,
                    headers: ['Retry-After' => (string) $retryAfter],
                    retryAfter: $retryAfter,
                );
            }

            $report = Report::query()->create([
                'listing_id' => $locked->id,
                'reporter_user_id' => $user->id,
                'reason_code' => $data['reason_code'],
                'description' => $data['description'] ?? null,
                'status' => 'open',
            ]);

            $openCount = Report::query()
                ->where('listing_id', $locked->id)
                ->where('status', 'open')
                ->count();

            $locked->forceFill(['reports_count' => $openCount])->save();

            if ($openCount >= $threshold && $locked->status === ListingStatus::Published) {
                $workflow->transition(
                    $locked->id,
                    ListingStatus::Suspended,
                    ActorType::System,
                    null,
                    'auto_report_threshold',
                    note: "إخفاء تلقائي بعد {$threshold} بلاغات.",
                    metadata: ['reports_count' => $openCount],
                );
                $autoSuspended = true;
            }

            return $report;
        });

        $analytics->record('listing_report_submitted', $user->id, $model->id, [
            'reason_code' => $data['reason_code'],
        ]);

        if ($autoSuspended) {
            $owner = $model->user;

            if ($owner !== null) {
                $notifications->listingStatusChanged(
                    $owner,
                    'تم تعليق إعلانك مؤقتاً',
                    'تم إخفاء إعلانك تلقائياً بعد بلوغه حد البلاغات، وسيقوم فريق المراجعة بمراجعته.',
                    $model->public_id,
                    ListingStatus::Suspended->value,
                    'auto_report_threshold',
                );
            }
        }

        return ApiResponse::success([
            'id' => $report->id,
            'status' => $report->status,
            'reason_code' => $report->reason_code,
            'created_at' => ApiResponse::isoDate($report->created_at),
        ], 201);
    }
}
