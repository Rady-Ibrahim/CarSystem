@extends('layouts.admin')

@section('title', __('admin.listings.title'))

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => __('admin.listings.title')]]" />
@endsection

@section('content')
    @php
        $without = function (array $keys) use ($filters) {
            $query = array_diff_key($filters, array_flip(array_merge($keys, ['page'])));

            return route('admin.listings.index', array_filter($query, fn ($value) => $value !== null && $value !== ''));
        };

        $chips = [];

        if (! empty($filters['status'])) {
            $statusLabel = $filters['status'];
            foreach ($statuses as $statusOption) {
                if ($statusOption->value === $filters['status']) {
                    $statusLabel = $statusOption->label();
                    break;
                }
            }
            $chips[] = ['label' => 'الحالة: '.$statusLabel, 'url' => $without(['status'])];
        }

        if (! empty($filters['governorate_id'])) {
            $selectedGovernorate = $governorates->firstWhere('id', (int) $filters['governorate_id']);
            $chips[] = ['label' => 'المحافظة: '.($selectedGovernorate?->name_ar ?? $filters['governorate_id']), 'url' => $without(['governorate_id'])];
        }

        if (! empty($filters['brand_id'])) {
            $selectedBrand = $brands->firstWhere('id', (int) $filters['brand_id']);
            $chips[] = ['label' => 'الماركة: '.($selectedBrand?->name_ar ?? $filters['brand_id']), 'url' => $without(['brand_id'])];
        }

        if (! empty($filters['from'])) {
            $chips[] = ['label' => 'من: '.$filters['from'], 'url' => $without(['from'])];
        }

        if (! empty($filters['to'])) {
            $chips[] = ['label' => 'إلى: '.$filters['to'], 'url' => $without(['to'])];
        }

        if (($filters['q'] ?? '') !== '') {
            $chips[] = ['label' => 'بحث: '.$filters['q'], 'url' => $without(['q'])];
        }

        if (($filters['has_reports'] ?? '0') === '1') {
            $chips[] = ['label' => 'عليها بلاغات', 'url' => $without(['has_reports'])];
        }
    @endphp

    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="list" :size="14" /> إدارة المحتوى</span>
            <h2 class="page-title">إدارة الإعلانات</h2>
            <p class="page-subtitle">ابحث وصفِّ الإعلانات حسب الحالة أو الموقع أو الماركة، ثم افتح الإعلان لمراجعته.</p>
        </div>
        <div class="page-actions">
            @if(($filters['status'] ?? '') !== 'pending')
                <a href="{{ route('admin.listings.index', ['status' => 'pending']) }}" class="btn btn-ghost">
                    <x-admin.icon name="clock" :size="16" />
                    <span>طابور المراجعة</span>
                </a>
            @endif
            <a href="{{ route('admin.listings.index') }}" class="btn btn-ghost">
                <x-admin.icon name="refresh" :size="16" />
                <span>عرض الكل</span>
            </a>
        </div>
    </div>

    <section class="panel">
        <form method="GET" action="{{ route('admin.listings.index') }}" class="filters">
            <div class="filters-grid filters-grid-6">
                <label class="field">
                    <span>{{ __('admin.listings.status') }}</span>
                    <select name="status">
                        <option value="">{{ __('admin.listings.all_statuses') }}</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>المحافظة</span>
                    <select name="governorate_id">
                        <option value="">الكل</option>
                        @foreach($governorates as $governorate)
                            <option value="{{ $governorate->id }}" @selected((string) ($filters['governorate_id'] ?? '') === (string) $governorate->id)>{{ $governorate->name_ar }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>الماركة</span>
                    <select name="brand_id">
                        <option value="">الكل</option>
                        @foreach($brands as $brand)
                            <option value="{{ $brand->id }}" @selected((string) ($filters['brand_id'] ?? '') === (string) $brand->id)>{{ $brand->name_ar }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>من تاريخ</span>
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                </label>
                <label class="field">
                    <span>إلى تاريخ</span>
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                </label>
                <label class="field">
                    <span>بحث</span>
                    <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="عنوان أو معرّف">
                </label>
                <label class="checkbox filter-check">
                    <input type="checkbox" name="has_reports" value="1" @checked(($filters['has_reports'] ?? '0') === '1')>
                    <span>عليها بلاغات</span>
                </label>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">
                    <x-admin.icon name="filter" :size="16" />
                    <span>تصفية</span>
                </button>
                <a href="{{ route('admin.listings.index') }}" class="btn btn-ghost">إعادة تعيين</a>
            </div>
        </form>

        @include('admin.partials.filter-chips', ['chips' => $chips])
    </section>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>قائمة الإعلانات</h2>
                <p class="panel-sub">إجمالي النتائج: {{ number_format($listings->total()) }} إعلان</p>
            </div>
            <div class="panel-head-actions">
                <span class="badge badge-neutral badge-plain">{{ number_format($listings->total()) }} إعلان</span>
            </div>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>{{ __('admin.listings.title_col') }}</th>
                    <th>{{ __('admin.listings.seller') }}</th>
                    <th>{{ __('admin.listings.vehicle') }}</th>
                    <th>{{ __('admin.listings.location') }}</th>
                    <th>{{ __('admin.listings.price') }}</th>
                    <th>{{ __('admin.listings.status') }}</th>
                    <th>{{ __('admin.listings.images') }}</th>
                    <th>بلاغات</th>
                    <th>{{ __('admin.listings.submitted_at') }}</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse($listings as $listing)
                    @php
                        $phone = $listing->user?->phone;
                        $maskedPhone = $phone ? substr($phone, 0, 5).'****'.substr($phone, -2) : '—';
                        $thumb = $listing->primaryImage?->urlFor('thumb');
                    @endphp
                    <tr>
                        <td>
                            <div class="thumb-cell">
                                @if($thumb)
                                    <img class="table-thumb" src="{{ $thumb }}" alt="" loading="lazy">
                                @else
                                    <span class="thumb-placeholder"><x-admin.icon name="car" :size="20" /></span>
                                @endif
                                <div class="thumb-info">
                                    <a class="cell-title" href="{{ route('admin.listings.show', $listing->public_id) }}">{{ \Illuminate\Support\Str::limit($listing->title ?? 'بدون عنوان', 45) }}</a>
                                    <small class="cell-sub" dir="ltr">{{ $listing->public_id }}</small>
                                </div>
                            </div>
                        </td>
                        <td>
                            {{ $listing->user?->name ?? '—' }}
                            <small class="cell-sub" dir="ltr">{{ $maskedPhone }}</small>
                        </td>
                        <td>
                            {{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}
                            <small class="cell-sub">{{ $listing->year ?? '—' }}</small>
                        </td>
                        <td>{{ $listing->governorate?->name_ar ?? '—' }}</td>
                        <td class="nowrap">{{ number_format((float) $listing->price) }} <small class="muted">جنيه</small></td>
                        <td><span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span></td>
                        <td class="num">{{ $listing->images_count }}</td>
                        <td>
                            @if($listing->reports_count > 0)
                                <span class="badge badge-danger badge-plain">{{ $listing->reports_count }}</span>
                            @else
                                <span class="muted">0</span>
                            @endif
                        </td>
                        <td class="nowrap" dir="ltr">{{ $listing->submitted_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>
                            <a href="{{ route('admin.listings.show', $listing->public_id) }}" class="btn btn-small btn-ghost">
                                <x-admin.icon name="eye" :size="14" />
                                <span>{{ __('admin.listings.view') }}</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="inbox" :size="22" /></span>
                                <strong>{{ __('admin.listings.empty') }}</strong>
                                <span>جرّب تغيير الفلاتر أو إعادة تعيين البحث.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $listings])
    </section>
@endsection
