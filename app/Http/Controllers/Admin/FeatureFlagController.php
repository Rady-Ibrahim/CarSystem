<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\FeatureFlag;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Admin\Services\FeatureFlagService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $admin = $request->user('admin');

        abort_unless($admin !== null && $admin->isSuperAdmin(), 403);

        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
        ]);

        $flag = FeatureFlag::query()->where('key', $key)->firstOrFail();
        $before = ['is_enabled' => (bool) $flag->is_enabled];
        $enabled = (bool) $data['is_enabled'];

        DB::transaction(function () use ($service, $audit, $flag, $key, $enabled, $before, $admin): void {
            $service->set($key, $enabled, $admin->id, $flag->description);
            $audit->log('feature_flag.updated', $flag, $before, ['is_enabled' => $enabled], [], $admin);
        });

        $service->flush();

        return back()->with('status', 'تم تحديث الميزة.');
    }
}
