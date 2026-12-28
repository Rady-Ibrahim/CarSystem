@extends('layouts.admin')

@section('title', 'تفاصيل الاستيراد #'.$import->id)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'استيراد الكتالوج', 'url' => route('admin.imports.index')], ['label' => 'تفاصيل الاستيراد #'.$import->id]]" />
@endsection

@php
    $typeLabels = [
        'governorates' => 'المحافظات',
        'areas' => 'المناطق',
        'brands' => 'الماركات',
        'models' => 'الموديلات',
    ];
    $statusLabels = [
        'pending' => 'في الانتظار',
        'processing' => 'قيد المعالجة',
        'completed' => 'مكتمل',
        'completed_with_errors' => 'مكتمل مع أخطاء',
        'failed' => 'فشل',
    ];
    $statusBadgeMap = [
        'pending' => 'pending',
        'processing' => 'pending',
        'completed' => 'published',
        'completed_with_errors' => 'suspended',
        'failed' => 'rejected',
    ];
@endphp

@section('content')
    @php
        $totalRows = (int) $import->total_rows;
        $createdRows = (int) $import->created_rows;
        $updatedRows = (int) $import->updated_rows;
        $failedRows = (int) $import->failed_rows;
        $processedRows = min($totalRows, $createdRows + $updatedRows + $failedRows);
        $percent = $import->status === 'completed'
            ? 100
            : ($totalRows > 0 ? (int) round(($processedRows / $totalRows) * 100) : 0);
        $createdPercent = $totalRows > 0 ? ($createdRows / $totalRows) * 100 : 0;
        $updatedPercent = $totalRows > 0 ? ($updatedRows / $totalRows) * 100 : 0;
        $failedPercent = $totalRows > 0 ? ($failedRows / $totalRows) * 100 : 0;
    @endphp

    <div class="page-head">
        <div class="page-head-main">
            <a href="{{ route('admin.imports.index') }}" class="btn btn-ghost btn-small">
                <x-admin.icon name="arrow-right" :size="15" />
                <span>كل عمليات الاستيراد</span>
            </a>
        </div>
        <div class="page-actions">
            @if($import->error_file_path)
                <a href="{{ route('admin.imports.errors', $import->id) }}" class="btn btn-primary btn-small">
                    <x-admin.icon name="download" :size="14" />
                    <span>تنزيل تقرير الأخطاء CSV</span>
                </a>
            @endif
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <span class="page-eyebrow"><x-admin.icon name="upload" :size="14" /> عملية استيراد</span>
                <h2 class="page-title">الاستيراد #{{ $import->id }} — {{ $typeLabels[$import->type] ?? $import->type }}</h2>
                <p class="panel-sub">{{ $import->original_filename }}</p>
            </div>
            <div class="panel-head-actions">
                <span class="badge badge-{{ $statusBadgeMap[$import->status] ?? 'neutral' }}">{{ $statusLabels[$import->status] ?? $import->status }}</span>
            </div>
        </header>

        <div class="metric-row">
            <div class="metric-card">
                <span>الإجمالي</span>
                <strong>{{ number_format($totalRows) }}</strong>
                <small>صف في الملف</small>
            </div>
            <div class="metric-card">
                <span>أُنشئ</span>
                <strong>{{ number_format($createdRows) }}</strong>
            </div>
            <div class="metric-card">
                <span>حُدِّث</span>
                <strong>{{ number_format($updatedRows) }}</strong>
            </div>
            <div class="metric-card">
                <span>فشل</span>
                <strong class="{{ $failedRows > 0 ? 'danger' : '' }}">{{ number_format($failedRows) }}</strong>
            </div>
        </div>

        <div class="progress" style="margin-bottom:18px;">
            <div class="progress-meta">
                <span>تمت معالجة {{ number_format($processedRows) }} من {{ number_format($totalRows) }} صف</span>
                <strong>{{ $percent }}%</strong>
            </div>
            <div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="نسبة اكتمال الاستيراد">
                @if($totalRows > 0)
                    @if($createdPercent > 0)<span class="progress-seg progress-seg-created" style="width: {{ $createdPercent }}%"></span>@endif
                    @if($updatedPercent > 0)<span class="progress-seg progress-seg-updated" style="width: {{ $updatedPercent }}%"></span>@endif
                    @if($failedPercent > 0)<span class="progress-seg progress-seg-failed" style="width: {{ $failedPercent }}%"></span>@endif
                @else
                    <span class="progress-fill {{ $import->status === 'failed' ? '' : 'is-success' }}" style="width: {{ $percent }}%"></span>
                @endif
            </div>
            <div class="progress-legend">
                <span><span class="legend-dot" style="--dot: var(--success-solid);"></span>أُنشئ {{ number_format($createdRows) }}</span>
                <span><span class="legend-dot" style="--dot: #60a5fa;"></span>حُدِّث {{ number_format($updatedRows) }}</span>
                <span><span class="legend-dot" style="--dot: var(--danger-solid);"></span>فشل {{ number_format($failedRows) }}</span>
            </div>
        </div>

        <dl class="details details-wide">
            <dt>النوع</dt>
            <dd>{{ $typeLabels[$import->type] ?? $import->type }} ({{ $import->type }})</dd>
            <dt>الملف</dt>
            <dd dir="ltr">{{ $import->original_filename }}</dd>
            <dt>الحالة</dt>
            <dd>{{ $statusLabels[$import->status] ?? $import->status }}</dd>
            <dt>المشرف</dt>
            <dd>{{ $import->admin?->name ?? '—' }}</dd>
            <dt>الإجمالي</dt>
            <dd>{{ $import->total_rows }}</dd>
            <dt>أُنشئ / حُدِّث / فشل</dt>
            <dd>{{ $import->created_rows }} / {{ $import->updated_rows }} / {{ $import->failed_rows }}</dd>
            <dt>البداية</dt>
            <dd dir="ltr">{{ $import->started_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
            <dt>النهاية</dt>
            <dd dir="ltr">{{ $import->finished_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        </dl>
    </section>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>أخطاء الصفوف ({{ number_format($errorRows->total()) }})</h2>
                <p class="panel-sub">الصفوف التي تعذّر استيرادها مع تفاصيل الخطأ والبيانات الأصلية.</p>
            </div>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>رقم الصف</th>
                    <th>العمود</th>
                    <th>الكود</th>
                    <th>الرسالة</th>
                    <th>البيانات الأصلية</th>
                </tr>
                </thead>
                <tbody>
                @forelse($errorRows as $error)
                    <tr>
                        <td class="num">{{ $error->row_number }}</td>
                        <td><code dir="ltr">{{ $error->column_name ?? '—' }}</code></td>
                        <td><code dir="ltr">{{ $error->error_code ?? '—' }}</code></td>
                        <td>{{ $error->message }}</td>
                        <td>
                            @if(! empty($error->raw_data))
                                <pre dir="ltr">{{ json_encode($error->raw_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="check-circle" :size="22" /></span>
                                <strong>لا توجد أخطاء.</strong>
                                <span>تمت معالجة جميع الصفوف بنجاح.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $errorRows])
    </section>
@endsection
