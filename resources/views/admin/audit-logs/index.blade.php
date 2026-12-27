@extends('layouts.admin')

@section('title', 'سجل التدقيق')

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="filters">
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
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">تصفية</button>
                <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-ghost">إعادة تعيين</a>
                <a href="{{ route('admin.audit-logs.export', array_filter(\Illuminate\Support\Arr::except($filters, ['page']))) }}" class="btn btn-small">تصدير CSV</a>
            </div>
        </form>
    </section>

    <section class="panel">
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
                        <td>{{ $log->id }}</td>
                        <td>{{ $log->admin?->email ?? '—' }}</td>
                        <td><code dir="ltr">{{ $log->action }}</code></td>
                        <td>
                            {{ $log->entity_type ?? '—' }}
                            @if($log->entity_id) <small class="muted" dir="ltr">{{ $log->entity_id }}</small> @endif
                        </td>
                        <td>
                            @if($hasPayload)
                                <details>
                                    <summary>عرض</summary>
                                    @if($changedKeys !== [])
                                        <div class="table-wrap">
                                            <table class="table">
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
                                                        <td dir="auto">{{ $fmt($before[$key] ?? null) }}</td>
                                                        <td dir="auto">{{ $fmt($after[$key] ?? null) }}</td>
                                                    </tr>
                                                @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @elseif(! empty($log->before) || ! empty($log->after))
                                        @if(! empty($log->before))<div><strong>قبل:</strong><pre dir="ltr">{{ json_encode($log->before, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></div>@endif
                                        @if(! empty($log->after))<div><strong>بعد:</strong><pre dir="ltr">{{ json_encode($log->after, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></div>@endif
                                    @endif
                                    @if(! empty($log->metadata))<div><strong>إضافي:</strong><pre dir="ltr">{{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></div>@endif
                                </details>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="nowrap" dir="ltr">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">لا توجد سجلات.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $logs])
    </section>
@endsection
