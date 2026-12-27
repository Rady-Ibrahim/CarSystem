<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\Setting;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Admin\Services\SettingsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $settings = Setting::query()->orderBy('group')->orderBy('key')->get();

        return view('admin.settings.index', [
            'settings' => $settings,
            'isSuperAdmin' => $request->user('admin')?->isSuperAdmin() ?? false,
        ]);
    }

    public function update(Request $request, SettingsService $service, AuditLogger $audit): RedirectResponse
    {
        $admin = $request->user('admin');

        abort_unless($admin !== null && $admin->isSuperAdmin(), 403);

        $data = $request->validate([
            'images_min' => ['required', 'integer', 'min:1', 'max:15'],
            'images_max' => ['required', 'integer', 'min:1', 'max:15'],
            'image_max_mb' => ['required', 'integer', 'min:1', 'max:50'],
            'listing_ttl_days' => ['required', 'integer', 'min:1', 'max:365'],
            'otp_ttl_seconds' => ['required', 'integer', 'min:60', 'max:3600'],
            'otp_max_attempts' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'otp_cooldown_seconds' => ['required', 'integer', 'min:10', 'max:3600'],
            'otp_hourly_limit' => ['required', 'integer', 'min:1', 'max:100'],
            'otp_daily_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'contact_reveal_daily_limit' => ['required', 'integer', 'min:1', 'max:10000'],
            'report_daily_limit' => ['required', 'integer', 'min:1', 'max:10000'],
            'report_auto_hide_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'delete_otp_hourly_limit' => ['required', 'integer', 'min:1', 'max:100'],
            'sms_rejection_enabled' => ['required', 'boolean'],
        ]);

        if ((int) $data['images_min'] > (int) $data['images_max']) {
            return back()->withErrors(['images_min' => 'الحد الأدنى للصور يجب ألا يتجاوز الحد الأقصى.'])->withInput();
        }

        if ((int) $data['report_auto_hide_threshold'] > (int) $data['report_daily_limit']) {
            return back()->withErrors(['report_auto_hide_threshold' => 'حد الإخفاء التلقائي يجب ألا يتجاوز الحد اليومي للبلاغات.'])->withInput();
        }

        if ((int) $data['otp_hourly_limit'] > (int) $data['otp_daily_limit']) {
            return back()->withErrors(['otp_hourly_limit' => 'حد طلبات الرمز في الساعة يجب ألا يتجاوز الحد اليومي.'])->withInput();
        }

        $before = $service->all();

        DB::transaction(function () use ($data, $service, $audit, $admin, $before): void {
            foreach ($data as $key => $value) {
                $service->set($key, $key === 'sms_rejection_enabled' ? (bool) $value : (int) $value, $admin->id);
            }

            $after = $service->all();

            $audit->log('setting.updated', 'Setting', $this->pick($before, array_keys($data)), $this->pick($after, array_keys($data)), [], $admin);
        });

        $service->flush();

        return back()->with('status', 'تم حفظ الإعدادات.');
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    private function pick(array $values, array $keys): array
    {
        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $values[$key] ?? null;
        }

        return $result;
    }
}
