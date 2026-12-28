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

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'الكتالوج'], ['label' => 'الخيارات'], ['label' => $title]]" />
@endsection

@section('content')
    @include('admin.catalog._tabs')

    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="database" :size="14" /> الكتالوج</span>
            <h2 class="page-title">{{ $title }}</h2>
            <p class="page-subtitle">أدر خيارات الكتالوج المستخدمة في خصائص الإعلانات والفلاتر.</p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-primary" data-modal-open="create-option-modal">
                <x-admin.icon name="plus" :size="16" />
                <span>إضافة {{ $title }}</span>
            </button>
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>{{ $title }} ({{ $items->total() }})</h2>
                <p class="panel-sub">اضغط تعديل لتحديث بيانات الخيار في نافذة منبثقة.</p>
            </div>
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
                        $editModalId = 'edit-option-'.$kind.'-'.$item->id;
                    @endphp
                    <tr>
                        <td><span class="cell-title">{{ $item->name_ar }}</span></td>
                        <td dir="ltr">{{ $item->name_en ?: '—' }}</td>
                        <td dir="ltr"><code>{{ $item->slug }}</code></td>
                        @if($kind === 'colors')
                            <td>
                                @if($item->hex_code)
                                    <div class="inline-actions">
                                        <span class="color-swatch" style="background: {{ $item->hex_code }};"></span>
                                        <code dir="ltr">{{ $item->hex_code }}</code>
                                    </div>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        @endif
                        <td class="num">{{ $item->sort_order }}</td>
                        <td>
                            <span class="badge badge-{{ $item->is_active ? 'published' : 'neutral' }}">{{ $item->is_active ? 'نشط' : 'معطّل' }}</span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button type="button" class="btn btn-small btn-ghost" data-modal-open="{{ $editModalId }}">
                                    <x-admin.icon name="edit" :size="14" />
                                    <span>تعديل</span>
                                </button>
                                <form method="POST" action="{{ route('admin.catalog.options.toggle', ['kind' => $kind, 'id' => $item->id]) }}" data-confirm="تغيير حالة التفعيل؟" data-confirm-title="تغيير حالة التفعيل" data-confirm-button="تأكيد" data-confirm-tone="warning">
                                    @csrf
                                    <button type="submit" class="btn btn-small {{ $item->is_active ? 'btn-warning' : 'btn-success' }}">
                                        <x-admin.icon :name="$item->is_active ? 'ban' : 'check'" :size="14" />
                                        <span>{{ $item->is_active ? 'تعطيل' : 'تنشيط' }}</span>
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.catalog.options.destroy', ['kind' => $kind, 'id' => $item->id]) }}" data-confirm="حذف العنصر نهائياً؟" data-confirm-title="حذف العنصر" data-confirm-button="حذف">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-small btn-ghost-danger">
                                        <x-admin.icon name="trash" :size="14" />
                                        <span>حذف</span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="database" :size="22" /></span>
                                <strong>لا توجد عناصر.</strong>
                                <span>أضف أول عنصر إلى {{ $title }}.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $items])
    </section>

    <dialog id="create-option-modal" class="modal" @if($errors->any() && old('_method') !== 'PUT') data-auto-open @endif>
        <div class="modal-card">
            <div class="modal-head">
                <div class="modal-head-main">
                    <span class="modal-icon"><x-admin.icon name="plus" :size="20" /></span>
                    <div>
                        <h2 class="modal-title">إضافة {{ $title }}</h2>
                        <p class="modal-subtitle">أدخل بيانات الخيار الجديد ثم احفظه.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
            </div>
            <form method="POST" action="{{ route('admin.catalog.options.store', ['kind' => $kind]) }}">
                @csrf
                <div class="modal-body">
                    @include('admin.catalog.partials.option-fields', ['kind' => $kind, 'item' => null])
                </div>
                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary">
                        <x-admin.icon name="plus" :size="16" />
                        <span>إضافة</span>
                    </button>
                </div>
            </form>
        </div>
    </dialog>

    @foreach($items as $item)
        <dialog id="edit-option-{{ $kind }}-{{ $item->id }}" class="modal">
            <div class="modal-card">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon"><x-admin.icon name="edit" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">تعديل {{ $title }}</h2>
                            <p class="modal-subtitle">{{ $item->name_ar }}</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.catalog.options.update', ['kind' => $kind, 'id' => $item->id]) }}">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        @include('admin.catalog.partials.option-fields', ['kind' => $kind, 'item' => $item])
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-primary">
                            <x-admin.icon name="check" :size="16" />
                            <span>حفظ التعديلات</span>
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @endforeach
@endsection
