@php
    $item = $item ?? null;
    $isEdit = $item !== null;
    $value = function (string $key, $default = null) use ($isEdit, $item) {
        return $isEdit ? $item->{$key} : old($key, $default);
    };
    $aliasesValue = $isEdit ? implode("\n", $item->aliases ?? []) : old('aliases');
    $activeChecked = $isEdit ? (bool) $item->is_active : old('is_active', '1') === '1';
    $popularChecked = $isEdit ? (bool) $item->is_popular : old('is_popular') === '1';
@endphp

@if($type === 'areas')
    <label class="field">
        <span>المحافظة</span>
        <select name="governorate_id" required>
            @foreach($governorates as $gov)
                <option value="{{ $gov->id }}" @selected((string) $value('governorate_id') === (string) $gov->id)>{{ $gov->name_ar }}</option>
            @endforeach
        </select>
    </label>
@endif

@if($type === 'models')
    <label class="field">
        <span>الماركة</span>
        <select name="brand_id" required>
            @foreach($brands as $brand)
                <option value="{{ $brand->id }}" @selected((string) $value('brand_id') === (string) $brand->id)>{{ $brand->name_ar }}</option>
            @endforeach
        </select>
    </label>
@endif

<label class="field">
    <span>الاسم (عربي)</span>
    <input type="text" name="name_ar" value="{{ $value('name_ar') }}" required maxlength="120">
</label>

<label class="field">
    <span>الاسم (إنجليزي)</span>
    <input type="text" name="name_en" value="{{ $value('name_en') }}" maxlength="120" dir="ltr">
</label>

@if(in_array($type, ['governorates', 'brands', 'models'], true))
    <label class="field">
        <span>Slug {{ $isEdit ? '' : '(اختياري — يُولَّد تلقائياً)' }}</span>
        <input type="text" name="slug" value="{{ $value('slug') }}" maxlength="160" dir="ltr">
        <small>يُستخدم في الروابط والبحث، ويُولَّد تلقائياً عند تركه فارغاً.</small>
    </label>
@endif

@if($type === 'brands')
    <label class="field">
        <span>الأسماء البديلة (سطر لكل اسم)</span>
        <textarea name="aliases" rows="3" placeholder="اكتب كل اسم بديل في سطر مستقل">{{ $aliasesValue }}</textarea>
    </label>
    <label class="field">
        <span>شعار الماركة (JPG/PNG/WebP بحد 2MB)</span>
        @if($isEdit && $item->logo_path)
            <span style="display:flex; align-items:center; gap:10px; margin-bottom:4px;">
                <img class="brand-logo" src="{{ asset('storage/'.ltrim($item->logo_path, '/')) }}" alt="{{ $item->name_ar }}">
                <span class="muted">الشعار الحالي</span>
            </span>
        @endif
        <input type="file" name="logo" accept="image/jpeg,image/png,image/webp">
        @if($isEdit && $item->logo_path)
            <label class="checkbox" style="margin-top:4px;">
                <input type="checkbox" name="remove_logo" value="1">
                <span>إزالة الشعار الحالي</span>
            </label>
        @endif
    </label>
@endif

@if($type === 'models')
    <label class="field">
        <span>سنة البداية</span>
        <input type="number" name="year_start" value="{{ $value('year_start') }}" min="1900" max="2100" placeholder="مثال: 2015">
    </label>
    <label class="field">
        <span>سنة النهاية</span>
        <input type="number" name="year_end" value="{{ $value('year_end') }}" min="1900" max="2100" placeholder="مثال: 2024">
    </label>
    <label class="field" style="grid-column: 1 / -1;">
        <span>الأسماء البديلة (سطر لكل اسم)</span>
        <textarea name="aliases" rows="3" placeholder="اكتب كل اسم بديل في سطر مستقل">{{ $aliasesValue }}</textarea>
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

@if($type === 'brands')
    <div class="field">
        <span>الظهور</span>
        <input type="hidden" name="is_popular" value="0">
        <label class="checkbox filter-check">
            <input type="checkbox" name="is_popular" value="1" @checked($popularChecked)>
            <span>ماركة شائعة</span>
        </label>
    </div>
@endif
