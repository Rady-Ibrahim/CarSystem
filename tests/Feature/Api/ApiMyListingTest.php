<?php

namespace Tests\Feature\Api;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Media\Models\ListingImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class ApiMyListingTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_full_draft_to_pending_lifecycle(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);
        $payload = $this->validPayload();

        $create = $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.plate_masked', '•••• 1234');

        $publicId = $create->json('data.id');
        $this->assertNotEmpty($publicId);

        $listing = \App\Domain\Listings\Models\Listing::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertSame('draft', $listing->status->value);
        $this->assertStringNotContainsString('ABC1234', $create->getContent());

        // Submit without images must fail validation.
        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/submit')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['fields' => ['images']]]);

        $this->makeReadyImages($listing, 5);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/my/listings/'.$publicId, ['price' => 400000, 'title' => 'عنوان محدث للسيارة للبيع'])
            ->assertOk()
            ->assertJsonPath('data.price', 400000);

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $listing->refresh();
        $this->assertSame(ListingStatus::Pending, $listing->status);
        $this->assertNotNull($listing->submitted_at);
        $this->assertDatabaseHas('listing_status_history', [
            'listing_id' => $listing->id,
            'to_status' => 'pending',
            'reason_code' => 'submitted',
        ]);

        // Submitting again from pending is not allowed.
        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/submit')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION');

        $this->withHeaders($headers)
            ->getJson('/api/v1/my/listings')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $publicId);

        $this->withHeaders($headers)
            ->getJson('/api/v1/my/listings/'.$publicId)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonCount(5, 'data.images')
            ->assertJsonCount(2, 'data.status_history');
    }

    public function test_owner_can_withdraw_and_delete_draft(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $publicId = $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings', $this->validPayload())
            ->assertStatus(201)
            ->json('data.id');

        $listing = \App\Domain\Listings\Models\Listing::query()->where('public_id', $publicId)->firstOrFail();
        $this->makeReadyImages($listing, 5);

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/submit')
            ->assertOk();

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/withdraw')
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->assertSame('draft', $listing->fresh()->status->value);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/my/listings/'.$publicId)
            ->assertNoContent();

        $fresh = \App\Domain\Listings\Models\Listing::withTrashed()->findOrFail($listing->id);
        $this->assertTrue($fresh->trashed());
        $this->assertSame('deleted', $fresh->status->value);
    }

    public function test_owner_can_mark_published_listing_sold_and_renew_expired(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $published = $this->makeListing($user, ListingStatus::Published);

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$published->public_id.'/sold')
            ->assertOk()
            ->assertJsonPath('data.status', 'sold');

        $this->assertNotNull($published->fresh()->sold_at);

        $expired = $this->makeListing($user, ListingStatus::Expired);
        $expired->forceFill(['expires_at' => now()->subDay()])->save();
        $this->makeReadyImages($expired, 5);

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$expired->public_id.'/renew')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $this->assertNotNull($expired->fresh()->submitted_at);
    }

    public function test_other_users_cannot_access_or_modify_listing(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);
        $headers = $this->authHeaders($other);

        $this->withHeaders($headers)
            ->getJson('/api/v1/my/listings/'.$listing->public_id)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LISTING_NOT_OWNED');

        $this->withHeaders($headers)
            ->patchJson('/api/v1/my/listings/'.$listing->public_id, ['price' => 1])
            ->assertStatus(403);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/my/listings/'.$listing->public_id)
            ->assertStatus(403);
    }

    public function test_image_reorder_primary_and_delete_flows(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);
        $listing = $this->makeListing($user, ListingStatus::Draft);
        $images = $this->makeReadyImages($listing, 3);

        $first = $images[0];
        $second = $images[1];
        $third = $images[2];

        $this->withHeaders($headers)
            ->patchJson('/api/v1/my/listings/'.$listing->public_id.'/images/reorder', [
                'image_ids' => [$third->public_id, $first->public_id, $second->public_id],
            ])
            ->assertOk()
            ->assertJsonPath('data.images.0.id', $third->public_id)
            ->assertJsonPath('data.images.1.id', $first->public_id)
            ->assertJsonPath('data.images.2.id', $second->public_id);

        $this->withHeaders($headers)
            ->putJson('/api/v1/my/listings/'.$listing->public_id.'/images/'.$third->public_id.'/primary')
            ->assertOk();

        $this->assertTrue($third->fresh()->is_primary);
        $this->assertFalse($first->fresh()->is_primary);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/my/listings/'.$listing->public_id.'/images/'.$third->public_id)
            ->assertNoContent();

        $this->assertSoftDeleted('listing_images', ['id' => $third->id]);
        $remaining = ListingImage::query()->where('listing_id', $listing->id)->orderBy('sort_order')->get();
        $this->assertCount(2, $remaining);
        $this->assertSame([0, 1], $remaining->pluck('sort_order')->all());
        $this->assertTrue($remaining->firstWhere('is_primary', true) !== null);
    }

    public function test_reorder_requires_complete_unique_image_list(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);
        $listing = $this->makeListing($user, ListingStatus::Draft);
        $images = $this->makeReadyImages($listing, 2);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/my/listings/'.$listing->public_id.'/images/reorder', [
                'image_ids' => [$images[0]->public_id],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_retry_rejects_images_that_are_not_failed(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);
        $listing = $this->makeListing($user, ListingStatus::Draft);
        $images = $this->makeReadyImages($listing, 1);

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$listing->public_id.'/images/'.$images[0]->public_id.'/retry')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }
}
