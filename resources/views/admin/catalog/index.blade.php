@extends('layouts.admin')

@php
    $titles = [
        'governorates' => 'المحافظات',
        'areas' => 'المناطق',
        'brands' => 'الماركات',
        'models' => 'الموديلات',
    ];
    $title = $titles[$type] ?? 'الكتالوج';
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
                    @if($type === 'areas')<th>المحافظة</th>@endif
                    @if($type === 'models')<th>الماركة</th>@endif
                    @if($type === 'brands')<th>الشعار</th>@endif
                    <th>الاسم (عربي)</th>
                    <th>الاسم (إنجليزي)</th>
                    @if(in_array($type, ['governorates', 'brands', 'models'], true))<th>Slug</th>@endif
                    @if($type === 'brands')<th>الأسماء البديلة</th>@endif
                    @if($type === 'models')<th>سنوات الموديل</th>@endif
                    @if($type === 'brands')<th>شائع</th>@endif
                    <th>الترتيب</th>
                    <th>نشط</th>
                    <th>الإجراءات</th>
                </tr>
                </thead>
                <tbody>
                @forelse($items as $item)
                    @php
                        $updateUrl = route('admin.catalog.update', ['type' => $type, 'id' => $item->id]);
                        $toggleUrl = route('admin.catalog.toggle', ['type' => $type, 'id' => $item->id]);
                        $destroyUrl = route('admin.catalog.destroy', ['type' => $type, 'id' => $item->id]);
                        $formId = 'cat-form-'.$item->id;
                    @endphp
                    <tr>
                        @if($type === 'areas')
                            <td>
                                <select name="governorate_id" form="{{ $formId }}" required>
                                    @foreach($governorates as $gov)
                                        <option value="{{ $gov->id }}" @selected((int) $item->governorate_id === $gov->id)>{{ $gov->name_ar }}</option>
                                    @endforeach
                                </select>
                            </td>
                        @endif
                        @if($type === 'models')
                            <td>
                                <select name="brand_id" form="{{ $formId }}" required>
                                    @foreach($brands as $brand)
                                        <option value="{{ $brand->id }}" @selected((int) $item->brand_id === $brand->id)>{{ $brand->name_ar }}</option>
                                    @endforeach
                                </select>
                            </td>
                        @endif
                        @if($type === 'brands')
                            <td>
                                @if($item->logo_path)
                                    <img src="{{ asset('storage/'.ltrim($item->logo_path, '/')) }}" alt="{{ $item->name_ar }}" style="height:40px;max-width:80px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;">
                                @else
                                    <span class="muted">—</span>
                                @endif
                                <input type="file" name="logo" form="{{ $formId }}" accept="image/jpeg,image/png,image/webp" style="margin-top:4px;max-width:160px;">
                                @if($item->logo_path)
                                    <label class="checkbox"><input type="checkbox" name="remove_logo" value="1" form="{{ $formId }}"> إزالة الشعار</label>
                                @endif
                            </td>
                        @endif
                        <td><input type="text" name="name_ar" form="{{ $formId }}" value="{{ $item->name_ar }}" required maxlength="120"></td>
                        <td><input type="text" name="name_en" form="{{ $formId }}" value="{{ $item->name_en }}" maxlength="120" dir="ltr"></td>
                        @if(in_array($type, ['governorates', 'brands', 'models'], true))
                            <td><input type="text" name="slug" form="{{ $formId }}" value="{{ $item->slug }}" maxlength="160" dir="ltr"></td>
                        @endif
                        @if($type === 'brands')
                            <td><textarea name="aliases" form="{{ $formId }}" rows="2" placeholder="سطر لكل اسم">{{ implode("\n", $item->aliases ?? []) }}</textarea></td>
                        @endif
                        @if($type === 'models')
                            <td>
                                <div class="inline-form">
                                    <input type="number" name="year_start" form="{{ $formId }}" value="{{ $item->year_start }}" min="1900" max="2100" placeholder="من" style="width:90px;">
                                    <input type="number" name="year_end" form="{{ $formId }}" value="{{ $item->year_end }}" min="1900" max="2100" placeholder="إلى" style="width:90px;">
                                </div>
                            </td>
                        @endif
                        @if($type === 'brands')
                            <td>
                                <input type="hidden" name="is_popular" value="0" form="{{ $formId }}">
                                <input type="checkbox" name="is_popular" value="1" form="{{ $formId }}" @checked($item->is_popular)>
                            </td>
                        @endif
                        <td><input type="number" name="sort_order" form="{{ $formId }}" value="{{ $item->sort_order }}" min="0" max="65535" style="width:80px;"></td>
                        <td>
                            <input type="hidden" name="is_active" value="0" form="{{ $formId }}">
                            <input type="checkbox" name="is_active" value="1" form="{{ $formId }}" @checked($item->is_active)>
                        </td>
                        <td>
                            <div class="inline-actions">
                                <form id="{{ $formId }}" method="POST" action="{{ $updateUrl }}" enctype="multipart/form-data">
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
                    <tr><td colspan="12" class="empty">لا توجد عناصر.</td></tr>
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
        <form method="POST" action="{{ route('admin.catalog.store', ['type' => $type]) }}" enctype="multipart/form-data" class="form-grid">
            @csrf
            <div class="form-grid-inner">
                @if($type === 'areas')
                    <label class="field">
                        <span>المحافظة</span>
                        <select name="governorate_id" required>
                            @foreach($governorates as $gov)
                                <option value="{{ $gov->id }}" @selected((string) old('governorate_id') === (string) $gov->id)>{{ $gov->name_ar }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if($type === 'models')
                    <label class="field">
                        <span>الماركة</span>
                        <select name="brand_id" required>
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}" @selected((string) old('brand_id') === (string) $brand->id)>{{ $brand->name_ar }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label class="field">
                    <span>الاسم (عربي)</span>
                    <input type="text" name="name_ar" value="{{ old('name_ar') }}" required maxlength="120">
                </label>
                <label class="field">
                    <span>الاسم (إنجليزي)</span>
                    <input type="text" name="name_en" value="{{ old('name_en') }}" maxlength="120" dir="ltr">
                </label>
                @if(in_array($type, ['governorates', 'brands', 'models'], true))
                    <label class="field">
                        <span>Slug (اختياري — يُولَّد تلقائياً)</span>
                        <input type="text" name="slug" value="{{ old('slug') }}" maxlength="160" dir="ltr">
                    </label>
                @endif
                @if($type === 'brands')
                    <label class="field">
                        <span>الأسماء البديلة (سطر لكل اسم)</span>
                        <textarea name="aliases" rows="2">{{ old('aliases') }}</textarea>
                    </label>
                    <label class="field">
                        <span>شعار الماركة (JPG/PNG/WebP بحد 2MB)</span>
                        <input type="file" name="logo" accept="image/jpeg,image/png,image/webp">
                    </label>
                @endif
                @if($type === 'models')
                    <label class="field">
                        <span>سنة البداية</span>
                        <input type="number" name="year_start" value="{{ old('year_start') }}" min="1900" max="2100">
                    </label>
                    <label class="field">
                        <span>سنة النهاية</span>
                        <input type="number" name="year_end" value="{{ old('year_end') }}" min="1900" max="2100">
                    </label>
                    <label class="field">
                        <span>الأسماء البديلة (سطر لكل اسم)</span>
                        <textarea name="aliases" rows="2">{{ old('aliases') }}</textarea>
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
                @if($type === 'brands')
                    <input type="hidden" name="is_popular" value="0">
                    <label class="checkbox"><input type="checkbox" name="is_popular" value="1" @checked(old('is_popular') === '1')> ماركة شائعة</label>
                @endif
                <button type="submit" class="btn btn-primary">إضافة</button>
            </div>
        </form>
    </section>
@endsection
