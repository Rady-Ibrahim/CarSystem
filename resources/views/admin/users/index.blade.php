@extends('layouts.admin')

@section('title', 'المستخدمون')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'المستخدمون']]" />
@endsection

@section('content')
    @php
        $chips = [];
        if (($filters['q'] ?? '') !== '') {
            $chips[] = ['label' => 'بحث: '.$filters['q'], 'url' => route('admin.users.index', array_filter(['status' => $filters['status'] ?? null], fn ($value) => $value !== null && $value !== ''))];
        }
        if (! empty($filters['status'])) {
            $statusLabels = ['active' => 'نشط', 'suspended' => 'معلّق', 'deleted' => 'محذوف'];
            $chips[] = ['label' => 'الحالة: '.($statusLabels[$filters['status']] ?? $filters['status']), 'url' => route('admin.users.index', array_filter(['q' => $filters['q'] ?? null], fn ($value) => $value !== null && $value !== ''))];
        }
    @endphp

    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="users" :size="14" /> إدارة المجتمع</span>
            <h2 class="page-title">المستخدمون</h2>
            <p class="page-subtitle">ابحث عن المستخدمين بالهاتف أو الاسم أو المعرّف، وتابع حالتهم وإعلاناتهم.</p>
        </div>
    </div>

    <section class="panel">
        <form method="GET" action="{{ route('admin.users.index') }}" class="filters">
            <div class="filters-grid">
                <label class="field">
                    <span>بحث (هاتف / اسم / معرّف)</span>
                    <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="01xxxxxxxxx أو اسم أو ULID">
                </label>
                <label class="field">
                    <span>الحالة</span>
                    <select name="status">
                        <option value="">الكل</option>
                        <option value="active" @selected(($filters['status'] ?? '') === 'active')>نشط</option>
                        <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>معلّق</option>
                        <option value="deleted" @selected(($filters['status'] ?? '') === 'deleted')>محذوف</option>
                    </select>
                </label>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">
                    <x-admin.icon name="search" :size="16" />
                    <span>بحث</span>
                </button>
                <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">إعادة تعيين</a>
            </div>
        </form>
        @include('admin.partials.filter-chips', ['chips' => $chips])
    </section>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>قائمة المستخدمين</h2>
                <p class="panel-sub">إجمالي النتائج: {{ number_format($users->total()) }} مستخدم</p>
            </div>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>الاسم</th>
                    <th>الهاتف</th>
                    <th>المعرّف</th>
                    <th>الحالة</th>
                    <th>الإعلانات</th>
                    <th>المفضلة</th>
                    <th>تاريخ التسجيل</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse($users as $user)
                    @php
                        $phone = $user->phone;
                        $shownPhone = $isSuperAdmin
                            ? ($phone ?? '—')
                            : ($phone ? substr($phone, 0, 5).'****'.substr($phone, -2) : '—');
                        $userBadge = match($user->status->value) {
                            'active' => $user->trashed() ? 'deleted' : 'published',
                            'suspended' => 'suspended',
                            default => 'deleted',
                        };
                        $userStatusLabel = $user->status->value === 'active' ? ($user->trashed() ? 'محذوف' : 'نشط') : ($user->status->value === 'suspended' ? 'معلّق' : 'محذوف');
                    @endphp
                    <tr>
                        <td>
                            <div class="thumb-cell">
                                <span class="thumb-placeholder"><x-admin.icon name="user" :size="20" /></span>
                                <div class="thumb-info">
                                    <span class="cell-title">{{ $user->name ?? '—' }}</span>
                                    <small class="cell-sub" dir="ltr">{{ $user->public_id }}</small>
                                </div>
                            </div>
                        </td>
                        <td dir="ltr">{{ $shownPhone }}</td>
                        <td dir="ltr"><small>{{ $user->public_id }}</small></td>
                        <td><span class="badge badge-{{ $userBadge }}">{{ $userStatusLabel }}</span></td>
                        <td class="num">{{ $user->listings_count }}</td>
                        <td class="num">{{ $user->favourites_count }}</td>
                        <td class="nowrap" dir="ltr">{{ $user->created_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            <a href="{{ route('admin.users.show', $user->id) }}" class="btn btn-small btn-ghost">
                                <x-admin.icon name="eye" :size="14" />
                                <span>عرض</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="users" :size="22" /></span>
                                <strong>لا يوجد مستخدمون.</strong>
                                <span>جرّب تعديل البحث أو إعادة تعيين الفلاتر.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $users])
    </section>
@endsection
