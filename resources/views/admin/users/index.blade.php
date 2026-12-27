@extends('layouts.admin')

@section('title', 'المستخدمون')

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('admin.users.index') }}" class="filters">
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
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">بحث</button>
                <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">إعادة تعيين</a>
            </div>
        </form>
    </section>

    <section class="panel">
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
                    @endphp
                    <tr>
                        <td>{{ $user->name ?? '—' }}</td>
                        <td dir="ltr">{{ $shownPhone }}</td>
                        <td dir="ltr"><small>{{ $user->public_id }}</small></td>
                        <td>
                            @php
                                $userBadge = match($user->status->value) {
                                    'active' => $user->trashed() ? 'deleted' : 'published',
                                    'suspended' => 'suspended',
                                    default => 'deleted',
                                };
                            @endphp
                            <span class="badge badge-{{ $userBadge }}">{{ $user->status->value === 'active' ? ($user->trashed() ? 'محذوف' : 'نشط') : ($user->status->value === 'suspended' ? 'معلّق' : 'محذوف') }}</span>
                        </td>
                        <td>{{ $user->listings_count }}</td>
                        <td>{{ $user->favourites_count }}</td>
                        <td class="nowrap" dir="ltr">{{ $user->created_at?->format('Y-m-d H:i') }}</td>
                        <td><a href="{{ route('admin.users.show', $user->id) }}" class="btn btn-small">عرض</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">لا يوجد مستخدمون.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $users])
    </section>
@endsection
