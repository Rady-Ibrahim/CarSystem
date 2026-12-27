@extends('layouts.admin')

@section('title', 'استيراد الكتالوج')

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
    $statusBadges = [
        'pending' => 'badge-pending',
        'processing' => 'badge-pending',
        'completed' => 'badge-published',
        'completed_with_errors' => 'badge-suspended',
        'failed' => 'badge-rejected',
    ];
@endphp

@section('content')
    <section class="panel">
        <header class="panel-head">
            <h2>رفع ملف CSV</h2>
        </header>
        <form method="POST" action="{{ route('admin.imports.store') }}" enctype="multipart/form-data" class="form-grid">
            @csrf
            <div class="form-grid-inner">
                <label class="field">
                    <span>نوع الكتالوج</span>
                    <select name="type" required>
                        @foreach($types as $type)
                            <option value="{{ $type }}" @selected(old('type') === $type)>{{ $typeLabels[$type] ?? $type }} ({{ $type }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>ملف CSV (UTF-8 بحد {{ $maxFileMb }}MB و{{ number_format($maxRows) }} صف)</span>
                    <input type="file" name="file" accept=".csv,text/csv" required>
                </label>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">رفع وبدء الاستيراد</button>
                @foreach($types as $type)
                    <a href="{{ route('admin.imports.template', $type) }}" class="btn btn-small btn-ghost">قالب {{ $typeLabels[$type] ?? $type }}</a>
                @endforeach
            </div>
        </form>
        <p class="muted" style="margin-top:10px;">الصفوف الصحيحة تُطبَّق والصفوف الخاطئة تُسجَّل في تقرير الأخطاء دون إسقاط الملف. الاستيراد Idempotent بمفاتيح slug/name_key.</p>
    </section>

    <section class="panel">
        <header class="panel-head">
            <h2>تصدير الكتالوج الحالي</h2>
        </header>
        <div class="filter-actions">
            @foreach($types as $type)
                <a href="{{ route('admin.imports.export', $type) }}" class="btn btn-small">تصدير {{ $typeLabels[$type] ?? $type }} CSV</a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('admin.imports.index') }}" class="filters">
            <label class="field">
                <span>النوع</span>
                <select name="type">
                    <option value="">الكل</option>
                    @foreach($types as $type)
                        <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $typeLabels[$type] ?? $type }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                <span>الحالة</span>
                <select name="status">
                    <option value="">الكل</option>
                    @foreach($statusLabels as $status => $label)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">تصفية</button>
                <a href="{{ route('admin.imports.index') }}" class="btn btn-ghost">إعادة تعيين</a>
            </div>
        </form>
    </section>

    <section class="panel">
        <header class="panel-head">
            <h2>عمليات الاستيراد</h2>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>النوع</th>
                    <th>الملف</th>
                    <th>الحالة</th>
                    <th>الإجمالي</th>
                    <th>أُنشئ</th>
                    <th>حُدِّث</th>
                    <th>فشل</th>
                    <th>المشرف</th>
                    <th>التاريخ</th>
                    <th>الإجراءات</th>
                </tr>
                </thead>
                <tbody>
                @forelse($imports as $import)
                    <tr>
                        <td>{{ $import->id }}</td>
                        <td>{{ $typeLabels[$import->type] ?? $import->type }}</td>
                        <td dir="ltr">{{ $import->original_filename }}</td>
                        <td>
                            <span class="badge {{ $statusBadges[$import->status] ?? '' }}">{{ $statusLabels[$import->status] ?? $import->status }}</span>
                        </td>
                        <td>{{ $import->total_rows }}</td>
                        <td>{{ $import->created_rows }}</td>
                        <td>{{ $import->updated_rows }}</td>
                        <td>{{ $import->failed_rows }}</td>
                        <td>{{ $import->admin?->name ?? '—' }}</td>
                        <td class="nowrap" dir="ltr">{{ $import->created_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            <div class="inline-actions">
                                <a href="{{ route('admin.imports.show', $import->id) }}" class="btn btn-small">التفاصيل</a>
                                @if($import->error_file_path)
                                    <a href="{{ route('admin.imports.errors', $import->id) }}" class="btn btn-small btn-ghost">تنزيل الأخطاء</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="empty">لا توجد عمليات استيراد.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $imports])
    </section>
@endsection
