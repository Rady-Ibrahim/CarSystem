<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\FeatureFlag;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Admin\Services\FeatureFlagService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FeatureFlagController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.feature-flags.index', [
            'flags' => FeatureFlag::query()->orderBy('key')->get(),
            'isSuperAdmin' => $request->user('admin')?->isSuperAdmin() ?? false,
        ]);
    }

    public function update(Request $request, string $key, FeatureFlagService $service, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
        ]);

        $flag = FeatureFlag::query()->where('key', $key)->firstOrFail();
        $before = ['is_enabled' => $flag->is_enabled];
        $admin = $request->user('admin');

        $service->set($key, (bool) $data['is_enabled'], $admin->id, $flag->description);
        $audit->log('feature_flag.updated', $flag, $before, ['is_enabled' => (bool) $data['is_enabled']], [], $admin);

        return back()->with('status', 'تم تحديث الميزة.');
    }
}
