<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Auth\Models\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        return view('admin.admins.index', [
            'admins' => Admin::query()->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', 'unique:admins,email'],
            'role' => ['required', Rule::enum(AdminRole::class)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:100'],
        ]);

        $password = ! empty($data['password']) ? $data['password'] : Str::password(16);

        $admin = Admin::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => AdminRole::from($data['role']),
            'password' => $password,
            'is_active' => true,
        ]);

        $audit->log('admin.created', $admin, [], ['name' => $admin->name, 'email' => $admin->email, 'role' => $admin->role->value], [], $request->user('admin'));

        return back()->with('status', 'تم إنشاء المشرف. كلمة المرور: '.$password);
    }

    public function toggle(Request $request, int $admin, AuditLogger $audit): RedirectResponse
    {
        $model = Admin::query()->findOrFail($admin);
        $actor = $request->user('admin');

        if ($model->id === $actor->id) {
            return back()->withErrors(['admin' => 'لا يمكنك تعطيل حسابك الحالي.']);
        }

        if ($model->isSuperAdmin() && $model->is_active) {
            $activeSupers = Admin::query()->where('role', AdminRole::SuperAdmin->value)->where('is_active', true)->count();
            if ($activeSupers <= 1) {
                return back()->withErrors(['admin' => 'لا يمكن تعطيل آخر مشرف عام نشط.']);
            }
        }

        $before = ['is_active' => $model->is_active];
        $model->forceFill(['is_active' => ! $model->is_active])->save();
        $audit->log($model->is_active ? 'admin.activated' : 'admin.disabled', $model, $before, ['is_active' => $model->is_active], [], $actor);

        return back()->with('status', 'تم تحديث حالة المشرف.');
    }

    public function updateRole(Request $request, int $admin, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::enum(AdminRole::class)],
        ]);

        $model = Admin::query()->findOrFail($admin);
        $actor = $request->user('admin');
        $newRole = AdminRole::from($data['role']);

        if ($model->id === $actor->id && $newRole !== $actor->role) {
            return back()->withErrors(['role' => 'لا يمكنك تغيير دور حسابك الحالي.']);
        }

        if ($model->isSuperAdmin() && $newRole !== AdminRole::SuperAdmin) {
            $activeSupers = Admin::query()->where('role', AdminRole::SuperAdmin->value)->where('is_active', true)->count();
            if ($activeSupers <= 1) {
                return back()->withErrors(['role' => 'لا يمكن تغيير دور آخر مشرف عام نشط.']);
            }
        }

        $before = ['role' => $model->role->value];
        $model->forceFill(['role' => $newRole])->save();
        $audit->log('admin.role_changed', $model, $before, ['role' => $newRole->value], [], $actor);

        return back()->with('status', 'تم تحديث دور المشرف.');
    }
}
