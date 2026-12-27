<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Actions\ResolveReportAction;
use App\Domain\Engagement\Models\Report;
use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['open', 'dismissed', 'actioned'])],
        ]);

        $status = $data['status'] ?? 'open';

        $listings = Listing::query()
            ->withTrashed()
            ->whereHas('reports', fn ($q) => $q->where('status', $status))
            ->with([
                'user' => fn ($q) => $q->withTrashed(),
                'primaryImage',
                'brand',
                'model',
            ])
            ->withCount(['reports as filtered_reports_count' => fn ($q) => $q->where('status', $status)])
            ->orderByDesc('reports_count')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.reports.index', [
            'listings' => $listings,
            'status' => $status,
        ]);
    }

    public function show(string $listing): View
    {
        $model = Listing::query()->withTrashed()->where('public_id', $listing)->firstOrFail();

        $model->load([
            'user' => fn ($q) => $q->withTrashed(),
            'brand',
            'model',
            'governorate',
            'images',
            'primaryImage',
        ]);

        $reports = $model->reports()
            ->with(['reporter' => fn ($q) => $q->withTrashed(), 'reviewer'])
            ->orderByDesc('id')
            ->get();

        return view('admin.reports.show', [
            'listing' => $model,
            'reports' => $reports,
        ]);
    }

    public function dismiss(Request $request, int $report, ResolveReportAction $action): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $model = Report::query()->findOrFail($report);

        try {
            $action->dismiss($model, $request->user('admin'), $data['note'] ?? null);
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تم تجاهل البلاغ.');
    }

    public function action(Request $request, int $report, ResolveReportAction $action): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $model = Report::query()->findOrFail($report);

        try {
            $action->action($model, $request->user('admin'), $data['note'] ?? null);
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تم اتخاذ إجراء تجاه البلاغ وتعليق الإعلان عند الحاجة.');
    }
}
