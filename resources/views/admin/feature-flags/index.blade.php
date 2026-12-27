@extends('layouts.admin')

@section('title', 'الميزات')

@section('content')
    <section class="panel">
        <header class="panel-head">
            <h2>مفاتيح الميزات</h2>
        </header>
        <div class="alert alert-warning">
            ميزة قطع الغيار (spare_parts_enabled) خاصة بالمرحلة 2 — غير متاحة حالياً. تفعيلها لا يضيف أي واجهات أو مسارات في المرحلة الحالية.
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>المفتاح</th>
                    <th>الوصف</th>
                    <th>الحالة</th>
                    <th>التحديث</th>
                </tr>
                </thead>
                <tbody>
                @forelse($flags as $flag)
                    <tr>
                        <td dir="ltr"><code>{{ $flag->key }}</code></td>
                        <td>
                            {{ $flag->description ?? '—' }}
                            @if($flag->key === 'spare_parts_enabled')
                                <span class="badge badge-danger">المرحلة 2 — غير متاحة</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge badge-{{ $flag->is_enabled ? 'published' : 'deleted' }}">{{ $flag->is_enabled ? 'مفعّلة' : 'معطّلة' }}</span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.feature-flags.update', $flag->key) }}" class="inline-form">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="is_enabled" value="{{ $flag->is_enabled ? 0 : 1 }}">
                                <button type="submit" class="btn btn-small {{ $flag->is_enabled ? 'btn-warning' : 'btn-success' }}">
                                    {{ $flag->is_enabled ? 'تعطيل' : 'تفعيل' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">لا توجد ميزات.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
