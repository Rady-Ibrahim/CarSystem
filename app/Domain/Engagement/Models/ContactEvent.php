<?php

namespace App\Domain\Engagement\Models;

use App\Domain\Listings\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'listing_id',
        'user_id',
        'ip_hash',
        'user_agent_hash',
        'channel',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
