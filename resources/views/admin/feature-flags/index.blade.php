@extends('layouts.admin')

@section('title', 'الميزات')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'مفاتيح الميزات']]" />
@endsection

@section('content')
    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="toggle" :size="14" /> الإشراف الأعلى</span>
            <h2 class="page-title">مفاتيح الميزات</h2>
            <p class="page-subtitle">تحكم في تفعيل الميزات العامة للمنصة. يتم تحديث الحالة فوراً مع تفريغ الذاكرة المؤقتة.</p>
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>مفاتيح الميزات</h2>
            </div>
        </header>

        <div class="alert alert-warning" style="margin-bottom:16px;">
            <span class="alert-icon"><x-admin.icon name="info" :size="19" /></span>
            <div class="alert-body">ميزة قطع الغيار (spare_parts_enabled) خاصة بالمرحلة 2 — غير متاحة حالياً. تفعيلها لا يضيف أي واجهات أو مسارات في المرحلة الحالية.</div>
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
                                <span class="badge badge-danger" style="margin-inline-start:6px;">المرحلة 2 — غير متاحة</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge badge-{{ $flag->is_enabled ? 'published' : 'deleted' }}">{{ $flag->is_enabled ? 'مفعّلة' : 'معطّلة' }}</span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.feature-flags.update', $flag->key) }}" class="inline-form" data-confirm="سيتم {{ $flag->is_enabled ? 'تعطيل' : 'تفعيل' }} الميزة «{{ $flag->key }}». متابعة؟" data-confirm-title="{{ $flag->is_enabled ? 'تعطيل الميزة' : 'تفعيل الميزة' }}" data-confirm-button="{{ $flag->is_enabled ? 'تعطيل' : 'تفعيل' }}" data-confirm-tone="{{ $flag->is_enabled ? 'warning' : 'primary' }}">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="is_enabled" value="{{ $flag->is_enabled ? 0 : 1 }}">
                                <button type="submit" class="btn btn-small {{ $flag->is_enabled ? 'btn-warning' : 'btn-success' }}">
                                    <x-admin.icon :name="$flag->is_enabled ? 'ban' : 'check'" :size="14" />
                                    <span>{{ $flag->is_enabled ? 'تعطيل' : 'تفعيل' }}</span>
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="toggle" :size="22" /></span>
                                <strong>لا توجد ميزات.</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
