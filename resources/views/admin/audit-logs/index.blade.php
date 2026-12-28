@extends('layouts.admin')

@section('title', 'سجل التدقيق')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'سجل التدقيق']]" />
@endsection

@section('content')
    @php
        $without = function (array $keys) use ($filters) {
            $query = array_diff_key($filters, array_flip(array_merge($keys, ['page'])));

            return route('admin.audit-logs.index', array_filter($query, fn ($value) => $value !== null && $value !== ''));
        };

        $chips = [];

        if (! empty($filters['admin_id'])) {
            $selectedAdmin = $admins->firstWhere('id', (int) $filters['admin_id']);
            $chips[] = ['label' => 'المشرف: '.($selectedAdmin?->name ?? $filters['admin_id']), 'url' => $without(['admin_id'])];
        }
        if (! empty($filters['action'])) {
            $chips[] = ['label' => 'الإجراء: '.$filters['action'], 'url' => $without(['action'])];
        }
        if (! empty($filters['entity_type'])) {
            $chips[] = ['label' => 'الكيان: '.$filters['entity_type'], 'url' => $without(['entity_type'])];
        }
        if (! empty($filters['entity_id'])) {
            $chips[] = ['label' => 'معرّف الكيان: '.$filters['entity_id'], 'url' => $without(['entity_id'])];
        }
        if (! empty($filters['date_from'])) {
            $chips[] = ['label' => 'من: '.$filters['date_from'], 'url' => $without(['date_from'])];
        }
        if (! empty($filters['date_to'])) {
            $chips[] = ['label' => 'إلى: '.$filters['date_to'], 'url' => $without(['date_to'])];
        }
    @endphp

    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="history" :size="14" /> الإشراف الأعلى</span>
            <h2 class="page-title">سجل التدقيق</h2>
            <p class="page-subtitle">تتبّع كل إجراء قام به المشرفون مع مقارنة القيم قبل وبعد التغيير.</p>
        </div>
    </div>

    <section class="panel">
        <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="filters">
            <div class="filters-grid filters-grid-6">
                <label class="field">
                    <span>المشرف</span>
                    <select name="admin_id">
                        <option value="">الكل</option>
                        @foreach($admins as $admin)
                            <option value="{{ $admin->id }}" @selected((string) ($filters['admin_id'] ?? '') === (string) $admin->id)>{{ $admin->name }} ({{ $admin->email }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>الإجراء</span>
                    <input type="text" name="action" value="{{ $filters['action'] ?? '' }}" placeholder="مثال: listing.approved">
                </label>
                <label class="field">
                    <span>نوع الكيان</span>
                    <input type="text" name="entity_type" value="{{ $filters['entity_type'] ?? '' }}" placeholder="Listing">
                </label>
                <label class="field">
                    <span>معرّف الكيان</span>
                    <input type="text" name="entity_id" value="{{ $filters['entity_id'] ?? '' }}">
                </label>
                <label class="field">
                    <span>من تاريخ</span>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
                </label>
                <label class="field">
                    <span>إلى تاريخ</span>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
                </label>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">
                    <x-admin.icon name="filter" :size="16" />
                    <span>تصفية</span>
                </button>
                <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-ghost">إعادة تعيين</a>
                <a href="{{ route('admin.audit-logs.export', array_filter(\Illuminate\Support\Arr::except($filters, ['page']))) }}" class="btn btn-small btn-ghost">
                    <x-admin.icon name="download" :size="14" />
                    <span>تصدير CSV</span>
                </a>
            </div>
        </form>
        @include('admin.partials.filter-chips', ['chips' => $chips])
    </section>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>العمليات المسجلة</h2>
                <p class="panel-sub">إجمالي النتائج: {{ number_format($logs->total()) }} عملية</p>
            </div>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>المشرف</th>
                    <th>الإجراء</th>
                    <th>الكيان</th>
                    <th>التفاصيل</th>
                    <th>التاريخ</th>
                </tr>
                </thead>
                <tbody>
                @forelse($logs as $log)
                    @php
                        $hasPayload = ! empty($log->before) || ! empty($log->after) || ! empty($log->metadata);
                        $before = is_array($log->before) ? $log->before : [];
                        $after = is_array($log->after) ? $log->after : [];
                        $changedKeys = array_values(array_filter(
                            array_unique(array_merge(array_keys($before), array_keys($after))),
                            fn ($key) => ($before[$key] ?? null) !== ($after[$key] ?? null)
                        ));
                        $fmt = fn ($value) => is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
                    @endphp
                    <tr>
                        <td class="num">#{{ $log->id }}</td>
                        <td>{{ $log->admin?->email ?? '—' }}</td>
                        <td><code dir="ltr">{{ $log->action }}</code></td>
                        <td>
                            {{ $log->entity_type ?? '—' }}
                            @if($log->entity_id)
                                <small class="cell-sub" dir="ltr">{{ $log->entity_id }}</small>
                            @endif
                        </td>
                        <td>
                            @if($hasPayload)
                                <details class="audit-details">
                                    <summary>عرض @if($changedKeys !== []) ({{ count($changedKeys) }}) @endif</summary>
                                    <div class="audit-detail-body">
                                        @if($changedKeys !== [])
                                            <div class="table-wrap">
                                                <table class="table diff-table">
                                                    <thead>
                                                    <tr>
                                                        <th>الحقل</th>
                                                        <th>قبل</th>
                                                        <th>بعد</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody>
                                                    @foreach($changedKeys as $key)
                                                        <tr>
                                                            <td><code dir="ltr">{{ $key }}</code></td>
                                                            <td class="diff-old"><span class="diff-value" dir="auto">{{ $fmt($before[$key] ?? null) }}</span></td>
                                                            <td class="diff-new"><span class="diff-value" dir="auto">{{ $fmt($after[$key] ?? null) }}</span></td>
                                                        </tr>
                                                    @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @elseif(! empty($log->before) || ! empty($log->after))
                                            @if(! empty($log->before))
                                                <div><span class="audit-meta-title">قبل:</span><pre dir="ltr">{{ json_encode($log->before, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></div>
                                            @endif
                                            @if(! empty($log->after))
                                                <div><span class="audit-meta-title">بعد:</span><pre dir="ltr">{{ json_encode($log->after, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></div>
                                            @endif
                                        @endif
                                        @if(! empty($log->metadata))
                                            <div>
                                                <span class="audit-meta-title">إضافي:</span>
                                                <pre dir="ltr">{{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                                            </div>
                                        @endif
                                    </div>
                                </details>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="nowrap" dir="ltr">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="history" :size="22" /></span>
                                <strong>لا توجد سجلات.</strong>
                                <span>جرّب تعديل الفلاتر أو إعادة تعيين البحث.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $logs])
    </section>
@endsection
