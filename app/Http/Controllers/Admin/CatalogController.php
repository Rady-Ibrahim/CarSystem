<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Catalog\Models\Color;
use App\Domain\Catalog\Models\FuelType;
use App\Domain\Catalog\Models\ListingCondition;
use App\Domain\Catalog\Models\Transmission;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Search\SearchTextNormalizer;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public const TYPES = ['governorates', 'areas', 'brands', 'models'];

    public const OPTION_KINDS = ['colors', 'body_types', 'fuel_types', 'transmissions', 'listing_conditions'];

    private const TABLES = [
        'governorates' => 'governorates',
        'areas' => 'areas',
        'brands' => 'brands',
        'models' => 'car_models',
        'colors' => 'colors',
        'body_types' => 'body_types',
        'fuel_types' => 'fuel_types',
        'transmissions' => 'transmissions',
        'listing_conditions' => 'listing_conditions',
    ];

    public function index(Request $request, string $type): View
    {
        $modelClass = $this->modelClass($type);

        $query = $modelClass::query()->orderBy('sort_order')->orderBy('id');

        if ($type === 'areas') {
            $query->with('governorate');
        } elseif ($type === 'models') {
            $query->with('brand');
        } elseif ($type === 'governorates') {
            $query->withCount('areas');
        } elseif ($type === 'brands') {
            $query->withCount('models');
        }

        return view('admin.catalog.index', [
            'type' => $type,
            'items' => $query->paginate(50)->withQueryString(),
            'governorates' => $type === 'areas' ? Governorate::query()->orderBy('sort_order')->orderBy('name_ar')->get() : collect(),
            'brands' => $type === 'models' ? Brand::query()->orderBy('sort_order')->orderBy('name_ar')->get() : collect(),
            'catalogTypes' => self::TYPES,
            'optionKinds' => self::OPTION_KINDS,
        ]);
    }

    public function options(Request $request, string $kind): View
    {
        $modelClass = $this->modelClass($kind);

        return view('admin.catalog.options', [
            'kind' => $kind,
            'items' => $modelClass::query()->orderBy('sort_order')->orderBy('id')->paginate(50)->withQueryString(),
            'catalogTypes' => self::TYPES,
            'optionKinds' => self::OPTION_KINDS,
        ]);
    }

    public function store(Request $request, string $type, AuditLogger $audit): RedirectResponse
    {
        $modelClass = $this->modelClass($type);
        $attributes = $this->validated($request, $type, null);

        /** @var Model $model */
        $model = $modelClass::query()->create($attributes);

        $audit->log('catalog.created', $model, [], $this->snapshot($model), ['type' => $type], $request->user('admin'));

        return back()->with('status', 'تمت إضافة العنصر.');
    }

    public function update(Request $request, string $type, int $id, AuditLogger $audit): RedirectResponse
    {
        $modelClass = $this->modelClass($type);
        /** @var Model $model */
        $model = $modelClass::query()->findOrFail($id);
        $before = $this->snapshot($model);
        $oldLogo = $type === 'brands' ? $model->getAttribute('logo_path') : null;

        $attributes = $this->validated($request, $type, $model);
        $model->fill($attributes)->save();

        if ($type === 'brands' && is_string($oldLogo) && $oldLogo !== '' && $oldLogo !== $model->getAttribute('logo_path')) {
            Storage::disk('public')->delete(ltrim($oldLogo, '/'));
        }

        $audit->log('catalog.updated', $model, $before, $this->snapshot($model), ['type' => $type], $request->user('admin'));

        return back()->with('status', 'تم حفظ التعديلات.');
    }

    public function toggle(Request $request, string $type, int $id, AuditLogger $audit): RedirectResponse
    {
        $modelClass = $this->modelClass($type);
        /** @var Model $model */
        $model = $modelClass::query()->findOrFail($id);
        $before = ['is_active' => (bool) $model->getAttribute('is_active')];

        $model->setAttribute('is_active', ! $before['is_active']);
        $model->save();

        $audit->log('catalog.toggled', $model, $before, ['is_active' => ! $before['is_active']], ['type' => $type], $request->user('admin'));

        return back()->with('status', ! $before['is_active'] ? 'تم تنشيط العنصر.' : 'تم تعطيل العنصر.');
    }

    public function destroy(Request $request, string $type, int $id, AuditLogger $audit): RedirectResponse
    {
        $modelClass = $this->modelClass($type);
        /** @var Model $model */
        $model = $modelClass::query()->findOrFail($id);
        $before = $this->snapshot($model);
        $logo = $type === 'brands' ? $model->getAttribute('logo_path') : null;

        try {
            $model->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1451 || str_contains($e->getMessage(), 'Cannot delete or update a parent row')) {
                return back()->withErrors(['delete' => 'لا يمكن حذف هذا العنصر لارتباطه بإعلانات أو عناصر أخرى. يمكنك تعطيله بدلاً من ذلك.']);
            }

            throw $e;
        }

        if (is_string($logo) && $logo !== '') {
            Storage::disk('public')->delete(ltrim($logo, '/'));
        }

        $audit->log('catalog.deleted', $model, $before, [], ['type' => $type], $request->user('admin'));

        return back()->with('status', 'تم حذف العنصر.');
    }

    private function modelClass(string $type): string
    {
        return match ($type) {
            'governorates' => Governorate::class,
            'areas' => Area::class,
            'brands' => Brand::class,
            'models' => CarModel::class,
            'colors' => Color::class,
            'body_types' => BodyType::class,
            'fuel_types' => FuelType::class,
            'transmissions' => Transmission::class,
            'listing_conditions' => ListingCondition::class,
            default => throw ValidationException::withMessages(['type' => 'نوع كتالوج غير معروف.']),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, string $type, ?Model $existing): array
    {
        $base = [
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ];

        $isActive = $request->has('is_active')
            ? $request->boolean('is_active')
            : (bool) ($existing?->getAttribute('is_active') ?? true);

        if (in_array($type, self::OPTION_KINDS, true)) {
            $data = $request->validate(array_merge($base, [
                'name_ar' => ['required', 'string', 'max:100'],
                'name_en' => ['nullable', 'string', 'max:100'],
                'slug' => ['nullable', 'string', 'max:100', 'alpha_dash', $this->unique('slug', self::TABLES[$type], $existing?->getKey())],
                'hex_code' => [$type === 'colors' ? 'nullable' : 'exclude', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            ]));

            $attributes = [
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'] ?? null,
                'slug' => $this->resolveSlug($data['slug'] ?? null, $data['name_en'] ?? null, $data['name_ar'], self::TABLES[$type], $existing, $type),
                'is_active' => $isActive,
                'sort_order' => (int) ($data['sort_order'] ?? $existing?->getAttribute('sort_order') ?? 0),
            ];

            if ($type === 'colors') {
                $attributes['hex_code'] = $data['hex_code'] ?? null;
            }

            return $attributes;
        }

        if ($type === 'governorates') {
            $data = $request->validate(array_merge($base, [
                'name_ar' => ['required', 'string', 'max:100'],
                'name_en' => ['nullable', 'string', 'max:100'],
                'slug' => ['nullable', 'string', 'max:100', 'alpha_dash', $this->unique('slug', 'governorates', $existing?->getKey())],
            ]));

            return [
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'] ?? null,
                'slug' => $this->resolveSlug($data['slug'] ?? null, $data['name_en'] ?? null, $data['name_ar'], 'governorates', $existing, $type),
                'is_active' => $isActive,
                'sort_order' => (int) ($data['sort_order'] ?? $existing?->getAttribute('sort_order') ?? 0),
            ];
        }

        if ($type === 'areas') {
            $data = $request->validate(array_merge($base, [
                'governorate_id' => ['required', 'integer', 'exists:governorates,id'],
                'name_ar' => ['required', 'string', 'max:120'],
                'name_en' => ['nullable', 'string', 'max:120'],
            ]));

            $nameKey = SearchTextNormalizer::normalize($data['name_ar']);

            if ($nameKey === '') {
                throw ValidationException::withMessages(['name_ar' => 'اسم المنطقة غير صالح.']);
            }

            $duplicate = Area::query()
                ->where('governorate_id', (int) $data['governorate_id'])
                ->where('name_key', $nameKey)
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['name_ar' => 'هذه المنطقة موجودة بالفعل داخل المحافظة المختارة.']);
            }

            return [
                'governorate_id' => (int) $data['governorate_id'],
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'] ?? null,
                'name_key' => $nameKey,
                'is_active' => $isActive,
                'sort_order' => (int) ($data['sort_order'] ?? $existing?->getAttribute('sort_order') ?? 0),
            ];
        }

        if ($type === 'brands') {
            $data = $request->validate(array_merge($base, [
                'name_ar' => ['required', 'string', 'max:100'],
                'name_en' => ['nullable', 'string', 'max:100'],
                'slug' => ['nullable', 'string', 'max:120', 'alpha_dash', $this->unique('slug', 'brands', $existing?->getKey())],
                'aliases' => ['nullable', 'string', 'max:2000'],
                'is_popular' => ['sometimes', 'boolean'],
                'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
                'remove_logo' => ['sometimes', 'boolean'],
            ]));

            $nameKey = SearchTextNormalizer::normalize($data['name_ar']);

            if ($nameKey === '') {
                throw ValidationException::withMessages(['name_ar' => 'اسم الماركة غير صالح.']);
            }

            $duplicate = Brand::query()
                ->where('name_key', $nameKey)
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['name_ar' => 'هذه الماركة موجودة بالفعل.']);
            }

            $logoPath = $existing?->getAttribute('logo_path');

            if ($request->boolean('remove_logo')) {
                $logoPath = null;
            }

            if ($request->hasFile('logo')) {
                /** @var UploadedFile $file */
                $file = $request->file('logo');
                $logoPath = $file->store('brands', 'public');
            }

            return [
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'] ?? null,
                'name_key' => $nameKey,
                'slug' => $this->resolveSlug($data['slug'] ?? null, $data['name_en'] ?? null, $data['name_ar'], 'brands', $existing, $type),
                'aliases' => $this->parseAliases($data['aliases'] ?? $request->input('aliases')),
                'logo_path' => $logoPath,
                'is_popular' => $request->has('is_popular')
                    ? $request->boolean('is_popular')
                    : (bool) ($existing?->getAttribute('is_popular') ?? false),
                'is_active' => $isActive,
                'sort_order' => (int) ($data['sort_order'] ?? $existing?->getAttribute('sort_order') ?? 0),
            ];
        }

        $data = $request->validate(array_merge($base, [
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:160', 'alpha_dash', $this->unique('slug', 'car_models', $existing?->getKey())],
            'aliases' => ['nullable', 'string', 'max:2000'],
            'year_start' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'year_end' => ['nullable', 'integer', 'min:1900', 'max:2100', 'gte:year_start'],
        ]));

        $nameKey = SearchTextNormalizer::normalize($data['name_ar']);

        if ($nameKey === '') {
            throw ValidationException::withMessages(['name_ar' => 'اسم الموديل غير صالح.']);
        }

        $duplicate = CarModel::query()
            ->where('brand_id', (int) $data['brand_id'])
            ->where('name_key', $nameKey)
            ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['name_ar' => 'هذا الموديل موجود بالفعل لنفس الماركة.']);
        }

        $brand = Brand::query()->find((int) $data['brand_id']);

        $defaultBase = trim(($brand?->slug ?? 'model').'-'.(Str::slug((string) ($data['name_en'] ?? '')) ?: Str::slug($nameKey) ?: 'model'), '-');

        $slug = $existing !== null && empty($data['slug'])
            ? $existing->getAttribute('slug')
            : $this->resolveSlug($data['slug'] ?? null, null, $nameKey, 'car_models', $existing, $type, $defaultBase);

        return [
            'brand_id' => (int) $data['brand_id'],
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'name_key' => $nameKey,
            'slug' => $slug,
            'aliases' => $this->parseAliases($data['aliases'] ?? null),
            'year_start' => isset($data['year_start']) ? (int) $data['year_start'] : null,
            'year_end' => isset($data['year_end']) ? (int) $data['year_end'] : null,
            'is_active' => $isActive,
            'sort_order' => (int) ($data['sort_order'] ?? $existing?->getAttribute('sort_order') ?? 0),
        ];
    }

    private function unique(string $column, string $table, mixed $ignoreId): Unique
    {
        $rule = Rule::unique($table, $column);

        if ($ignoreId !== null) {
            $rule->ignore($ignoreId);
        }

        return $rule;
    }

    private function resolveSlug(?string $slug, ?string $nameEn, string $nameAr, string $table, ?Model $existing, string $type, ?string $baseOverride = null): string
    {
        $slug = trim((string) $slug);

        if ($slug !== '') {
            return $slug;
        }

        if ($existing !== null && empty($nameEn) && $baseOverride === null) {
            return (string) $existing->getAttribute('slug');
        }

        $base = $baseOverride
            ?? (Str::slug((string) $nameEn) ?: Str::slug($nameAr) ?: $type);

        if ($base === '') {
            $base = $type.'-'.Str::lower(Str::random(6));
        }

        $candidate = $base;
        $i = 2;

        while (
            DB::table($table)
                ->where('slug', $candidate)
                ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->getKey()))
                ->exists()
        ) {
            $candidate = $base.'-'.$i++;
        }

        return $candidate;
    }

    /**
     * @return array<int, string>
     */
    private function parseAliases(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $items = preg_split('/[\r\n,]+/u', $raw) ?: [];
        $items = array_map(fn ($item) => trim((string) $item), $items);

        return array_values(array_unique(array_filter($items, fn ($item) => $item !== '')));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Model $model): array
    {
        $attributes = $model->getAttributes();
        unset($attributes['created_at'], $attributes['updated_at'], $attributes['id']);

        return $attributes;
    }
}
