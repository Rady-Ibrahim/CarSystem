@extends('layouts.admin')

@section('title', 'تفاصيل الاستيراد #'.$import->id)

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
@endphp

@section('content')
    <section class="panel">
        <header class="panel-head">
            <h2>الاستيراد #{{ $import->id }}</h2>
            <div class="inline-actions">
                <a href="{{ route('admin.imports.index') }}" class="btn btn-small btn-ghost">كل عمليات الاستيراد</a>
                @if($import->error_file_path)
                    <a href="{{ route('admin.imports.errors', $import->id) }}" class="btn btn-small">تنزيل تقرير الأخطاء CSV</a>
                @endif
            </div>
        </header>
        <dl class="details">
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
            <h2>أخطاء الصفوف ({{ $errorRows->total() }})</h2>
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
                        <td>{{ $error->row_number }}</td>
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
                    <tr><td colspan="5" class="empty">لا توجد أخطاء.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $errorRows])
    </section>
@endsection
