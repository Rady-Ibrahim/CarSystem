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

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'الكتالوج'], ['label' => $title]]" />
@endsection

@section('content')
    @include('admin.catalog._tabs')

    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="database" :size="14" /> الكتالوج</span>
            <h2 class="page-title">{{ $title }}</h2>
            <p class="page-subtitle">أدر عناصر الكتالوج المستخدمة في الإعلانات والبحث والفلاتر.</p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-primary" data-modal-open="create-catalog-modal">
                <x-admin.icon name="plus" :size="16" />
                <span>إضافة {{ $title }}</span>
            </button>
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>{{ $title }} ({{ $items->total() }})</h2>
                <p class="panel-sub">اضغط تعديل لتحديث بيانات العنصر في نافذة منبثقة.</p>
            </div>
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
                        $editModalId = 'edit-catalog-'.$type.'-'.$item->id;
                        $aliases = is_array($item->aliases) ? $item->aliases : [];
                    @endphp
                    <tr>
                        @if($type === 'areas')
                            <td>{{ $item->governorate?->name_ar ?? '—' }}</td>
                        @endif
                        @if($type === 'models')
                            <td>{{ $item->brand?->name_ar ?? '—' }}</td>
                        @endif
                        @if($type === 'brands')
                            <td>
                                @if($item->logo_path)
                                    <img class="brand-logo" src="{{ asset('storage/'.ltrim($item->logo_path, '/')) }}" alt="{{ $item->name_ar }}" loading="lazy">
                                @else
                                    <span class="thumb-placeholder"><x-admin.icon name="building" :size="19" /></span>
                                @endif
                            </td>
                        @endif
                        <td><span class="cell-title">{{ $item->name_ar }}</span></td>
                        <td dir="ltr">{{ $item->name_en ?: '—' }}</td>
                        @if(in_array($type, ['governorates', 'brands', 'models'], true))
                            <td dir="ltr"><code>{{ $item->slug }}</code></td>
                        @endif
                        @if($type === 'brands')
                            <td>
                                @if($aliases !== [])
                                    {{ implode('، ', array_slice($aliases, 0, 3)) }}
                                    @if(count($aliases) > 3)
                                        <small class="cell-sub">+{{ count($aliases) - 3 }} أسماء أخرى</small>
                                    @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        @endif
                        @if($type === 'models')
                            <td class="nowrap">
                                @if($item->year_start !== null || $item->year_end !== null)
                                    {{ $item->year_start ?? '—' }} — {{ $item->year_end ?? '—' }}
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        @endif
                        @if($type === 'brands')
                            <td>
                                @if($item->is_popular)
                                    <span class="badge badge-success">شائع</span>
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
                                <form method="POST" action="{{ $toggleUrl }}" data-confirm="تغيير حالة التفعيل؟" data-confirm-title="تغيير حالة التفعيل" data-confirm-button="تأكيد" data-confirm-tone="warning">
                                    @csrf
                                    <button type="submit" class="btn btn-small {{ $item->is_active ? 'btn-warning' : 'btn-success' }}">
                                        <x-admin.icon :name="$item->is_active ? 'ban' : 'check'" :size="14" />
                                        <span>{{ $item->is_active ? 'تعطيل' : 'تنشيط' }}</span>
                                    </button>
                                </form>
                                <form method="POST" action="{{ $destroyUrl }}" data-confirm="حذف العنصر نهائياً؟" data-confirm-title="حذف العنصر" data-confirm-button="حذف">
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
                        <td colspan="12" class="empty">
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

    <dialog id="create-catalog-modal" class="modal" @if($errors->any() && old('_method') !== 'PUT') data-auto-open @endif>
        <div class="modal-card modal-card-lg">
            <div class="modal-head">
                <div class="modal-head-main">
                    <span class="modal-icon"><x-admin.icon name="plus" :size="20" /></span>
                    <div>
                        <h2 class="modal-title">إضافة {{ $title }}</h2>
                        <p class="modal-subtitle">أدخل بيانات العنصر الجديد ثم احفظه.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
            </div>
            <form method="POST" action="{{ route('admin.catalog.store', ['type' => $type]) }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="form-grid-inner">
                        @include('admin.catalog.partials.fields', ['type' => $type, 'item' => null, 'governorates' => $governorates, 'brands' => $brands])
                    </div>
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
        <dialog id="edit-catalog-{{ $type }}-{{ $item->id }}" class="modal">
            <div class="modal-card modal-card-lg">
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
                <form method="POST" action="{{ route('admin.catalog.update', ['type' => $type, 'id' => $item->id]) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="form-grid-inner">
                            @include('admin.catalog.partials.fields', ['type' => $type, 'item' => $item, 'governorates' => $governorates, 'brands' => $brands])
                        </div>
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
