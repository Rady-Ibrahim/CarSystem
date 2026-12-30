<?php

namespace Tests\Feature\Api;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ListingStatus;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class ApiPublicListingTest extends TestCase
{
    use BuildsListings;
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_feed_lists_only_published_non_expired_listings(): void
    {
        $seller = User::factory()->create();

        $published = $this->makeListing($seller, ListingStatus::Published, ['title' => 'إعلان منشور ظاهر']);
        $this->makeListing($seller, ListingStatus::Pending, ['title' => 'إعلان قيد المراجعة']);
        $expired = $this->makeListing($seller, ListingStatus::Published, ['title' => 'إعلان منتهي الصلاحية']);
        $expired->forceFill(['expires_at' => now()->subDay()])->save();

        $response = $this->getJson('/api/v1/listings')
            ->assertOk()
            ->assertJsonPath('data.0.id', $published->public_id)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure([
                'data' => [['id', 'title', 'price', 'currency', 'year', 'brand', 'model', 'governorate', 'primary_image', 'is_favourited', 'published_at']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page', 'has_more'],
                'links',
            ]);

        $this->assertCount(1, $response->json('data'));
    }

    public function test_feed_rejects_unknown_filter_and_too_short_search(): void
    {
        $this->withHeader('Accept', 'text/html')
            ->get('/api/v1/listings?unknown=1')
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('X-Request-Id')
            ->assertJsonPath('error.code', 'UNKNOWN_FILTER')
            ->assertJsonStructure(['error' => ['fields' => ['filter'], 'request_id']]);

        $this->getJson('/api/v1/listings?q=a')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'SEARCH_QUERY_TOO_SHORT');
    }

    public function test_feed_filters_by_brand_price_and_sorting(): void
    {
        $seller = User::factory()->create();
        [$brand, $model] = $this->catalog();

        $cheap = $this->makeListing($seller, ListingStatus::Published, ['price' => 100000, 'mileage' => 120000, 'title' => 'سيارة رخيصة']);
        $expensive = $this->makeListing($seller, ListingStatus::Published, ['price' => 900000, 'mileage' => 10000, 'title' => 'سيارة غالية']);

        $this->getJson('/api/v1/listings?brand_id='.$brand->id.'&price_from=500000')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $expensive->public_id);

        $this->getJson('/api/v1/listings?sort=price_asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $cheap->public_id);
    }

    public function test_feed_text_search_matches_arabic_title(): void
    {
        $seller = User::factory()->create();
        $listing = $this->makeListing($seller, ListingStatus::Published, ['title' => 'تويوتا كورولا موديل 2023']);
        $this->makeListing($seller, ListingStatus::Published, ['title' => 'هيونداي النترا موديل 2022']);

        $this->getJson('/api/v1/listings?q='.urlencode('كورولا'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $listing->public_id);

        $this->assertDatabaseHas('analytics_events', [
            'event_name' => 'search_performed',
        ]);
    }

    public function test_listing_detail_hides_sensitive_fields_and_counts_view_once_per_viewer(): void
    {
        $seller = User::factory()->create(['phone' => '+201012345678', 'name' => 'بائع']);
        $listing = $this->makeListing($seller, ListingStatus::Published, [
            'plate_number' => 'ABC1234',
            'vin' => 'WVWZZZ1JZXW000001',
        ]);
        $this->makeReadyImages($listing, 5);

        $response = $this->getJson('/api/v1/listings/'.$listing->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $listing->public_id)
            ->assertJsonPath('data.seller.display_name', 'بائع')
            ->assertJsonCount(5, 'data.images')
            ->assertJsonPath('data.views_count', 1)
            ->assertJsonStructure(['data' => ['description', 'images', 'specs', 'seller', 'views_count', 'favourites_count']]);

        $this->assertArrayNotHasKey('plate_number', $response->json('data'));
        $this->assertArrayNotHasKey('vin', $response->json('data'));
        $this->assertArrayNotHasKey('phone', $response->json('data.seller'));
        $this->assertStringNotContainsString('01012345678', $response->getContent());
        $this->assertStringNotContainsString('WVWZZZ1JZXW000001', $response->getContent());
        $this->assertSame(1, (int) $listing->fresh()->views_count);

        $this->getJson('/api/v1/listings/'.$listing->public_id)
            ->assertOk()
            ->assertJsonPath('data.views_count', 1);

        $this->assertSame(1, (int) $listing->fresh()->views_count);
    }

    public function test_unpublished_listing_detail_returns_not_found(): void
    {
        $listing = $this->makeListing(User::factory()->create(), ListingStatus::Pending);

        $this->getJson('/api/v1/listings/'.$listing->public_id)
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'LISTING_NOT_FOUND');
    }
}
