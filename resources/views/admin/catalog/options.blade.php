@extends('layouts.admin')

@php
    $titles = [
        'colors' => 'الألوان',
        'body_types' => 'أنواع الهيكل',
        'fuel_types' => 'أنواع الوقود',
        'transmissions' => 'ناقل الحركة',
        'listing_conditions' => 'حالة السيارة',
    ];
    $title = $titles[$kind] ?? 'الخيارات';
@endphp

@section('title', 'الكتالوج — '.$title)

@section('content')
    @include('admin.catalog._tabs')

    <section class="panel">
        <header class="panel-head">
            <h2>{{ $title }} ({{ $items->total() }})</h2>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>الاسم (عربي)</th>
                    <th>الاسم (إنجليزي)</th>
                    <th>Slug</th>
                    @if($kind === 'colors')<th>اللون</th>@endif
                    <th>الترتيب</th>
                    <th>نشط</th>
                    <th>الإجراءات</th>
                </tr>
                </thead>
                <tbody>
                @forelse($items as $item)
                    @php
                        $updateUrl = route('admin.catalog.options.update', ['kind' => $kind, 'id' => $item->id]);
                        $toggleUrl = route('admin.catalog.options.toggle', ['kind' => $kind, 'id' => $item->id]);
                        $destroyUrl = route('admin.catalog.options.destroy', ['kind' => $kind, 'id' => $item->id]);
                        $formId = 'opt-form-'.$item->id;
                    @endphp
                    <tr>
                        <td><input type="text" name="name_ar" form="{{ $formId }}" value="{{ $item->name_ar }}" required maxlength="100"></td>
                        <td><input type="text" name="name_en" form="{{ $formId }}" value="{{ $item->name_en }}" maxlength="100" dir="ltr"></td>
                        <td><input type="text" name="slug" form="{{ $formId }}" value="{{ $item->slug }}" maxlength="100" dir="ltr"></td>
                        @if($kind === 'colors')
                            <td>
                                <div class="inline-form">
                                    @if($item->hex_code)
                                        <span style="display:inline-block;width:22px;height:22px;border-radius:6px;border:1px solid var(--border);background:{{ $item->hex_code }};"></span>
                                    @endif
                                    <input type="text" name="hex_code" form="{{ $formId }}" value="{{ $item->hex_code }}" placeholder="#RRGGBB" maxlength="7" dir="ltr" style="width:110px;">
                                </div>
                            </td>
                        @endif
                        <td><input type="number" name="sort_order" form="{{ $formId }}" value="{{ $item->sort_order }}" min="0" max="65535" style="width:80px;"></td>
                        <td>
                            <input type="hidden" name="is_active" value="0" form="{{ $formId }}">
                            <input type="checkbox" name="is_active" value="1" form="{{ $formId }}" @checked($item->is_active)>
                        </td>
                        <td>
                            <div class="inline-actions">
                                <form id="{{ $formId }}" method="POST" action="{{ $updateUrl }}">
                                    @csrf
                                    @method('PUT')
                                </form>
                                <button type="submit" form="{{ $formId }}" class="btn btn-small btn-primary">حفظ</button>
                                <form method="POST" action="{{ $toggleUrl }}" data-confirm="تغيير حالة التفعيل؟">
                                    @csrf
                                    <button type="submit" class="btn btn-small {{ $item->is_active ? 'btn-warning' : 'btn-success' }}">{{ $item->is_active ? 'تعطيل' : 'تنشيط' }}</button>
                                </form>
                                <form method="POST" action="{{ $destroyUrl }}" data-confirm="حذف العنصر نهائياً؟">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-small btn-ghost-danger">حذف</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">لا توجد عناصر.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $items])
    </section>

    <section class="panel">
        <header class="panel-head">
            <h2>إضافة {{ $title }}</h2>
        </header>
        <form method="POST" action="{{ route('admin.catalog.options.store', ['kind' => $kind]) }}" class="form-grid">
            @csrf
            <div class="form-grid-inner">
                <label class="field">
                    <span>الاسم (عربي)</span>
                    <input type="text" name="name_ar" value="{{ old('name_ar') }}" required maxlength="100">
                </label>
                <label class="field">
                    <span>الاسم (إنجليزي)</span>
                    <input type="text" name="name_en" value="{{ old('name_en') }}" maxlength="100" dir="ltr">
                </label>
                <label class="field">
                    <span>Slug (اختياري — يُولَّد تلقائياً)</span>
                    <input type="text" name="slug" value="{{ old('slug') }}" maxlength="100" dir="ltr">
                </label>
                @if($kind === 'colors')
                    <label class="field">
                        <span>اللون (Hex)</span>
                        <input type="text" name="hex_code" value="{{ old('hex_code') }}" placeholder="#RRGGBB" maxlength="7" dir="ltr">
                    </label>
                @endif
                <label class="field">
                    <span>الترتيب</span>
                    <input type="number" name="sort_order" value="{{ old('sort_order', 0) }}" min="0" max="65535">
                </label>
            </div>
            <div class="filter-actions">
                <input type="hidden" name="is_active" value="0">
                <label class="checkbox"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', '1') === '1')> نشط</label>
                <button type="submit" class="btn btn-primary">إضافة</button>
            </div>
        </form>
    </section>
@endsection
