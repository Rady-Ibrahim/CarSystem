@extends('layouts.admin')

@section('title', 'المشرفون')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[['label' => 'الرئيسية', 'url' => route('admin.dashboard')], ['label' => 'المشرفون']]" />
@endsection

@section('content')
    @php
        $currentAdminId = auth('admin')->id();
    @endphp

    <div class="page-head">
        <div class="page-head-main">
            <span class="page-eyebrow"><x-admin.icon name="shield" :size="14" /> الإشراف الأعلى</span>
            <h2 class="page-title">المشرفون</h2>
            <p class="page-subtitle">أضف مشرفين جدداً وتحكم في أدوارهم وحالة تفعيل حساباتهم.</p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-primary" data-modal-open="create-admin-modal">
                <x-admin.icon name="plus" :size="16" />
                <span>إضافة مشرف</span>
            </button>
        </div>
    </div>

    <section class="panel">
        <header class="panel-head">
            <div class="panel-head-main">
                <h2>المشرفون</h2>
                <p class="panel-sub">إجمالي المشرفين: {{ count($admins) }}</p>
            </div>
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
                @forelse($admins as $admin)
                    @php
                        $isSelf = (int) $currentAdminId === (int) $admin->id;
                        $roleLabel = $admin->role->value === 'super_admin' ? 'مشرف عام' : 'مراجع';
                        $roleBadge = $admin->role->value === 'super_admin' ? 'accent' : 'info';
                    @endphp
                    <tr>
                        <td>
                            <div class="thumb-cell">
                                <span class="thumb-placeholder"><x-admin.icon name="shield" :size="19" /></span>
                                <div class="thumb-info">
                                    <span class="cell-title">{{ $admin->name }} @if($isSelf)<span class="badge badge-neutral badge-plain">أنت</span>@endif</span>
                                    <small class="cell-sub">حساب مشرف</small>
                                </div>
                            </div>
                        </td>
                        <td dir="ltr">{{ $admin->email }}</td>
                        <td>
                            <div class="inline-actions">
                                <span class="badge badge-{{ $roleBadge }}">{{ $roleLabel }}</span>
                                <button type="button" class="btn btn-small btn-ghost" data-modal-open="role-modal-{{ $admin->id }}" @disabled($isSelf) title="{{ $isSelf ? 'لا يمكنك تغيير دورك الحالي' : 'تغيير الدور' }}">
                                    <x-admin.icon name="edit" :size="14" />
                                    <span>تغيير الدور</span>
                                </button>
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-{{ $admin->is_active ? 'published' : 'deleted' }}">{{ $admin->is_active ? 'نشط' : 'معطّل' }}</span>
                        </td>
                        <td class="nowrap" dir="ltr">{{ $admin->last_login_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.admins.toggle', $admin->id) }}" data-confirm="سيتم {{ $admin->is_active ? 'تعطيل' : 'تنشيط' }} حساب المشرف {{ $admin->name }}. متابعة؟" data-confirm-title="تغيير حالة المشرف" data-confirm-button="{{ $admin->is_active ? 'تعطيل' : 'تنشيط' }}" data-confirm-tone="{{ $admin->is_active ? 'warning' : 'primary' }}">
                                @csrf
                                <button type="submit" class="btn btn-small {{ $admin->is_active ? 'btn-warning' : 'btn-success' }}" @disabled($isSelf) title="{{ $isSelf ? 'لا يمكنك تعطيل حسابك الحالي' : '' }}">
                                    <x-admin.icon :name="$admin->is_active ? 'ban' : 'check'" :size="14" />
                                    <span>{{ $admin->is_active ? 'تعطيل' : 'تنشيط' }}</span>
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="empty">
                            <div class="empty-state">
                                <span class="empty-icon"><x-admin.icon name="shield" :size="22" /></span>
                                <strong>لا يوجد مشرفون.</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="action-note" style="margin-top:14px;">لا يمكنك تغيير دور حسابك الحالي أو تعطيله، كما لا يمكن تعطيل آخر مشرف عام نشط.</p>
    </section>

    <dialog id="create-admin-modal" class="modal" @if($errors->any()) data-auto-open @endif>
        <div class="modal-card">
            <div class="modal-head">
                <div class="modal-head-main">
                    <span class="modal-icon"><x-admin.icon name="shield" :size="20" /></span>
                    <div>
                        <h2 class="modal-title">إضافة مشرف جديد</h2>
                        <p class="modal-subtitle">سيتم إنشاء الحساب وتفعيله مباشرة بعد الحفظ.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
            </div>
            <form method="POST" action="{{ route('admin.admins.store') }}">
                @csrf
                <div class="modal-body">
                    <label class="field">
                        <span>الاسم</span>
                        <input type="text" name="name" value="{{ old('name') }}" required maxlength="100">
                    </label>
                    <label class="field">
                        <span>البريد الإلكتروني</span>
                        <input type="email" name="email" value="{{ old('email') }}" required maxlength="190" dir="ltr" placeholder="moderator@example.com">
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
                        <input type="text" name="password" minlength="8" maxlength="100" autocomplete="new-password" dir="ltr" placeholder="اتركها فارغة للتوليد التلقائي">
                    </label>
                </div>
                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary">
                        <x-admin.icon name="plus" :size="16" />
                        <span>إنشاء المشرف</span>
                    </button>
                </div>
            </form>
        </div>
    </dialog>

    @foreach($admins as $admin)
        <dialog id="role-modal-{{ $admin->id }}" class="modal">
            <div class="modal-card modal-card-sm">
                <div class="modal-head">
                    <div class="modal-head-main">
                        <span class="modal-icon modal-icon-warning"><x-admin.icon name="shield" :size="20" /></span>
                        <div>
                            <h2 class="modal-title">تغيير دور المشرف</h2>
                            <p class="modal-subtitle">{{ $admin->name }} — {{ $admin->email }}</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="إغلاق"><x-admin.icon name="x" /></button>
                </div>
                <form method="POST" action="{{ route('admin.admins.update-role', $admin->id) }}">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <label class="field">
                            <span>الدور</span>
                            <select name="role">
                                <option value="moderator" @selected($admin->role->value === 'moderator')>مراجع</option>
                                <option value="super_admin" @selected($admin->role->value === 'super_admin')>مشرف عام</option>
                            </select>
                        </label>
                        <p class="modal-text">المشرف العام يستطيع الوصول إلى الإعدادات والميزات والاستيراد وسجل التدقيق وإدارة المشرفين.</p>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                        <button type="submit" class="btn btn-primary">تحديث الدور</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endforeach
@endsection
