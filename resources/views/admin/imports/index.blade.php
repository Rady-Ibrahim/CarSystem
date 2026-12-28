@extends('layouts.admin')

@section('title', 'استيراد الكتالوج')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'استيراد الكتالوج']]" />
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
    $statusBadges = [
        'pending' => 'pending',
        'processing' => 'pending',
        'completed' => 'published',
        'completed_with_errors' => 'suspended',
        'failed' => 'rejected',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="upload" :size="14" /> الإشراف الأعلى</span>
            <h2 class="page-title">استيراد وتصدير الكتالوج</h2>
            <p class="page-subtitle">ارفع ملفات CSV لتحديث المحافظات والمناطق والماركات والموديلات، أو صدّر البيانات الحالية.</p>
        </div>
    </div>

    <div class="grid-2 grid-2-even">
        <section class="panel">
            <header class="panel-head">
                <div class="panel-head-main">
                    <h2>رفع ملف CSV</h2>
                    <p class="panel-sub">اختر نوع الكتالوج ثم ارفع الملف لبدء الاستيراد.</p>
                </div>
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
                    <button type="submit" class="btn btn-primary">
                        <x-admin.icon name="upload" :size="16" />
                        <span>رفع وبدء الاستيراد</span>
                    </button>
                </div>
                <div>
                    <span class="field-label" style="display:block; margin-bottom:6px;">قوالب جاهزة للتنزيل</span>
                    <div class="filter-actions">
                        @foreach($types as $type)
                            <a href="{{ route('admin.imports.template', $type) }}" class="btn btn-small btn-ghost">
                                <x-admin.icon name="download" :size="14" />
                                <span>قالب {{ $typeLabels[$type] ?? $type }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </form>
            <div class="action-note" style="margin-top:14px;">الصفوف الصحيحة تُطبَّق والصفوف الخاطئة تُسجَّل في تقرير الأخطاء دون إسقاط الملف. الاستيراد Idempotent بمفاتيح slug/name_key.</div>
        </section>

        <section class="panel">
            <header class="panel-head">
                <div class="panel-head-main">
                    <h2>تصدير الكتالوج الحالي</h2>
                    <p class="panel-sub">نزّل نسخة CSV من البيانات الحالية لكل نوع.</p>
                </div>
            </header>
            <div class="action-stack">
                @foreach($types as $type)
                    <a href="{{ route('admin.imports.export', $type) }}" class="action-card">
                        <span class="action-card-icon"><x-admin.icon name="database" :size="18" /></span>
                        <span class="action-card-body">
                            <strong>تصدير {{ $typeLabels[$type] ?? $type }} CSV</strong>
                            <small>ملف UTF-8 جاهز للفتح في Excel</small>
                        </span>
                        <span class="action-card-arrow"><x-admin.icon name="download" :size="17" /></span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>

    <section class="panel">
        <form method="GET" action="{{ route('admin.imports.index') }}" class="filters">
            <div class="filters-grid">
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
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">
                    <x-admin.icon name="filter" :size="16" />
                    <span>تصفية</span>
                </button>
                <a href="{{ route('admin.imports.index') }}" class="btn btn-ghost">إعادة تعيين</a>
            </div>
        </form>
    </section>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>عمليات الاستيراد</h2>
                <p class="panel-sub">إجمالي العمليات: {{ number_format($imports->total()) }}</p>
            </div>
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
                        <td class="num">#{{ $import->id }}</td>
                        <td>{{ $typeLabels[$import->type] ?? $import->type }}</td>
                        <td dir="ltr"><span class="cell-sub">{{ $import->original_filename }}</span></td>
                        <td>
                            <span class="badge badge-{{ $statusBadges[$import->status] ?? 'neutral' }}">{{ $statusLabels[$import->status] ?? $import->status }}</span>
                        </td>
                        <td class="num">{{ $import->total_rows }}</td>
                        <td class="num">{{ $import->created_rows }}</td>
                        <td class="num">{{ $import->updated_rows }}</td>
                        <td class="num {{ $import->failed_rows > 0 ? 'danger' : '' }}">{{ $import->failed_rows }}</td>
                        <td>{{ $import->admin?->name ?? '—' }}</td>
                        <td class="nowrap" dir="ltr">{{ $import->created_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            <div class="table-actions">
                                <a href="{{ route('admin.imports.show', $import->id) }}" class="btn btn-small btn-ghost">
                                    <x-admin.icon name="eye" :size="14" />
                                    <span>التفاصيل</span>
                                </a>
                                @if($import->error_file_path)
                                    <a href="{{ route('admin.imports.errors', $import->id) }}" class="btn btn-small btn-ghost">
                                        <x-admin.icon name="download" :size="14" />
                                        <span>تنزيل الأخطاء</span>
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="upload" :size="22" /></span>
                                <strong>لا توجد عمليات استيراد.</strong>
                                <span>ارفع أول ملف CSV لبدء الاستيراد.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $imports])
    </section>
@endsection
