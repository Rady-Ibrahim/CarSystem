<?php

namespace App\Domain\Auth\Models;

use App\Domain\Auth\Enums\UserStatus;
use App\Domain\Engagement\Models\ContactEvent;
use App\Domain\Engagement\Models\Favourite;
use App\Domain\Engagement\Models\Report;
use App\Domain\Listings\Models\Listing;
use App\Domain\Notifications\Models\NotificationDelivery;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'phone',
        'phone_hash',
        'phone_verified_at',
        'name',
        'avatar_path',
        'status',
        'push_enabled',
        'last_active_at',
        'anonymized_at',
    ];

    protected $hidden = [
        'phone_hash',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (empty($user->public_id)) {
                $user->public_id = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'status' => UserStatus::class,
            'push_enabled' => 'boolean',
            'last_active_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function favourites(): HasMany
    {
        return $this->hasMany(Favourite::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_user_id');
    }

    public function contactEvents(): HasMany
    {
        return $this->hasMany(ContactEvent::class);
    }

    public function notificationDeliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active && ! $this->trashed();
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
