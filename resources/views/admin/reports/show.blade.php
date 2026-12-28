@extends('layouts.admin')

@section('title', 'بلاغات الإعلان')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'البلاغات', 'url' => route('admin.reports.index')], ['label' => 'بلاغات الإعلان']]" />
@endsection

@section('content')
    <div class="page-head">
        <div class="page-head-main">
            <a href="{{ route('admin.reports.index') }}" class="btn btn-ghost btn-small">
                <x-admin.icon name="arrow-right" :size="15" />
                <span>رجوع إلى البلاغات</span>
            </a>
        </div>
        <div class="page-actions">
            <a href="{{ route('admin.listings.show', $listing->public_id) }}" class="btn btn-small btn-ghost">
                <x-admin.icon name="car" :size="14" />
                <span>عرض صفحة الإعلان</span>
            </a>
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <span class="page-eyebrow"><x-admin.icon name="flag" :size="14" /> مراجعة البلاغات</span>
                <h2 class="page-title">{{ $listing->title ?? 'بدون عنوان' }}</h2>
                <p class="panel-sub" dir="ltr">{{ $listing->public_id }}</p>
            </div>
            <div class="panel-head-actions">
                <span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span>
            </div>
        </header>

        <dl class="details">
            <dt>المعرّف</dt><dd dir="ltr">{{ $listing->public_id }}</dd>
            <dt>{{ __('admin.listings.seller') }}</dt><dd>{{ $listing->user?->name ?? '—' }}</dd>
            <dt>{{ __('admin.listings.vehicle') }}</dt><dd>{{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}</dd>
            <dt>{{ __('admin.listings.location') }}</dt><dd>{{ $listing->governorate?->name_ar ?? '—' }}</dd>
            <dt>{{ __('admin.listings.price') }}</dt><dd>{{ number_format((float) $listing->price) }} جنيه</dd>
            <dt>إجمالي البلاغات</dt><dd>{{ (int) $listing->reports_count }}</dd>
        </dl>

        @if($listing->images->isNotEmpty())
            <div class="image-strip">
                @foreach($listing->images as $image)
                    @php
                        $thumb = $image->urlFor('thumb');
                        $large = $image->urlFor('large') ?? $thumb;
                    @endphp
                    @if($thumb)
                        <button type="button" class="image-strip-item" data-lightbox="{{ $large }}" data-lightbox-alt="صورة الإعلان" data-lightbox-caption="صورة #{{ $image->sort_order + 1 }}">
                            <img src="{{ $thumb }}" alt="صورة الإعلان" loading="lazy">
                        </button>
                    @endif
                @endforeach
            </div>
        @endif
    </section>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>البلاغات ({{ $reports->count() }})</h2>
                <p class="panel-sub">راجع كل بلاغ ثم تجاهله أو اتخذ إجراءً مناسباً.</p>
            </div>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>السبب</th>
                    <th>التفاصيل</th>
                    <th>المبلّغ</th>
                    <th>الحالة</th>
                    <th>التاريخ</th>
                    <th>الإجراء</th>
                </tr>
                </thead>
                <tbody>
                @forelse($reports as $report)
                    @php
                        $reportBadge = match($report->status) {
                            'open' => 'pending',
                            'dismissed' => 'neutral',
                            default => 'purple',
                        };
                    @endphp
                    <tr>
                        <td><span class="badge badge-neutral badge-plain">{{ config('listings.report_reasons.'.$report->reason_code, $report->reason_code) }}</span></td>
                        <td>{{ $report->description ?? '—' }}</td>
                        <td>{{ $report->reporter?->name ?? '—' }}</td>
                        <td>
                            <span class="badge badge-{{ $reportBadge }}">{{ $report->status === 'open' ? 'مفتوح' : ($report->status === 'dismissed' ? 'متجاهل' : 'تم اتخاذ إجراء') }}</span>
                            @if($report->reviewer)
                                <small class="cell-sub">بواسطة {{ $report->reviewer->name }}</small>
                            @endif
                            @if($report->resolution_note)
                                <small class="cell-sub">ملاحظة: {{ $report->resolution_note }}</small>
                            @endif
                        </td>
                        <td class="nowrap" dir="ltr">{{ $report->created_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            @if($report->status === 'open')
                                <div class="inline-actions">
                                    <form method="POST" action="{{ route('admin.reports.dismiss', $report->id) }}" data-confirm="سيتم تجاهل هذا البلاغ دون تغيير حالة الإعلان. متابعة؟" data-confirm-title="تجاهل البلاغ" data-confirm-button="تجاهل البلاغ" data-confirm-tone="warning">
                                        @csrf
                                        <button type="submit" class="btn btn-small btn-ghost">تجاهل</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.reports.action', $report->id) }}" data-confirm="سيتم اعتماد البلاغ وتعليق الإعلان إن كان منشوراً. متابعة؟" data-confirm-title="اتخاذ إجراء" data-confirm-button="اتخاذ إجراء">
                                        @csrf
                                        <button type="submit" class="btn btn-small btn-danger">اتخاذ إجراء</button>
                                    </form>
                                </div>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="inbox" :size="22" /></span>
                                <strong>لا توجد بلاغات.</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
