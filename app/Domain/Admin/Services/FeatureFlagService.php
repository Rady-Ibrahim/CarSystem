<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\FeatureFlag;
use Illuminate\Support\Facades\Cache;

class FeatureFlagService
{
    /**
     * @return array<string, bool>
     */
    public function all(): array
    {
        return Cache::rememberForever('features.all', function (): array {
            $flags = [];

            foreach (FeatureFlag::query()->get(['key', 'is_enabled']) as $flag) {
                $flags[$flag->key] = (bool) $flag->is_enabled;
            }

            return $flags;
        });
    }

    public function enabled(string $key): bool
    {
        return (bool) ($this->all()[$key] ?? false);
    }

    public function set(string $key, bool $enabled, ?int $adminId = null, ?string $description = null): FeatureFlag
    {
        $flag = FeatureFlag::query()->updateOrCreate(
            ['key' => $key],
            [
                'is_enabled' => $enabled,
                'description' => $description,
                'updated_by_admin_id' => $adminId,
            ],
        );

        $this->flush();

        return $flag;
    }

    public function flush(): void
    {
        Cache::forget('features.all');
    }
}
