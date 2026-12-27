<?php

namespace App\Domain\Listings\Models;

use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'listing_status_history';

    protected $fillable = [
        'listing_id',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'reason_code',
        'note',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => ListingStatus::class,
            'to_status' => ListingStatus::class,
            'actor_type' => ActorType::class,
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function actorLabel(): string
    {
        return match ($this->actor_type) {
            ActorType::User => __('admin.actors.user'),
            ActorType::Admin => __('admin.actors.admin'),
            ActorType::System => __('admin.actors.system'),
        };
    }
}
