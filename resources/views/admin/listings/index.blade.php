@extends('layouts.admin')

@section('title', __('admin.listings.title'))

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('admin.listings.index') }}" class="filters">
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
            <label class="checkbox field-inline">
                <input type="checkbox" name="has_reports" value="1" @checked(($filters['has_reports'] ?? '0') === '1')>
                <span>عليها بلاغات</span>
            </label>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">تصفية</button>
                <a href="{{ route('admin.listings.index') }}" class="btn btn-ghost">إعادة تعيين</a>
            </div>
        </form>
    </section>

    <section class="panel">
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
                    @endphp
                    <tr>
                        <td>
                            <a class="link strong" href="{{ route('admin.listings.show', $listing->public_id) }}">{{ \Illuminate\Support\Str::limit($listing->title ?? 'بدون عنوان', 45) }}</a>
                            <small class="muted" dir="ltr">{{ $listing->public_id }}</small>
                        </td>
                        <td>
                            {{ $listing->user?->name ?? '—' }}
                            <small class="muted" dir="ltr">{{ $maskedPhone }}</small>
                        </td>
                        <td>
                            {{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}
                            <small class="muted">{{ $listing->year ?? '—' }}</small>
                        </td>
                        <td>{{ $listing->governorate?->name_ar ?? '—' }}</td>
                        <td class="nowrap">{{ number_format((float) $listing->price) }} ج.م</td>
                        <td><span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span></td>
                        <td>{{ $listing->images_count }}</td>
                        <td>
                            @if($listing->reports_count > 0)
                                <span class="badge badge-danger">{{ $listing->reports_count }}</span>
                            @else
                                0
                            @endif
                        </td>
                        <td class="nowrap" dir="ltr">{{ $listing->submitted_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>
                            <a href="{{ route('admin.listings.show', $listing->public_id) }}" class="btn btn-small">{{ __('admin.listings.view') }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="empty">{{ __('admin.listings.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $listings])
    </section>
@endsection
