@extends('layouts.admin')

@section('title', 'المشرفون')

@section('content')
    <section class="panel">
        <header class="panel-head">
            <h2>المشرفون</h2>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>الاسم</th>
                    <th>البريد</th>
                    <th>الدور</th>
                    <th>الحالة</th>
                    <th>آخر دخول</th>
                    <th>الإجراءات</th>
                </tr>
                </thead>
                <tbody>
                @foreach($admins as $admin)
                    <tr>
                        <td>{{ $admin->name }}</td>
                        <td dir="ltr">{{ $admin->email }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.admins.update-role', $admin->id) }}" class="inline-form">
                                @csrf
                                @method('PUT')
                                <select name="role">
                                    <option value="moderator" @selected($admin->role->value === 'moderator')>مراجع</option>
                                    <option value="super_admin" @selected($admin->role->value === 'super_admin')>مشرف عام</option>
                                </select>
                                <button type="submit" class="btn btn-small">تحديث الدور</button>
                            </form>
                        </td>
                        <td>
                            <span class="badge badge-{{ $admin->is_active ? 'published' : 'deleted' }}">{{ $admin->is_active ? 'نشط' : 'معطّل' }}</span>
                        </td>
                        <td class="nowrap" dir="ltr">{{ $admin->last_login_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.admins.toggle', $admin->id) }}" data-confirm="تغيير حالة تفعيل المشرف؟">
                                @csrf
                                <button type="submit" class="btn btn-small {{ $admin->is_active ? 'btn-warning' : 'btn-success' }}">
                                    {{ $admin->is_active ? 'تعطيل' : 'تنشيط' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <header class="panel-head">
            <h2>إضافة مشرف جديد</h2>
        </header>
        <form method="POST" action="{{ route('admin.admins.store') }}" class="form-grid">
            @csrf
            <label class="field">
                <span>الاسم</span>
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="100">
            </label>
            <label class="field">
                <span>البريد الإلكتروني</span>
                <input type="email" name="email" value="{{ old('email') }}" required maxlength="190" dir="ltr">
            </label>
            <label class="field">
                <span>الدور</span>
                <select name="role" required>
                    <option value="moderator" @selected(old('role') === 'moderator')>مراجع</option>
                    <option value="super_admin" @selected(old('role') === 'super_admin')>مشرف عام</option>
                </select>
            </label>
            <label class="field">
                <span>كلمة المرور (اختياري — تُولّد تلقائياً)</span>
                <input type="text" name="password" minlength="8" maxlength="100" autocomplete="new-password" dir="ltr">
            </label>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">إنشاء المشرف</button>
            </div>
        </form>
    </section>
@endsection
