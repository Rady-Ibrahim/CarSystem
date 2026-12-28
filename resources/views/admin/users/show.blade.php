@extends('layouts.admin')

@section('title', 'ملف المستخدم')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'المستخدمون', 'url' => route('admin.users.index')], ['label' => 'ملف المستخدم']]" />
@endsection

@section('content')
    <div class="page-head">
        <div class="page-head-main">
            <a href="{{ route('admin.users.index') }}" class="btn btn-ghost btn-small">
                <x-admin.icon name="arrow-right" :size="15" />
                <span>رجوع إلى المستخدمين</span>
            </a>
        </div>
    </div>

    <div class="grid-2">
        <section class="panel">
            <header class="panel-head">
                <div class="panel-head-main">
                    <div class="user-chip" style="padding:0;">
                        <span class="avatar avatar-lg" aria-hidden="true">{{ mb_substr($user->name ?? 'م', 0, 1) }}</span>
                        <span class="user-meta">
                            <h2 class="page-title">{{ $user->name ?? 'بدون اسم' }}</h2>
                            <small>ملف المستخدم</small>
                        </span>
                    </div>
                </div>
                <div class="panel-head-actions">
                    <span class="badge badge-{{ $user->status->value === 'active' && ! $user->trashed() ? 'published' : ($user->status->value === 'suspended' ? 'suspended' : 'deleted') }}">
                        {{ $user->status->value === 'active' ? ($user->trashed() ? 'محذوف' : 'نشط') : ($user->status->value === 'suspended' ? 'معلّق' : 'محذوف') }}
                    </span>
                </div>
            </header>
            <dl class="details details-wide">
                <dt>المعرّف</dt><dd dir="ltr">{{ $user->public_id }}</dd>
                <dt>الهاتف</dt>
                <dd dir="ltr">
                    @if($isSuperAdmin)
                        {{ $user->phone ?? '—' }}
                    @else
                        {{ $user->phone ? substr($user->phone, 0, 5).'****'.substr($user->phone, -2) : '—' }}
                    @endif
                </dd>
                <dt>تاريخ توثيق الهاتف</dt><dd dir="ltr">{{ $user->phone_verified_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>تاريخ التسجيل</dt><dd dir="ltr">{{ $user->created_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>آخر نشاط</dt><dd dir="ltr">{{ $user->last_active_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>تاريخ الحذف</dt><dd dir="ltr">{{ $user->deleted_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>تاريخ إخفاء الهوية</dt><dd dir="ltr">{{ $user->anonymized_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                <dt>عدد الإعلانات</dt><dd>{{ $user->listings_count }}</dd>
                <dt>عدد المفضلة</dt><dd>{{ $user->favourites_count }}</dd>
            </dl>
            @unless($isSuperAdmin)
                <p class="action-note" style="margin-top:14px;">الهاتف الكامل متاح للمشرف العام فقط، وعرضه يُسجّل في سجل التدقيق.</p>
            @endunless
        </section>

        <section class="panel">
            <header class="panel-head">
                <div class="panel-head-main">
                    <h2>الإجراءات</h2>
                    <p class="panel-sub">إدارة حالة الحساب والوصول إلى المنصة.</p>
                </div>
            </header>
            <div class="action-stack">
                @if(! $user->trashed() && $user->status->value !== 'deleted')
                    @if($user->status->value === 'active')
                        <form method="POST" action="{{ route('admin.users.suspend', $user->id) }}" class="action-form" data-confirm="سيتم تعليق حساب المستخدم ومنعه من الوصول. متابعة؟" data-confirm-title="تعليق الحساب" data-confirm-button="تعليق الحساب" data-confirm-tone="warning">
                            @csrf
                            <p class="modal-text">سيتم منع المستخدم من تسجيل الدخول باستخدام حسابه الحالي.</p>
                            <button type="submit" class="btn btn-warning">
                                <x-admin.icon name="ban" :size="16" />
                                <span>تعليق الحساب</span>
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.users.reactivate', $user->id) }}" class="action-form">
                            @csrf
                            <p class="modal-text">سيتمكن المستخدم من الوصول إلى حسابه مرة أخرى بعد إعادة التنشيط.</p>
                            <button type="submit" class="btn btn-success">
                                <x-admin.icon name="check-circle" :size="16" />
                                <span>إعادة تنشيط الحساب</span>
                            </button>
                        </form>
                    @endif
                @else
                    <p class="action-note">لا توجد إجراءات متاحة لهذا الحساب (محذوف/مُخفى الهوية).</p>
                @endif
            </div>
        </section>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>إعلانات المستخدم ({{ $listings->count() }})</h2>
                <p class="panel-sub">أحدث الإعلانات المرتبطة بهذا الحساب.</p>
            </div>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>{{ __('admin.listings.title_col') }}</th>
                    <th>{{ __('admin.listings.vehicle') }}</th>
                    <th>{{ __('admin.listings.price') }}</th>
                    <th>{{ __('admin.listings.status') }}</th>
                    <th>تاريخ الإنشاء</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse($listings as $listing)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('admin.listings.show', $listing->public_id) }}">{{ \Illuminate\Support\Str::limit($listing->title ?? 'بدون عنوان', 45) }}</a>
                            <small class="cell-sub" dir="ltr">{{ $listing->public_id }}</small>
                        </td>
                        <td>{{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}</td>
                        <td class="nowrap">{{ number_format((float) $listing->price) }} <small class="muted">جنيه</small></td>
                        <td><span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span></td>
                        <td class="nowrap" dir="ltr">{{ $listing->created_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            <a href="{{ route('admin.listings.show', $listing->public_id) }}" class="btn btn-small btn-ghost">
                                <x-admin.icon name="eye" :size="14" />
                                <span>عرض</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="car" :size="22" /></span>
                                <strong>لا توجد إعلانات.</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
