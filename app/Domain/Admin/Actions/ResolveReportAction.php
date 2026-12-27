<?php

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Auth\Models\Admin;
use App\Domain\Engagement\Models\Report;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class ResolveReportAction
{
    public function __construct(
        private readonly ListingWorkflow $workflow,
        private readonly AuditLogger $audit,
        private readonly AnalyticsRecorder $analytics,
        private readonly NotificationService $notifications,
    ) {
    }

    public function dismiss(Report $report, Admin $admin, ?string $note = null): Report
    {
        return DB::transaction(function () use ($report, $admin, $note): Report {
            $locked = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'open') {
                throw new DomainException(ErrorCode::INVALID_STATUS_TRANSITION);
            }

            $before = ['status' => $locked->status];

            $locked->forceFill([
                'status' => 'dismissed',
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'resolution_note' => $note,
            ])->save();

            $this->audit->log('report.dismissed', $locked, $before, ['status' => 'dismissed'], array_filter(['note' => $note]), $admin);
            $this->recount($locked->listing_id);

            return $locked->fresh();
        });
    }

    public function action(Report $report, Admin $admin, ?string $note = null): Report
    {
        return DB::transaction(function () use ($report, $admin, $note): Report {
            $locked = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'open') {
                throw new DomainException(ErrorCode::INVALID_STATUS_TRANSITION);
            }

            $before = ['status' => $locked->status];

            $locked->forceFill([
                'status' => 'actioned',
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'resolution_note' => $note,
            ])->save();

            $this->audit->log('report.actioned', $locked, $before, ['status' => 'actioned'], array_filter(['note' => $note]), $admin);
            $this->recount($locked->listing_id);

            $listing = Listing::withTrashed()->whereKey($locked->listing_id)->lockForUpdate()->first();

            if ($listing !== null && $listing->status === ListingStatus::Published) {
                $this->workflow->transition(
                    $listing->id,
                    ListingStatus::Suspended,
                    ActorType::Admin,
                    (int) $admin->id,
                    'report_actioned',
                    $note ?? 'تم اتخاذ إجراء بناءً على البلاغات.',
                    ['report_id' => $locked->id],
                );

                $this->audit->log(
                    'listing.suspended',
                    $listing,
                    ['status' => ListingStatus::Published->value],
                    ['status' => ListingStatus::Suspended->value],
                    ['reason_code' => 'report_actioned', 'report_id' => $locked->id],
                    $admin,
                );

                $this->analytics->record('listing_suspended', null, $listing->id, [
                    'reason_code' => 'report_actioned',
                    'auto' => false,
                ]);

                $owner = $listing->user;

                if ($owner !== null) {
                    $this->notifications->listingStatusChanged(
                        $owner,
                        'تم تعليق إعلانك',
                        'تم تعليق إعلانك بعد مراجعة البلاغات المقدمة ضده.',
                        $listing->public_id,
                        ListingStatus::Suspended->value,
                        'report_actioned',
                    );
                }
            }

            return $locked->fresh();
        });
    }

    private function recount(int $listingId): void
    {
        $open = Report::query()->where('listing_id', $listingId)->where('status', 'open')->count();
        Listing::withTrashed()->whereKey($listingId)->update(['reports_count' => $open]);
    }
}
