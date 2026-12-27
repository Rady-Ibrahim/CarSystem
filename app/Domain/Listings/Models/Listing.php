<?php

namespace App\Domain\Listings\Models;

use App\Domain\Auth\Models\User;
use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Catalog\Models\Color;
use App\Domain\Catalog\Models\FuelType;
use App\Domain\Catalog\Models\ListingCondition;
use App\Domain\Catalog\Models\Transmission;
use App\Domain\Engagement\Models\Favourite;
use App\Domain\Engagement\Models\Report;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Enums\ListingType;
use App\Domain\Media\Models\ListingImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Listing extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'type',
        'brand_id',
        'model_id',
        'governorate_id',
        'area_id',
        'color_id',
        'body_type_id',
        'fuel_type_id',
        'transmission_id',
        'condition_id',
        'year',
        'price',
        'mileage',
        'title',
        'description',
        'search_text',
        'plate_number',
        'vin',
    ];

    protected $hidden = [
        'plate_number',
        'vin',
    ];

    protected static function booted(): void
    {
        static::creating(function (Listing $listing): void {
            if (empty($listing->public_id)) {
                $listing->public_id = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => ListingType::class,
            'status' => ListingStatus::class,
            'price' => 'decimal:2',
            'year' => 'integer',
            'mileage' => 'integer',
            'plate_number' => 'encrypted',
            'vin' => 'encrypted',
            'views_count' => 'integer',
            'favourites_count' => 'integer',
            'reports_count' => 'integer',
            'content_version' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'first_published_at' => 'datetime',
            'expires_at' => 'datetime',
            'expiry_reminder_sent_at' => 'datetime',
            'sold_at' => 'datetime',
            'auto_suspended_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(CarModel::class, 'model_id');
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class);
    }

    public function bodyType(): BelongsTo
    {
        return $this->belongsTo(BodyType::class);
    }

    public function fuelType(): BelongsTo
    {
        return $this->belongsTo(FuelType::class);
    }

    public function transmission(): BelongsTo
    {
        return $this->belongsTo(Transmission::class);
    }

    public function condition(): BelongsTo
    {
        return $this->belongsTo(ListingCondition::class, 'condition_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ListingImage::class)
            ->where('is_primary', true)
            ->where('processing_status', 'ready');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ListingStatusHistory::class)->orderBy('id');
    }

    public function favourites(): HasMany
    {
        return $this->hasMany(Favourite::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ListingStatus::Published->value)
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id;
    }
}
