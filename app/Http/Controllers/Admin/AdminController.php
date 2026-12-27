<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Auth\Models\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user('admin')?->isSuperAdmin() ?? false, 403);

        return view('admin.admins.index', [
            'admins' => Admin::query()->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user('admin');
        abort_unless($actor !== null && $actor->isSuperAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', 'unique:admins,email'],
            'role' => ['required', Rule::enum(AdminRole::class)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:100'],
        ]);

        $password = ! empty($data['password']) ? $data['password'] : Str::password(16);

        $admin = DB::transaction(function () use ($data, $password, $audit, $actor): Admin {
            $admin = Admin::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => AdminRole::from($data['role']),
                'password' => $password,
                'is_active' => true,
            ]);

            $audit->log('admin.created', $admin, [], ['name' => $admin->name, 'email' => $admin->email, 'role' => $admin->role->value], [], $actor);

            return $admin;
        });

        return back()->with('status', 'تم إنشاء المشرف. كلمة المرور: '.$password);
    }

    public function update(Request $request, int $admin, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user('admin');
        abort_unless($actor !== null && $actor->isSuperAdmin(), 403);

        $data = $request->validate([
            'role' => ['sometimes', Rule::enum(AdminRole::class)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! array_key_exists('role', $data) && ! array_key_exists('is_active', $data)) {
            return back()->withErrors(['admin' => 'يجب تحديد دور أو حالة تفعيل للمشرف.']);
        }

        return DB::transaction(function () use ($admin, $data, $audit, $actor): RedirectResponse {
            $model = Admin::query()->whereKey($admin)->lockForUpdate()->firstOrFail();

            $newRole = array_key_exists('role', $data) ? AdminRole::from($data['role']) : $model->role;
            $newActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $model->is_active;
            $roleChanged = $newRole !== $model->role;
            $activeChanged = $newActive !== $model->is_active;

            if (! $roleChanged && ! $activeChanged) {
                return back()->with('status', 'لم يتغير شيء.');
            }

            if ($model->id === $actor->id && $roleChanged) {
                return back()->withErrors(['role' => 'لا يمكنك تغيير دور حسابك الحالي.']);
            }

            if ($model->id === $actor->id && $newActive === false) {
                return back()->withErrors(['admin' => 'لا يمكنك تعطيل حسابك الحالي.']);
            }

            $losingActiveSuper = $model->isSuperAdmin() && $model->is_active
                && ($newRole !== AdminRole::SuperAdmin || $newActive === false);

            if ($losingActiveSuper) {
                $activeSupers = Admin::query()
                    ->where('role', AdminRole::SuperAdmin->value)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->count();

                if ($activeSupers <= 1) {
                    $field = $roleChanged ? 'role' : 'admin';

                    return back()->withErrors([$field => $roleChanged
                        ? 'لا يمكن تغيير دور آخر مشرف عام نشط.'
                        : 'لا يمكن تعطيل آخر مشرف عام نشط.']);
                }
            }

            if ($activeChanged) {
                $before = ['is_active' => $model->is_active];
                $model->forceFill(['is_active' => $newActive])->save();
                $audit->log($newActive ? 'admin.activated' : 'admin.disabled', $model, $before, ['is_active' => $newActive], [], $actor);
            }

            if ($roleChanged) {
                $before = ['role' => $model->role->value];
                $model->forceFill(['role' => $newRole])->save();
                $audit->log('admin.role_changed', $model, $before, ['role' => $newRole->value], [], $actor);
            }

            return back()->with('status', 'تم تحديث المشرف.');
        });
    }

    public function toggle(Request $request, int $admin, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user('admin');
        abort_unless($actor !== null && $actor->isSuperAdmin(), 403);

        return DB::transaction(function () use ($admin, $audit, $actor): RedirectResponse {
            $model = Admin::query()->whereKey($admin)->lockForUpdate()->firstOrFail();

            if ($model->id === $actor->id) {
                return back()->withErrors(['admin' => 'لا يمكنك تعطيل حسابك الحالي.']);
            }

            if ($model->isSuperAdmin() && $model->is_active) {
                $activeSupers = Admin::query()
                    ->where('role', AdminRole::SuperAdmin->value)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->count();

                if ($activeSupers <= 1) {
                    return back()->withErrors(['admin' => 'لا يمكن تعطيل آخر مشرف عام نشط.']);
                }
            }

            $before = ['is_active' => $model->is_active];
            $model->forceFill(['is_active' => ! $model->is_active])->save();
            $audit->log($model->is_active ? 'admin.activated' : 'admin.disabled', $model, $before, ['is_active' => $model->is_active], [], $actor);

            return back()->with('status', 'تم تحديث حالة المشرف.');
        });
    }

    public function updateRole(Request $request, int $admin, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user('admin');
        abort_unless($actor !== null && $actor->isSuperAdmin(), 403);

        $data = $request->validate([
            'role' => ['required', Rule::enum(AdminRole::class)],
        ]);

        return DB::transaction(function () use ($admin, $data, $audit, $actor): RedirectResponse {
            $model = Admin::query()->whereKey($admin)->lockForUpdate()->firstOrFail();
            $newRole = AdminRole::from($data['role']);

            if ($model->id === $actor->id && $newRole !== $actor->role) {
                return back()->withErrors(['role' => 'لا يمكنك تغيير دور حسابك الحالي.']);
            }

            if ($model->isSuperAdmin() && $newRole !== AdminRole::SuperAdmin) {
                $activeSupers = Admin::query()
                    ->where('role', AdminRole::SuperAdmin->value)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->count();

                if ($activeSupers <= 1) {
                    return back()->withErrors(['role' => 'لا يمكن تغيير دور آخر مشرف عام نشط.']);
                }
            }

            $before = ['role' => $model->role->value];
            $model->forceFill(['role' => $newRole])->save();
            $audit->log('admin.role_changed', $model, $before, ['role' => $newRole->value], [], $actor);

            return back()->with('status', 'تم تحديث دور المشرف.');
        });
    }
}
