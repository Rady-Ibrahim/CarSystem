@extends('layouts.admin')

@section('title', __('admin.dashboard.title'))

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => __('admin.dashboard.title')]]" />
@endsection

@section('content')
    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="sparkles" :size="14" /> نظرة سريعة</span>
            <h2 class="page-title">نظرة عامة على المنصة</h2>
            <p class="page-subtitle">تابع طابور المراجعة والبلاغات وحالة النظام من شاشة واحدة.</p>
        </div>
        @if($stats['pending'] > 0)
            <div class="page-actions">
                <a href="{{ route('admin.listings.index', ['status' => 'pending']) }}" class="btn btn-primary">
                    <x-admin.icon name="clock" :size="16" />
                    <span>ابدأ المراجعة</span>
                </a>
            </div>
        @endif
    </div>

    <div class="quick-grid">
        <a class="quick-card tone-warning" href="{{ route('admin.listings.index', ['status' => 'pending']) }}">
            <span class="quick-icon"><x-admin.icon name="clock" :size="21" /></span>
            <span class="quick-body">
                <span class="quick-label">{{ __('admin.dashboard.pending') }}</span>
                <span class="quick-value">{{ number_format($stats['pending']) }}</span>
                <span class="quick-hint">إعلانات بانتظار المراجعة الآن</span>
            </span>
            <span class="quick-arrow"><x-admin.icon name="chevron-left" :size="18" /></span>
        </a>

        <a class="quick-card tone-danger" href="{{ route('admin.reports.index') }}">
            <span class="quick-icon"><x-admin.icon name="flag" :size="21" /></span>
            <span class="quick-body">
                <span class="quick-label">{{ __('admin.dashboard.open_reports') }}</span>
                <span class="quick-value">{{ number_format($stats['open_reports']) }}</span>
                <span class="quick-hint">بلاغات تحتاج إلى متابعة</span>
            </span>
            <span class="quick-arrow"><x-admin.icon name="chevron-left" :size="18" /></span>
        </a>

        @if($stats['images_processing'] > 0 || $stats['images_failed'] > 0)
            <a class="quick-card tone-info" href="{{ route('admin.dashboard') }}">
                <span class="quick-icon"><x-admin.icon name="image" :size="21" /></span>
                <span class="quick-body">
                    <span class="quick-label">صور قيد المعالجة</span>
                    <span class="quick-value">{{ number_format($stats['images_processing']) }}</span>
                    <span class="quick-hint">فشل: {{ number_format($stats['images_failed']) }}</span>
                </span>
            </a>
        @endif

        @if($stats['imports_running'] > 0)
            <div class="quick-card tone-purple">
                <span class="quick-icon"><x-admin.icon name="upload" :size="21" /></span>
                <span class="quick-body">
                    <span class="quick-label">عمليات استيراد قيد التنفيذ</span>
                    <span class="quick-value">{{ number_format($stats['imports_running']) }}</span>
                    <span class="quick-hint">تتم المعالجة في الخلفية</span>
                </span>
            </div>
        @endif
    </div>

    <div class="section-stack">
        <div class="section-header">
            <h2>مؤشرات المنصة</h2>
            <span class="muted">الأرقام محدّثة حسب بيانات النظام الحالية</span>
        </div>
        <div class="stat-grid">
            <a class="stat-card stat-highlight tone-warning" href="{{ route('admin.listings.index', ['status' => 'pending']) }}">
                <span class="stat-top">
                    <span class="stat-label">{{ __('admin.dashboard.pending') }}</span>
                    <span class="stat-icon"><x-admin.icon name="clock" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['pending']) }}</strong>
                <span class="stat-hint">اضغط لمراجعة طابور الانتظار</span>
            </a>
            <div class="stat-card tone-success">
                <span class="stat-top">
                    <span class="stat-label">{{ __('admin.dashboard.published') }}</span>
                    <span class="stat-icon"><x-admin.icon name="check-circle" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['published']) }}</strong>
            </div>
            <a class="stat-card tone-danger" href="{{ route('admin.reports.index') }}">
                <span class="stat-top">
                    <span class="stat-label">{{ __('admin.dashboard.open_reports') }}</span>
                    <span class="stat-icon"><x-admin.icon name="flag" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['open_reports']) }}</strong>
                <span class="stat-hint">بلاغات مفتوحة</span>
            </a>
            <div class="stat-card tone-purple">
                <span class="stat-top">
                    <span class="stat-label">{{ __('admin.dashboard.suspended') }}</span>
                    <span class="stat-icon"><x-admin.icon name="ban" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['suspended']) }}</strong>
            </div>
            <div class="stat-card tone-info">
                <span class="stat-top">
                    <span class="stat-label">{{ __('admin.dashboard.sold') }}</span>
                    <span class="stat-icon"><x-admin.icon name="tag" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['sold']) }}</strong>
            </div>
            <div class="stat-card tone-neutral">
                <span class="stat-top">
                    <span class="stat-label">{{ __('admin.dashboard.expired') }}</span>
                    <span class="stat-icon"><x-admin.icon name="history" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['expired']) }}</strong>
            </div>
            <div class="stat-card tone-accent">
                <span class="stat-top">
                    <span class="stat-label">مستخدمون جدد (7 أيام)</span>
                    <span class="stat-icon"><x-admin.icon name="users" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['users_new_7']) }}</strong>
            </div>
            <div class="stat-card tone-accent">
                <span class="stat-top">
                    <span class="stat-label">مستخدمون جدد (30 يوم)</span>
                    <span class="stat-icon"><x-admin.icon name="user" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['users_new_30']) }}</strong>
            </div>
            <div class="stat-card tone-info">
                <span class="stat-top">
                    <span class="stat-label">صور قيد المعالجة</span>
                    <span class="stat-icon"><x-admin.icon name="image" :size="17" /></span>
                </span>
                <strong class="stat-value">{{ number_format($stats['images_processing']) }}</strong>
                <span class="stat-hint">فشل: {{ number_format($stats['images_failed']) }}</span>
            </div>
            @if($stats['imports_running'] > 0)
                <div class="stat-card tone-purple">
                    <span class="stat-top">
                        <span class="stat-label">عمليات استيراد قيد التنفيذ</span>
                        <span class="stat-icon"><x-admin.icon name="upload" :size="17" /></span>
                    </span>
                    <strong class="stat-value">{{ number_format($stats['imports_running']) }}</strong>
                </div>
            @endif
        </div>
    </div>

    <div class="section-stack">
        <div class="section-header">
            <h2>الرسوم البيانية</h2>
            <span class="muted">نشاط الإعلانات آخر 7 أيام وتوزيع الحالات الحالية</span>
        </div>
        <div class="chart-grid">
            <section class="panel chart-panel">
                <header class="panel-head">
                    <div class="panel-head-main">
                        <h2>نشاط الإعلانات</h2>
                        <p class="panel-sub">عدد انتقالات حالة الإعلان لكل يوم.</p>
                    </div>
                </header>
                @php
                    $maxActivity = max(1, (int) collect($activityChart)->max('count'));
                    $activityPoints = collect($activityChart)->values()->map(function (array $item, int $index) use ($maxActivity): array {
                        return [
                            'x' => 48 + ($index * 84),
                            'y' => 170 - ((int) $item['count'] / $maxActivity * 120),
                            'count' => (int) $item['count'],
                            'label' => $item['label'],
                        ];
                    });
                    $polyline = $activityPoints->map(fn (array $point) => $point['x'].','.$point['y'])->implode(' ');
                @endphp
                <div class="chart-wrap">
                    <svg id="activity-chart" viewBox="0 0 620 220" role="img" aria-label="نشاط الإعلانات آخر 7 أيام">
                        @for($i = 0; $i <= 4; $i++)
                            <line x1="48" y1="{{ 50 + ($i * 30) }}" x2="572" y2="{{ 50 + ($i * 30) }}" class="chart-grid-line"/>
                        @endfor
                        <polyline points="{{ $polyline }}" fill="none" class="chart-line"/>
                        @foreach($activityPoints as $point)
                            <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="5" class="chart-point"/>
                            <text x="{{ $point['x'] }}" y="{{ $point['y'] - 10 }}" text-anchor="middle" class="chart-value">{{ $point['count'] }}</text>
                            <text x="{{ $point['x'] }}" y="198" text-anchor="middle" class="chart-label">{{ $point['label'] }}</text>
                        @endforeach
                    </svg>
                </div>
            </section>

            <section class="panel chart-panel">
                <header class="panel-head">
                    <div class="panel-head-main">
                        <h2>توزيع حالات الإعلانات</h2>
                        <p class="panel-sub">الحالات الحالية لجميع الإعلانات.</p>
                    </div>
                </header>
                @php
                    $statusTotal = (int) collect($statusDistribution)->sum('value');
                    $circumference = 2 * pi() * 70;
                    $offset = 0;
                @endphp
                <div class="chart-wrap chart-donut-wrap">
                    <svg id="status-chart" viewBox="0 0 230 230" role="img" aria-label="توزيع حالات الإعلانات">
                        <circle cx="115" cy="115" r="70" fill="none" stroke="currentColor" stroke-width="24" class="chart-donut-track"/>
                        @foreach($statusDistribution as $status)
                            @php
                                $segment = $statusTotal > 0 ? ($status['value'] / $statusTotal) * $circumference : 0;
                                $dashOffset = -$offset;
                                $offset += $segment;
                            @endphp
                            @if($segment > 0)
                                <circle cx="115" cy="115" r="70" fill="none" stroke="{{ $status['color'] }}" stroke-width="24"
                                        stroke-dasharray="{{ $segment }} {{ $circumference - $segment }}"
                                        stroke-dashoffset="{{ $dashOffset }}"
                                        transform="rotate(-90 115 115)" class="chart-donut-segment"/>
                            @endif
                        @endforeach
                        <text x="115" y="108" text-anchor="middle" class="chart-donut-value">{{ number_format($statusTotal) }}</text>
                        <text x="115" y="132" text-anchor="middle" class="chart-donut-label">إعلان</text>
                    </svg>
                    <div class="chart-legend">
                        @foreach($statusDistribution as $status)
                            <div class="chart-legend-item">
                                <span class="chart-legend-dot" style="background: {{ $status['color'] }};"></span>
                                <span>{{ $status['label'] }}</span>
                                <strong>{{ number_format($status['value']) }}</strong>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>آخر النشاطات</h2>
                <p class="panel-sub">أحدث انتقالات الحالة التي تمت على الإعلانات.</p>
            </div>
            <div class="panel-head-actions">
                <a href="{{ route('admin.listings.index') }}" class="btn btn-ghost btn-small">
                    <span>كل الإعلانات</span>
                    <x-admin.icon name="chevron-left" :size="15" />
                </a>
            </div>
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
                                <a class="cell-title" href="{{ route('admin.listings.show', $activity->listing->public_id) }}">
                                    {{ \Illuminate\Support\Str::limit($activity->listing->title ?? $activity->listing->public_id, 40) }}
                                </a>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td>{{ $activity->from_status?->label() ?? '—' }}</td>
                        <td><span class="badge badge-{{ $activity->to_status->value }}">{{ $activity->to_status->label() }}</span></td>
                        <td>{{ $activity->actorLabel() }}</td>
                        <td>{{ $activity->reason_code ?? '—' }}</td>
                        <td class="nowrap" dir="ltr">{{ $activity->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="activity" :size="22" /></span>
                                <strong>لا توجد نشاطات بعد.</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($recentEvents->isNotEmpty())
        <section class="panel">
            <header class="panel-head">
                <div class="panel-head-main">
                    <h2>أحدث أحداث التحليلات</h2>
                    <p class="panel-sub">آخر الأحداث المسجلة من المستخدمين والمنصة.</p>
                </div>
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
                            <td><span class="badge badge-info badge-plain">{{ $event->label() }}</span></td>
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
