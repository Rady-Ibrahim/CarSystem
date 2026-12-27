@extends('layouts.admin')

@section('title', __('admin.dashboard.title'))

@section('content')
    <div class="stat-grid">
        <a class="stat-card stat-highlight" href="{{ route('admin.listings.index', ['status' => 'pending']) }}">
            <span class="stat-label">{{ __('admin.dashboard.pending') }}</span>
            <strong class="stat-value">{{ number_format($stats['pending']) }}</strong>
            <small>اضغط لمراجعة طابور الانتظار</small>
        </a>
        <div class="stat-card">
            <span class="stat-label">{{ __('admin.dashboard.published') }}</span>
            <strong class="stat-value">{{ number_format($stats['published']) }}</strong>
        </div>
        <a class="stat-card" href="{{ route('admin.reports.index') }}">
            <span class="stat-label">{{ __('admin.dashboard.open_reports') }}</span>
            <strong class="stat-value">{{ number_format($stats['open_reports']) }}</strong>
        </a>
        <div class="stat-card">
            <span class="stat-label">{{ __('admin.dashboard.suspended') }}</span>
            <strong class="stat-value">{{ number_format($stats['suspended']) }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-label">{{ __('admin.dashboard.sold') }}</span>
            <strong class="stat-value">{{ number_format($stats['sold']) }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-label">{{ __('admin.dashboard.expired') }}</span>
            <strong class="stat-value">{{ number_format($stats['expired']) }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-label">مستخدمون جدد (7 أيام)</span>
            <strong class="stat-value">{{ number_format($stats['users_new_7']) }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-label">مستخدمون جدد (30 يوم)</span>
            <strong class="stat-value">{{ number_format($stats['users_new_30']) }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-label">صور قيد المعالجة</span>
            <strong class="stat-value">{{ number_format($stats['images_processing']) }}</strong>
            <small>فشل: {{ number_format($stats['images_failed']) }}</small>
        </div>
        @if($stats['imports_running'] > 0)
            <div class="stat-card">
                <span class="stat-label">عمليات استيراد قيد التنفيذ</span>
                <strong class="stat-value">{{ number_format($stats['imports_running']) }}</strong>
            </div>
        @endif
    </div>

    <section class="panel">
        <header class="panel-head">
            <h2>آخر النشاطات</h2>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>الإعلان</th>
                    <th>من</th>
                    <th>إلى</th>
                    <th>المرسل</th>
                    <th>السبب</th>
                    <th>التاريخ</th>
                </tr>
                </thead>
                <tbody>
                @forelse($activities as $activity)
                    <tr>
                        <td>
                            @if($activity->listing)
                                <a class="link" href="{{ route('admin.listings.show', $activity->listing->public_id) }}">
                                    {{ \Illuminate\Support\Str::limit($activity->listing->title ?? $activity->listing->public_id, 40) }}
                                </a>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $activity->from_status?->label() ?? '—' }}</td>
                        <td><span class="badge badge-{{ $activity->to_status->value }}">{{ $activity->to_status->label() }}</span></td>
                        <td>{{ $activity->actorLabel() }}</td>
                        <td>{{ $activity->reason_code ?? '—' }}</td>
                        <td class="nowrap" dir="ltr">{{ $activity->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">لا توجد نشاطات بعد.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($recentEvents->isNotEmpty())
        <section class="panel">
            <header class="panel-head">
                <h2>أحدث أحداث التحليلات</h2>
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>الحدث</th>
                        <th>الإعلان</th>
                        <th>مستخدم</th>
                        <th>التاريخ</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($recentEvents as $event)
                        <tr>
                            <td>{{ $event->event_name }}</td>
                            <td>{{ $event->listing_id ?? '—' }}</td>
                            <td>{{ $event->user_id ?? '—' }}</td>
                            <td class="nowrap" dir="ltr">{{ $event->occurred_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
