<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Auth\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class Phase1HardeningTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    private Admin $superAdmin;

    private Admin $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->superAdmin = Admin::query()->create([
            'name' => 'Super',
            'email' => 'super@example.com',
            'password' => 'password123',
            'role' => AdminRole::SuperAdmin,
            'is_active' => true,
        ]);

        $this->moderator = Admin::query()->create([
            'name' => 'Moderator',
            'email' => 'mod@example.com',
            'password' => 'password123',
            'role' => AdminRole::Moderator,
            'is_active' => true,
        ]);
    }

    public function test_health_endpoint_and_security_headers_on_api_and_admin(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.db', true)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->assertHeaderMissing('X-Powered-By');

        $this->get('/admin/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_no_spare_parts_routes_exist_in_phase_one(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('spare-parts', $route->uri());
            $this->assertStringNotContainsString('spare_parts', $route->uri());
            $this->assertStringNotContainsString('spare', $route->getName() ?? '');
        }

        $this->getJson('/api/v1/spare-parts')->assertNotFound();
        $this->getJson('/api/v1/feature-flags')->assertNotFound();
        $this->getJson('/api/v1/app/config')
            ->assertOk()
            ->assertJsonPath('data.feature_flags.spare_parts_enabled', false);
    }

    public function test_all_super_admin_areas_forbid_moderator(): void
    {
        $this->actingAs($this->moderator, 'admin');

        $checks = [
            ['put', '/admin/settings'],
            ['get', '/admin/feature-flags'],
            ['put', '/admin/feature-flags/push_notifications_enabled'],
            ['get', '/admin/audit-logs'],
            ['get', '/admin/audit-logs/export'],
            ['get', '/admin/admins'],
            ['post', '/admin/admins'],
            ['patch', '/admin/admins/'.$this->superAdmin->id],
            ['post', '/admin/admins/'.$this->superAdmin->id.'/toggle'],
            ['put', '/admin/admins/'.$this->superAdmin->id.'/role'],
            ['get', '/admin/imports'],
            ['post', '/admin/imports'],
            ['get', '/admin/imports/templates/brands'],
            ['get', '/admin/imports/export/brands'],
            ['post', '/admin/listings/UNKNOWN/reveal'],
        ];

        foreach ($checks as [$method, $uri]) {
            $this->{$method}($uri)->assertForbidden();
        }

        $this->get('/admin/settings')->assertOk();
    }

    public function test_owner_cannot_publish_listing_through_api_payload_or_submit(): void
    {
        $seller = User::factory()->create();

        $response = $this->postJson('/api/v1/my/listings', array_merge($this->validPayload(), [
            'status' => 'published',
        ]), $this->authHeaders($seller));

        $response->assertCreated();
        $listing = Listing::query()->where('public_id', $response->json('data.id'))->firstOrFail();
        $this->assertSame(ListingStatus::Draft, $listing->status);

        $this->patchJson('/api/v1/my/listings/'.$listing->public_id, [
            'status' => 'published',
            'published_at' => now()->toIso8601String(),
        ], $this->authHeaders($seller))->assertOk();

        $this->assertSame(ListingStatus::Draft, $listing->fresh()->status);
        $this->assertNull($listing->fresh()->published_at);

        $this->makeReadyImages($listing, 5);

        $this->postJson('/api/v1/my/listings/'.$listing->public_id.'/submit', [], $this->authHeaders($seller))
            ->assertOk();

        $fresh = $listing->fresh();
        $this->assertSame(ListingStatus::Pending, $fresh->status);
        $this->assertNull($fresh->published_at);
    }

    public function test_public_api_never_exposes_sensitive_fields(): void
    {
        $seller = User::factory()->create(['phone' => '+201012345678', 'name' => 'بائع']);
        $listing = $this->makeListing($seller, ListingStatus::Published, [
            'plate_number' => 'ABC1234',
            'vin' => 'WVWZZZ1JZXW000001',
        ]);
        $this->makeReadyImages($listing, 5);

        $list = $this->getJson('/api/v1/listings')->assertOk();
        $detail = $this->getJson('/api/v1/listings/'.$listing->public_id)->assertOk();
        $config = $this->getJson('/api/v1/app/config')->assertOk();

        foreach ([$list, $detail, $config] as $response) {
            $content = $response->getContent();
            $this->assertStringNotContainsString('01012345678', $content);
            $this->assertStringNotContainsString('ABC1234', $content);
            $this->assertStringNotContainsString('WVWZZZ1JZXW000001', $content);
        }

        $this->assertArrayNotHasKey('phone', $detail->json('data.seller'));
        $this->assertArrayNotHasKey('plate_number', $detail->json('data'));
        $this->assertArrayNotHasKey('vin', $detail->json('data'));
    }
}
