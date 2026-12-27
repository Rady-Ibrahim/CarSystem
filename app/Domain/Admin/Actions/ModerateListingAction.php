<?php

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Admin\Services\SettingsService;
use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Auth\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Exceptions\VersionConflictException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Notifications\Services\NotificationService;
use Illuminate\Support\Facades\DB;

class ModerateListingAction
{
    public function __construct(
        private readonly ListingWorkflow $workflow,
        private readonly AuditLogger $audit,
        private readonly AnalyticsRecorder $analytics,
        private readonly SettingsService $settings,
        private readonly NotificationService $notifications,
    ) {
    }

    public function approve(Listing $listing, Admin $admin, ?int $expectedVersion = null): Listing
    {
        return $this->decide($listing, $admin, $expectedVersion, ListingStatus::Published, 'approved');
    }

    public function reject(Listing $listing, Admin $admin, string $reasonCode, ?string $note = null, ?int $expectedVersion = null): Listing
    {
        return $this->decide($listing, $admin, $expectedVersion, ListingStatus::Rejected, $reasonCode, $note);
    }

    public function suspend(Listing $listing, Admin $admin, string $note): Listing
    {
        return $this->decide($listing, $admin, null, ListingStatus::Suspended, 'admin_suspended', $note);
    }

    public function restore(Listing $listing, Admin $admin, ?string $note = null): Listing
    {
        return $this->decide($listing, $admin, null, ListingStatus::Published, 'restored', $note);
    }

    public function delete(Listing $listing, Admin $admin, ?string $note = null): Listing
    {
        return $this->decide($listing, $admin, null, ListingStatus::Deleted, 'admin_deleted', $note);
    }

    private function decide(
        Listing $listing,
        Admin $admin,
        ?int $expectedVersion,
        ListingStatus $to,
        ?string $reasonCode,
        ?string $note = null,
    ): Listing {
        return DB::transaction(function () use ($listing, $admin, $expectedVersion, $to, $reasonCode, $note): Listing {
            $locked = Listing::withTrashed()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && (int) $locked->content_version !== $expectedVersion) {
                throw new VersionConflictException('تم تعديل الإعلان من المالك؛ يرجى إعادة تحميل الصفحة.');
            }

            if (! $locked->status->canTransitionTo($to)) {
                throw new InvalidStatusTransitionException();
            }

            $before = [
                'status' => $locked->status->value,
                'content_version' => (int) $locked->content_version,
                'reports_count' => (int) $locked->reports_count,
            ];

            $updated = $this->workflow->transition(
                $locked->id,
                $to,
                ActorType::Admin,
                (int) $admin->id,
                $reasonCode,
                $note,
            );

            $this->audit->log(
                'listing.'.match ($to) {
                    ListingStatus::Published => $locked->status === ListingStatus::Suspended ? 'restored' : 'approved',
                    ListingStatus::Rejected => 'rejected',
                    ListingStatus::Suspended => 'suspended',
                    ListingStatus::Deleted => 'deleted',
                    default => 'updated',
                },
                $updated,
                $before,
                [
                    'status' => $to->value,
                    'content_version' => (int) $updated->content_version,
                ],
                array_filter(['reason_code' => $reasonCode, 'note' => $note]),
                $admin,
            );

            $this->sideEffects($updated, $to, $reasonCode, $note);

            return $updated;
        });
    }

    private function sideEffects(Listing $listing, ListingStatus $to, ?string $reasonCode, ?string $note): void
    {
        $owner = User::query()->withTrashed()->find($listing->user_id);

        $reviewDuration = $listing->submitted_at !== null
            ? max(0, (int) $listing->submitted_at->diffInSeconds(now(), true))
            : null;

        $analyticsEvent = match (true) {
            $to === ListingStatus::Published && $reasonCode === 'restored' => 'listing_restored',
            $to === ListingStatus::Published => 'listing_approved',
            $to === ListingStatus::Rejected => 'listing_rejected',
            $to === ListingStatus::Suspended => 'listing_suspended',
            $to === ListingStatus::Deleted => 'listing_deleted',
            default => null,
        };

        if ($analyticsEvent !== null) {
            $props = ['review_duration_seconds' => $reviewDuration];

            if ($to === ListingStatus::Rejected) {
                $props['reason_code'] = $reasonCode;
            }

            if ($to === ListingStatus::Suspended) {
                $props['reason_code'] = $reasonCode;
                $props['auto'] = false;
            }

            $this->analytics->record($analyticsEvent, null, $listing->id, $props);
        }

        if ($owner === null || $owner->status->value !== 'active') {
            return;
        }

        $reasonLabel = $reasonCode !== null
            ? (config('listings.rejection_reasons.'.$reasonCode) ?? $reasonCode)
            : null;

        [$title, $body] = match ($to) {
            ListingStatus::Published => [
                'تمت الموافقة على إعلانك',
                'إعلانك "'.($listing->title ?? '').'" أصبح منشوراً الآن.',
            ],
            ListingStatus::Rejected => [
                'تم رفض إعلانك',
                'تم رفض إعلانك "'.($listing->title ?? '').'". السبب: '.($reasonLabel ?? '').($note ? ' — '.$note : ''),
            ],
            ListingStatus::Suspended => [
                'تم تعليق إعلانك',
                'تم تعليق إعلانك "'.($listing->title ?? '').'".'.($note ? ' السبب: '.$note : ''),
            ],
            ListingStatus::Deleted => [
                'تم حذف إعلانك',
                'تم حذف إعلانك "'.($listing->title ?? '').'" من قبل الإدارة.',
            ],
            default => ['تحديث حالة الإعلان', 'تم تحديث حالة إعلانك.'],
        };

        $sendSms = $to === ListingStatus::Rejected && $this->settings->bool('sms_rejection_enabled', true);

        $this->notifications->listingStatusChanged(
            $owner,
            $title,
            $body,
            $listing->public_id,
            $to->value,
            $reasonCode,
            $sendSms,
            $sendSms ? $title.': '.$body : null,
        );
    }
}
