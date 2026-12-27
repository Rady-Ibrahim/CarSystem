<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Actions\ModerateListingAction;
use App\Domain\Admin\Actions\RevealSensitiveAction;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ListingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', Rule::in(ListingStatus::values())],
            'governorate_id' => ['sometimes', 'nullable', 'integer'],
            'brand_id' => ['sometimes', 'nullable', 'integer'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'has_reports' => ['sometimes', 'nullable', 'string', 'in:0,1'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Listing::query()->withTrashed()->with([
            'user' => fn ($q) => $q->withTrashed(),
            'brand',
            'model',
            'governorate',
            'primaryImage',
        ])->withCount(['images', 'reports']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['governorate_id'])) {
            $query->where('governorate_id', (int) $filters['governorate_id']);
        }

        if (! empty($filters['brand_id'])) {
            $query->where('brand_id', (int) $filters['brand_id']);
        }

        if (! empty($filters['from'])) {
            $query->where('submitted_at', '>=', $filters['from'].' 00:00:00');
        }

        if (! empty($filters['to'])) {
            $query->where('submitted_at', '<=', $filters['to'].' 23:59:59');
        }

        if (($filters['has_reports'] ?? '0') === '1') {
            $query->where('reports_count', '>', 0);
        }

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('title', 'like', '%'.$term.'%')
                    ->orWhere('public_id', 'like', '%'.$term.'%');
            });
        }

        if (($filters['status'] ?? null) === ListingStatus::Pending->value) {
            $query->orderBy('submitted_at')->orderBy('id');
        } else {
            $query->orderByDesc('updated_at')->orderByDesc('id');
        }

        $listings = $query->paginate(20)->withQueryString();

        return view('admin.listings.index', [
            'listings' => $listings,
            'filters' => $filters,
            'statuses' => ListingStatus::cases(),
            'governorates' => Governorate::query()->orderBy('sort_order')->get(),
            'brands' => Brand::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function show(Request $request, string $listing): View
    {
        $model = Listing::query()->withTrashed()->where('public_id', $listing)->firstOrFail();

        $model->load([
            'user' => fn ($q) => $q->withTrashed(),
            'brand',
            'model',
            'governorate',
            'area',
            'color',
            'bodyType',
            'fuelType',
            'transmission',
            'condition',
            'primaryImage',
            'images',
            'statusHistory',
        ]);

        $reports = $model->reports()->with(['reporter' => fn ($q) => $q->withTrashed()])->orderByDesc('id')->get();

        $revealed = session('revealed');
        $isRevealed = is_array($revealed) && ($revealed['id'] ?? null) === $model->public_id;

        return view('admin.listings.show', [
            'listing' => $model,
            'reports' => $reports,
            'revealed' => $isRevealed ? $revealed : null,
            'rejectionReasons' => (array) config('listings.rejection_reasons', []),
        ]);
    }

    public function approve(Request $request, string $listing, ModerateListingAction $action): RedirectResponse
    {
        $data = $request->validate([
            'content_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $model = $this->find($listing);

        try {
            $action->approve($model, $request->user('admin'), isset($data['content_version']) ? (int) $data['content_version'] : null);
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تمت الموافقة على الإعلان ونشره.');
    }

    public function reject(Request $request, string $listing, ModerateListingAction $action): RedirectResponse
    {
        $data = $request->validate([
            'rejection_reason_code' => ['required', 'string', Rule::in(array_keys((array) config('listings.rejection_reasons', [])))],
            'moderation_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'content_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $model = $this->find($listing);

        try {
            $action->reject(
                $model,
                $request->user('admin'),
                $data['rejection_reason_code'],
                $data['moderation_note'] ?? null,
                isset($data['content_version']) ? (int) $data['content_version'] : null,
            );
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تم رفض الإعلان وإشعار المالك.');
    }

    public function suspend(Request $request, string $listing, ModerateListingAction $action): RedirectResponse
    {
        $data = $request->validate([
            'moderation_note' => ['required', 'string', 'max:500'],
        ]);

        $model = $this->find($listing);

        try {
            $action->suspend($model, $request->user('admin'), $data['moderation_note']);
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تم تعليق الإعلان.');
    }

    public function restore(Request $request, string $listing, ModerateListingAction $action): RedirectResponse
    {
        $data = $request->validate([
            'moderation_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $model = $this->find($listing);

        try {
            $action->restore($model, $request->user('admin'), $data['moderation_note'] ?? null);
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تمت استعادة الإعلان ونشره.');
    }

    public function destroy(Request $request, string $listing, ModerateListingAction $action): RedirectResponse
    {
        $model = $this->find($listing);

        try {
            $action->delete($model, $request->user('admin'));
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('status', 'تم حذف الإعلان.');
    }

    public function reveal(Request $request, string $listing, RevealSensitiveAction $action): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $model = $this->find($listing);

        try {
            $values = $action->execute($model, $request->user('admin'), $data['reason'] ?? null);
        } catch (DomainException $e) {
            abort($e->status(), $e->getMessage());
        }

        return back()->with('revealed', array_merge($values, ['id' => $model->public_id]));
    }

    private function find(string $listing): Listing
    {
        return Listing::query()->withTrashed()->where('public_id', $listing)->firstOrFail();
    }
}
