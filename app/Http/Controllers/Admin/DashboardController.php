<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Analytics\Models\AnalyticsEvent;
use App\Domain\Auth\Models\User;
use App\Domain\Engagement\Models\Report;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Models\ListingStatusHistory;
use App\Domain\Media\Enums\ImageProcessingStatus;
use App\Domain\Media\Models\ListingImage;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'pending' => Listing::query()->where('status', ListingStatus::Pending->value)->count(),
            'published' => Listing::query()->where('status', ListingStatus::Published->value)->count(),
            'sold' => Listing::query()->where('status', ListingStatus::Sold->value)->count(),
            'expired' => Listing::query()->where('status', ListingStatus::Expired->value)->count(),
            'suspended' => Listing::query()->where('status', ListingStatus::Suspended->value)->count(),
            'open_reports' => Report::query()->where('status', 'open')->count(),
            'users_new_7' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'users_new_30' => User::query()->where('created_at', '>=', now()->subDays(30))->count(),
            'images_processing' => ListingImage::query()->whereIn('processing_status', [ImageProcessingStatus::Pending->value, ImageProcessingStatus::Processing->value])->count(),
            'images_failed' => ListingImage::query()->where('processing_status', ImageProcessingStatus::Failed->value)->count(),
            'imports_running' => DB::table('catalog_imports')->whereIn('status', ['pending', 'processing'])->count(),
        ];

        $activities = ListingStatusHistory::query()
            ->with(['listing' => fn ($q) => $q->withTrashed()])
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $recentEvents = AnalyticsEvent::query()
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $activityRows = DB::table('listing_status_history')
            ->selectRaw('DATE(created_at) as activity_date, COUNT(*) as activity_count')
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->groupBy('activity_date')
            ->pluck('activity_count', 'activity_date');

        $activityChart = collect(range(6, 0))->map(function (int $daysAgo) use ($activityRows): array {
            $day = now()->subDays($daysAgo);
            $date = $day->toDateString();

            return [
                'date' => $date,
                'label' => $day->translatedFormat('D'),
                'count' => (int) ($activityRows[$date] ?? 0),
            ];
        })->all();

        $statusDistribution = [
            ['label' => 'بانتظار المراجعة', 'value' => $stats['pending'], 'color' => '#f59e0b'],
            ['label' => 'منشور', 'value' => $stats['published'], 'color' => '#22c55e'],
            ['label' => 'مباع', 'value' => $stats['sold'], 'color' => '#3b82f6'],
            ['label' => 'معلق', 'value' => $stats['suspended'], 'color' => '#8b5cf6'],
            ['label' => 'منتهي', 'value' => $stats['expired'], 'color' => '#64748b'],
        ];

        return view('admin.dashboard', [
            'stats' => $stats,
            'activities' => $activities,
            'recentEvents' => $recentEvents,
            'activityChart' => $activityChart,
            'statusDistribution' => $statusDistribution,
        ]);
    }
}
