<?php

namespace App\Domain\Media\Models;

use App\Domain\Listings\Models\Listing;
use App\Domain\Media\Enums\ImageProcessingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ListingImage extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'listing_id',
        'disk',
        'original_path',
        'variants',
        'mime',
        'size_bytes',
        'width',
        'height',
        'sort_order',
        'is_primary',
        'processing_status',
        'failure_code',
        'processed_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (ListingImage $image): void {
            if (empty($image->public_id)) {
                $image->public_id = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'variants' => 'array',
            'is_primary' => 'boolean',
            'processing_status' => ImageProcessingStatus::class,
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function urlFor(string $variant): ?string
    {
        $path = $this->variants[$variant] ?? null;

        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk($this->disk)->url($path);
    }

    /**
     * @return array<string, string|null>
     */
    public function variantUrls(): array
    {
        return [
            'thumb' => $this->urlFor('thumb'),
            'medium' => $this->urlFor('medium'),
            'large' => $this->urlFor('large'),
        ];
    }
}
