<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\Setting;
use Illuminate\Support\Facades\Cache;

class SettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::rememberForever('settings.all', function (): array {
            $values = [];

            foreach (Setting::query()->get(['key', 'value']) as $setting) {
                $value = $setting->value;

                if (is_array($value) && array_key_exists('value', $value) && count($value) === 1) {
                    $value = $value['value'];
                }

                $values[$setting->key] = $value;
            }

            return $values;
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return config('listings.limits.'.$key, $default);
    }

    public function int(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    public function bool(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key, $default), FILTER_VALIDATE_BOOLEAN);
    }

    public function set(string $key, mixed $value, ?int $adminId = null, ?string $group = null, ?string $description = null): void
    {
        $existing = Setting::query()->where('key', $key)->first();

        Setting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'group' => $group ?? $existing?->group,
                'description' => $description ?? $existing?->description,
                'updated_by_admin_id' => $adminId,
            ],
        );

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget('settings.all');
    }

    /**
     * @return array<string, mixed>
     */
    public function publicLimits(): array
    {
        $keys = [
            'images_min',
            'images_max',
            'image_max_mb',
            'listing_ttl_days',
            'otp_ttl_seconds',
            'contact_reveal_daily_limit',
            'report_daily_limit',
        ];

        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $this->int($key, (int) config('listings.limits.'.$key, 0));
        }

        return $result;
    }
}
