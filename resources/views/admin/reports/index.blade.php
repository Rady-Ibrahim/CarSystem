@extends('layouts.admin')

@section('title', 'البلاغات')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'البلاغات']]" />
@endsection

@section('content')
    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="flag" :size="14" /> حماية المجتمع</span>
            <h2 class="page-title">بلاغات المستخدمين</h2>
            <p class="page-subtitle">راجع البلاغات الواردة على الإعلانات واتخذ القرار المناسب لكل حالة.</p>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div class="panel-head-main">
                <h2>قائمة البلاغات</h2>
                <p class="panel-sub">إجمالي الإعلانات في هذه القائمة: {{ number_format($listings->total()) }}</p>
            </div>
            <div class="panel-head-actions">
                <a href="{{ route('admin.listings.index', ['has_reports' => '1']) }}" class="btn btn-small btn-ghost">
                    <x-admin.icon name="list" :size="14" />
                    <span>كل الإعلانات المبلّغ عنها</span>
                </a>
            </div>
        </div>

        <div class="tabs-bar" role="tablist" aria-label="حالة البلاغات">
            @foreach(['open' => 'مفتوحة', 'dismissed' => 'متجاهلة', 'actioned' => 'تم اتخاذ إجراء'] as $key => $label)
                <a href="{{ route('admin.reports.index', ['status' => $key]) }}" class="tab {{ $status === $key ? 'active' : '' }}" @if($status === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>

        <div class="table-wrap" style="margin-top:14px;">
            <table class="table">
                <thead>
                <tr>
                    <th>{{ __('admin.listings.title_col') }}</th>
                    <th>{{ __('admin.listings.seller') }}</th>
                    <th>{{ __('admin.listings.vehicle') }}</th>
                    <th>{{ __('admin.listings.status') }}</th>
                    <th>بلاغات ({{ $status === 'open' ? 'مفتوحة' : 'بهذه الحالة' }})</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse($listings as $listing)
                    <tr>
                        <td>
                            <div class="thumb-cell">
                                <span class="thumb-placeholder"><x-admin.icon name="flag" :size="19" /></span>
                                <div class="thumb-info">
                                    <a class="cell-title" href="{{ route('admin.reports.show', $listing->public_id) }}">{{ \Illuminate\Support\Str::limit($listing->title ?? 'بدون عنوان', 45) }}</a>
                                    <small class="cell-sub" dir="ltr">{{ $listing->public_id }}</small>
                                </div>
                            </div>
                        </td>
                        <td>{{ $listing->user?->name ?? '—' }}</td>
                        <td>{{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}</td>
                        <td><span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span></td>
                        <td><span class="badge badge-danger badge-plain">{{ $listing->filtered_reports_count }}</span></td>
                        <td>
                            <a href="{{ route('admin.reports.show', $listing->public_id) }}" class="btn btn-small btn-primary">
                                <x-admin.icon name="eye" :size="14" />
                                <span>مراجعة البلاغات</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="flag" :size="22" /></span>
                                <strong>لا توجد بلاغات.</strong>
                                <span>لا توجد بلاغات ضمن هذه الحالة حالياً.</span>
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
