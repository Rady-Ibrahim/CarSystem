@php
    $item = $item ?? null;
    $isEdit = $item !== null;
    $value = function (string $key, $default = null) use ($isEdit, $item) {
        return $isEdit ? $item->{$key} : old($key, $default);
    };
    $activeChecked = $isEdit ? (bool) $item->is_active : old('is_active', '1') === '1';
@endphp

<label class="field">
    <span>الاسم (عربي)</span>
    <input type="text" name="name_ar" value="{{ $value('name_ar') }}" required maxlength="100">
</label>

<label class="field">
    <span>الاسم (إنجليزي)</span>
    <input type="text" name="name_en" value="{{ $value('name_en') }}" maxlength="100" dir="ltr">
</label>

<label class="field">
    <span>Slug {{ $isEdit ? '' : '(اختياري — يُولَّد تلقائياً)' }}</span>
    <input type="text" name="slug" value="{{ $value('slug') }}" maxlength="100" dir="ltr">
    <small>يُستخدم في الروابط والبحث، ويُولَّد تلقائياً عند تركه فارغاً.</small>
</label>

@if($kind === 'colors')
    <label class="field">
        <span>اللون (Hex)</span>
        @if($isEdit && $item->hex_code)
            <span style="display:flex; align-items:center; gap:8px; margin-bottom:4px;">
                <span class="color-swatch" style="background: {{ $item->hex_code }};"></span>
                <span class="muted" dir="ltr">{{ $item->hex_code }}</span>
            </span>
        @endif
        <input type="text" name="hex_code" value="{{ $value('hex_code') }}" placeholder="#RRGGBB" maxlength="7" dir="ltr">
    </label>
@endif

<label class="field">
    <span>الترتيب</span>
    <input type="number" name="sort_order" value="{{ $value('sort_order', 0) }}" min="0" max="65535">
</label>

<div class="field">
    <span>الحالة</span>
    <input type="hidden" name="is_active" value="0">
    <label class="checkbox filter-check">
        <input type="checkbox" name="is_active" value="1" @checked($activeChecked)>
        <span>نشط</span>
    </label>
</div>
