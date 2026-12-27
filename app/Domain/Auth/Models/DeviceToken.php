<?php

namespace App\Domain\Auth\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DeviceToken extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
        'token',
        'app_version',
        'is_active',
        'last_used_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (DeviceToken $device): void {
            if (empty($device->public_id)) {
                $device->public_id = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
