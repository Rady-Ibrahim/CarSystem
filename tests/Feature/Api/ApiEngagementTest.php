<?php

namespace Tests\Feature\Api;

use App\Domain\Admin\Services\SettingsService;
use App\Domain\Analytics\Models\AnalyticsEvent;
use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Notifications\Notifications\ListingStatusChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class ApiEngagementTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_contact_reveal_returns_phone_and_decrements_daily_quota(): void
    {
        $owner = User::factory()->create(['phone' => '+201012345678']);
        $viewer = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);
        $headers = $this->authHeaders($viewer);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/contact')
            ->assertOk()
            ->assertJsonPath('data.phone', '+201012345678')
            ->assertJsonPath('data.remaining_today', 29)
            ->assertJsonPath('data.whatsapp_url', 'https://wa.me/201012345678');

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/contact')
            ->assertOk()
            ->assertJsonPath('data.remaining_today', 28);

        $this->assertDatabaseCount('contact_events', 2);

        $ownerHeaders = $this->authHeaders($owner);
        $this->app['auth']->forgetGuards();

        $this->withHeaders($ownerHeaders)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/contact')
            ->assertOk()
            ->assertJsonPath('data.remaining_today', 30);

        $this->assertDatabaseCount('contact_events', 2);
    }

    public function test_contact_reveal_enforces_daily_limit(): void
    {
        app(SettingsService::class)->set('contact_reveal_daily_limit', 1);

        $owner = User::factory()->create(['phone' => '+201012345678']);
        $viewer = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);
        $headers = $this->authHeaders($viewer);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/contact')
            ->assertOk();

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/contact')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'CONTACT_RATE_LIMITED')
            ->assertHeader('Retry-After');
    }

    public function test_favourite_toggle_and_favourites_list(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);
        $headers = $this->authHeaders($viewer);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/favourite')
            ->assertStatus(201)
            ->assertJsonPath('data.is_favourited', true);

        $this->assertSame(1, (int) $listing->fresh()->favourites_count);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/favourite')
            ->assertOk();

        $this->assertSame(1, (int) $listing->fresh()->favourites_count);

        $this->withHeaders($headers)
            ->getJson('/api/v1/favourites')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $listing->public_id)
            ->assertJsonPath('data.0.is_favourited', true);

        $this->withHeaders($headers)
            ->getJson('/api/v1/listings')
            ->assertOk()
            ->assertJsonPath('data.0.is_favourited', true);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/listings/'.$listing->public_id.'/favourite')
            ->assertNoContent();

        $this->assertSame(0, (int) $listing->fresh()->favourites_count);

        $this->withHeaders($headers)
            ->getJson('/api/v1/favourites')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_reports_auto_suspend_listing_at_threshold(): void
    {
        $owner = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);

        $reporters = User::factory()->count(3)->create();

        foreach ($reporters as $index => $reporter) {
            $headers = $this->authHeaders($reporter);
            $this->app['auth']->forgetGuards();

            $this->withHeaders($headers)
                ->postJson('/api/v1/listings/'.$listing->public_id.'/reports', [
                    'reason_code' => 'fraud',
                    'description' => 'بلاغ رقم '.($index + 1),
                ])
                ->assertStatus(201)
                ->assertJsonPath('data.status', 'open');
        }

        $fresh = $listing->fresh();
        $this->assertSame(ListingStatus::Suspended, $fresh->status);
        $this->assertNotNull($fresh->auto_suspended_at);
        $this->assertSame(3, (int) $fresh->reports_count);

        $this->assertDatabaseHas('listing_status_history', [
            'listing_id' => $listing->id,
            'to_status' => 'suspended',
            'actor_type' => 'system',
            'reason_code' => 'auto_report_threshold',
        ]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $owner->id]);

        $this->getJson('/api/v1/listings/'.$listing->public_id)->assertStatus(404);
    }

    public function test_duplicate_report_and_daily_report_limit(): void
    {
        $owner = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);
        $secondListing = $this->makeListing($owner, ListingStatus::Published);
        $reporter = User::factory()->create();
        $headers = $this->authHeaders($reporter);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/reports', ['reason_code' => 'fraud'])
            ->assertStatus(201);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/reports', ['reason_code' => 'fraud'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REPORT_DUPLICATE');

        app(SettingsService::class)->set('report_daily_limit', 1);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$secondListing->public_id.'/reports', ['reason_code' => 'sold'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'REPORT_RATE_LIMITED')
            ->assertHeader('Retry-After');
    }

    public function test_report_on_non_published_listing_returns_not_found(): void
    {
        $owner = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Pending);
        $reporter = User::factory()->create();

        $this->withHeaders($this->authHeaders($reporter))
            ->postJson('/api/v1/listings/'.$listing->public_id.'/reports', ['reason_code' => 'fraud'])
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'LISTING_NOT_FOUND');
    }

    public function test_client_events_are_accepted_and_sanitized(): void
    {
        $owner = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);

        $this->postJson('/api/v1/events', [
            'events' => [
                [
                    'name' => 'listing_viewed',
                    'occurred_at' => now()->toIso8601String(),
                    'properties' => [
                        'listing_id' => $listing->public_id,
                        'phone' => '+201012345678',
                        'source' => 'home',
                    ],
                ],
                [
                    'name' => 'app_open',
                    'occurred_at' => now()->toIso8601String(),
                    'properties' => ['platform' => 'android'],
                    'anonymous_id' => 'anon-123',
                ],
            ],
        ])->assertStatus(202)
            ->assertJsonPath('data.accepted', 2);

        $this->assertDatabaseHas('analytics_events', [
            'event_name' => 'listing_viewed',
            'listing_id' => $listing->id,
        ]);

        $event = AnalyticsEvent::query()->where('event_name', 'listing_viewed')->firstOrFail();
        $this->assertArrayNotHasKey('phone', $event->properties);
        $this->assertSame('home', $event->properties['source']);

        $this->postJson('/api/v1/events', [
            'events' => [
                ['name' => 'not_allowed', 'occurred_at' => now()->toIso8601String()],
            ],
        ])->assertStatus(422);
    }

    public function test_notifications_endpoints(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $user->notify(new ListingStatusChangedNotification(
            'تمت الموافقة على إعلانك',
            'إعلانك أصبح منشوراً الآن.',
            'LISTINGID',
            'published',
            'approved',
        ));

        $list = $this->withHeaders($headers)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'تمت الموافقة على إعلانك')
            ->assertJsonPath('data.0.read_at', null);

        $notificationId = $list->json('data.0.id');

        $this->withHeaders($headers)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 1);

        $this->withHeaders($headers)
            ->postJson('/api/v1/notifications/'.$notificationId.'/read')
            ->assertOk();

        $this->withHeaders($headers)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 0);

        $this->withHeaders($headers)
            ->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $user->notify(new ListingStatusChangedNotification('عنوان', 'نص'));
        $user->notify(new ListingStatusChangedNotification('عنوان 2', 'نص'));

        $this->withHeaders($headers)
            ->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated', 2);
    }

    public function test_device_registration_and_removal(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $created = $this->withHeaders($headers)
            ->postJson('/api/v1/devices', [
                'platform' => 'android',
                'token' => 'fcm-token-1',
                'app_version' => '1.2.0',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.platform', 'android')
            ->assertJsonPath('data.is_active', true);

        $deviceId = $created->json('data.id');

        $this->withHeaders($headers)
            ->postJson('/api/v1/devices', [
                'platform' => 'ios',
                'token' => 'fcm-token-1',
            ])
            ->assertOk()
            ->assertJsonPath('data.platform', 'ios');

        $this->assertDatabaseCount('device_tokens', 1);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/devices/'.$deviceId)
            ->assertNoContent();

        $this->assertDatabaseCount('device_tokens', 0);
    }
}
