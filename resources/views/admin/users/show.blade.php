@extends('layouts.admin')

@section('title', 'ملف المستخدم')

@section('content')
    <div class="page-head">
        <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">رجوع إلى المستخدمين</a>
    </div>

    <div class="grid-2">
        <section class="panel">
            <header class="panel-head">
                <h2>{{ $user->name ?? 'بدون اسم' }}</h2>
                <span class="badge badge-{{ $user->status->value === 'active' && ! $user->trashed() ? 'published' : ($user->status->value === 'suspended' ? 'suspended' : 'deleted') }}">
                    {{ $user->status->value === 'active' ? ($user->trashed() ? 'محذوف' : 'نشط') : ($user->status->value === 'suspended' ? 'معلّق' : 'محذوف') }}
                </span>
            </header>
            <dl class="details">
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
                <p class="muted">الهاتف الكامل متاح للمشرف العام فقط، وعرضه يُسجّل في سجل التدقيق.</p>
            @endunless
        </section>

        <section class="panel">
            <header class="panel-head">
                <h2>الإجراءات</h2>
            </header>
            <div class="action-stack">
                @if(! $user->trashed() && $user->status->value !== 'deleted')
                    @if($user->status->value === 'active')
                        <form method="POST" action="{{ route('admin.users.suspend', $user->id) }}" class="action-form" data-confirm="سيتم تعليق حساب المستخدم ومنعه من الوصول. متابعة؟">
                            @csrf
                            <button type="submit" class="btn btn-warning">تعليق الحساب</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.users.reactivate', $user->id) }}" class="action-form">
                            @csrf
                            <button type="submit" class="btn btn-success">إعادة تنشيط الحساب</button>
                        </form>
                    @endif
                @else
                    <p class="muted">لا توجد إجراءات متاحة لهذا الحساب (محذوف/مُخفى الهوية).</p>
                @endif
            </div>
        </section>
    </div>

    <section class="panel">
        <header class="panel-head">
            <h2>إعلانات المستخدم ({{ $listings->count() }})</h2>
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
                        <td>{{ \Illuminate\Support\Str::limit($listing->title ?? 'بدون عنوان', 45) }}</td>
                        <td>{{ trim(($listing->brand?->name_ar ?? '').' '.($listing->model?->name_ar ?? '')) ?: '—' }}</td>
                        <td>{{ number_format((float) $listing->price) }} ج.م</td>
                        <td><span class="badge badge-{{ $listing->status->value }}">{{ $listing->status->label() }}</span></td>
                        <td class="nowrap" dir="ltr">{{ $listing->created_at?->format('Y-m-d H:i') }}</td>
                        <td><a href="{{ route('admin.listings.show', $listing->public_id) }}" class="btn btn-small">عرض</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">لا توجد إعلانات.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
