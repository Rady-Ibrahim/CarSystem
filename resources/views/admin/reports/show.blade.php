@extends('layouts.admin')

@section('title', 'بلاغات الإعلان')

@section('content')
    <div class="page-head">
        <a href="{{ route('admin.reports.index') }}" class="btn btn-ghost">رجوع إلى البلاغات</a>
        <a href="{{ route('admin.listings.show', $listing->public_id) }}" class="btn btn-small">عرض صفحة الإعلان</a>
    </div>

    <section class="panel">
        <header class="panel-head">
            <h2>{{ $listing->title ?? 'بدون عنوان' }}</h2>
            <span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span>
        </header>
        <dl class="details">
            <dt>المعرّف</dt><dd dir="ltr">{{ $listing->public_id }}</dd>
            <dt>{{ __('admin.listings.seller') }}</dt><dd>{{ $listing->user?->name ?? '—' }}</dd>
            <dt>{{ __('admin.listings.vehicle') }}</dt><dd>{{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}</dd>
            <dt>{{ __('admin.listings.location') }}</dt><dd>{{ $listing->governorate?->name_ar ?? '—' }}</dd>
            <dt>{{ __('admin.listings.price') }}</dt><dd>{{ number_format((float) $listing->price) }} ج.م</dd>
            <dt>إجمالي البلاغات</dt><dd>{{ (int) $listing->reports_count }}</dd>
        </dl>
        @if($listing->images->isNotEmpty())
            <div class="image-strip">
                @foreach($listing->images as $image)
                    @php $thumb = $image->urlFor('thumb'); @endphp
                    @if($thumb)
                        <img src="{{ $thumb }}" alt="صورة" loading="lazy">
                    @endif
                @endforeach
            </div>
        @endif
    </section>

    <section class="panel">
        <header class="panel-head">
            <h2>البلاغات ({{ $reports->count() }})</h2>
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
                @foreach($reports as $report)
                    <tr>
                        <td>{{ config('listings.report_reasons.'.$report->reason_code, $report->reason_code) }}</td>
                        <td>{{ $report->description ?? '—' }}</td>
                        <td>{{ $report->reporter?->name ?? '—' }}</td>
                        <td>
                            @php
                                $reportBadge = match($report->status) {
                                    'open' => 'pending',
                                    'dismissed' => 'deleted',
                                    default => 'suspended',
                                };
                            @endphp
                            <span class="badge badge-{{ $reportBadge }}">{{ $report->status === 'open' ? 'مفتوح' : ($report->status === 'dismissed' ? 'متجاهل' : 'تم اتخاذ إجراء') }}</span>
                            @if($report->reviewer)
                                <small class="muted">بواسطة {{ $report->reviewer->name }}</small>
                            @endif
                            @if($report->resolution_note)
                                <small class="muted">ملاحظة: {{ $report->resolution_note }}</small>
                            @endif
                        </td>
                        <td class="nowrap" dir="ltr">{{ $report->created_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            @if($report->status === 'open')
                                <div class="inline-actions">
                                    <form method="POST" action="{{ route('admin.reports.dismiss', $report->id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-small btn-ghost">تجاهل</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.reports.action', $report->id) }}" data-confirm="سيتم اعتماد البلاغ وتعليق الإعلان إن كان منشوراً. متابعة؟">
                                        @csrf
                                        <button type="submit" class="btn btn-small btn-danger">اتخاذ إجراء</button>
                                    </form>
                                </div>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
