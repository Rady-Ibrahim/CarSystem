<?php

namespace Tests\Feature\EndToEnd;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Analytics\Models\AnalyticsEvent;
use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Models\Admin;
use App\Domain\Auth\Models\OtpCode;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\PhoneNormalizer;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Media\Jobs\ProcessListingImageJob;
use App\Domain\Media\Models\ListingImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class MobileJourneyTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_mobile_user_full_journey_from_guest_to_sold_listing(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $phone = '01009876543';
        $normalizedPhone = PhoneNormalizer::normalize($phone);
        $this->assertSame('+201009876543', $normalizedPhone);

        $config = $this->getJson('/api/v1/app/config')->assertOk();
        $config->assertJsonPath('data.feature_flags.spare_parts_enabled', false);
        $this->assertSame(5, $config->json('data.limits.images_min'));

        $governorates = $this->getJson('/api/v1/lookups/governorates')
            ->assertOk()
            ->assertJsonCount(27, 'data');
        $governorateId = $governorates->json('data.0.id');

        $areas = $this->getJson('/api/v1/lookups/governorates/'.$governorateId.'/areas')->assertOk();
        $areaId = $areas->json('data.0.id');

        $brands = $this->getJson('/api/v1/lookups/brands')->assertOk();
        $this->assertGreaterThanOrEqual(40, count($brands->json('data')));
        $brandId = $brands->json('data.0.id');

        $models = $this->getJson('/api/v1/lookups/brands/'.$brandId.'/models')->assertOk();
        $this->assertNotEmpty($models->json('data'));
        $modelId = $models->json('data.0.id');
        $year = min((int) now()->year, (int) ($models->json('data.0.year_end') ?? now()->year));

        $options = $this->getJson('/api/v1/lookups/options')->assertOk();
        $optionId = static fn (string $key): int => (int) $options->json('data.'.$key.'.0.id');

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone, 'purpose' => 'login'])
            ->assertOk()
            ->assertJsonPath('data.sent', true);

        $this->assertDatabaseHas('otp_codes', [
            'phone' => $normalizedPhone,
            'purpose' => 'login',
        ]);

        OtpCode::query()->where('phone', $normalizedPhone)->delete();
        $this->insertOtp($phone, '123456');

        $verify = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => $phone,
            'code' => '123456',
            'name' => 'أحمد محمد',
            'device' => [
                'platform' => 'android',
                'token' => 'device-token-mobile',
                'app_version' => '1.0.0',
            ],
        ])->assertOk()
            ->assertJsonPath('data.user.phone', $normalizedPhone)
            ->assertJsonPath('data.user.name', 'أحمد محمد');

        $token = (string) $verify->json('data.token');
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        $this->assertDatabaseHas('device_tokens', [
            'token' => 'device-token-mobile',
            'platform' => 'android',
            'is_active' => true,
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.phone', $normalizedPhone)
            ->assertJsonPath('data.listings_count', 0)
            ->assertJsonPath('data.favourites_count', 0);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/users/me', ['name' => 'أحمد صاحب المعرض'])
            ->assertOk()
            ->assertJsonPath('data.name', 'أحمد صاحب المعرض');

        $create = $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings', [
                'type' => 'car',
                'brand_id' => $brandId,
                'model_id' => $modelId,
                'governorate_id' => $governorateId,
                'area_id' => $areaId,
                'color_id' => $optionId('colors'),
                'body_type_id' => $optionId('body_types'),
                'fuel_type_id' => $optionId('fuel_types'),
                'transmission_id' => $optionId('transmissions'),
                'condition_id' => $optionId('listing_conditions'),
                'year' => $year,
                'price' => 350000,
                'mileage' => 45000,
                'title' => 'تويوتا كورولا موديل حديث بحالة ممتازة',
                'description' => 'سيارة بحالة ممتازة، صيانة دورية، بدون حوادث، مكيف يعمل بشكل جيد جداً.',
                'plate_number' => 'ABC1234',
                'vin' => 'WVWZZZ1JZXW000001',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.plate_masked', '•••• 1234');

        $publicId = (string) $create->json('data.id');
        $listing = Listing::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertStringNotContainsString('ABC1234', $create->getContent());
        $this->assertStringNotContainsString('WVWZZZ1JZXW000001', $create->getContent());

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/submit')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['fields' => ['images']]]);

        Queue::fake();

        $upload = $this->withHeaders($headers)
            ->post('/api/v1/my/listings/'.$publicId.'/images', [
                'image' => UploadedFile::fake()->createWithContent(
                    'car.png',
                    (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z1ZkAAAAASUVORK5CYII='),
                ),
            ], ['Accept' => 'application/json'])
            ->assertStatus(202)
            ->assertJsonPath('data.processing_status', 'pending');

        Queue::assertPushed(ProcessListingImageJob::class);
        $uploadedImageId = (string) $upload->json('data.id');

        $this->assertDatabaseHas('listing_images', [
            'public_id' => $uploadedImageId,
            'listing_id' => $listing->id,
            'processing_status' => 'pending',
        ]);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/my/listings/'.$publicId.'/images/'.$uploadedImageId)
            ->assertNoContent();

        $this->assertSoftDeleted('listing_images', ['public_id' => $uploadedImageId]);

        $this->makeReadyImages($listing, 5);

        $ownerView = $this->withHeaders($headers)
            ->getJson('/api/v1/my/listings/'.$publicId)
            ->assertOk()
            ->assertJsonCount(5, 'data.images');
        $imageIds = array_values((array) collect($ownerView->json('data.images'))->pluck('id')->all());
        $reversed = array_reverse($imageIds);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/my/listings/'.$publicId.'/images/reorder', ['image_ids' => $reversed])
            ->assertOk()
            ->assertJsonPath('data.images.0.id', $reversed[0]);

        $newPrimary = $reversed[1];
        $this->withHeaders($headers)
            ->putJson('/api/v1/my/listings/'.$publicId.'/images/'.$newPrimary.'/primary')
            ->assertOk();

        $this->assertTrue(ListingImage::query()->where('public_id', $newPrimary)->firstOrFail()->is_primary);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/my/listings/'.$publicId, [
                'price' => 375000,
                'title' => 'تويوتا كورولا موديل حديث — سعر محدث',
            ])
            ->assertOk()
            ->assertJsonPath('data.price', 375000)
            ->assertJsonPath('data.status', 'draft');

        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $listing->refresh();
        $this->assertSame(ListingStatus::Pending, $listing->status);

        $moderator = Admin::query()->create([
            'name' => 'Moderator',
            'email' => 'mod@example.com',
            'password' => 'password123',
            'role' => AdminRole::Moderator,
            'is_active' => true,
        ]);

        $this->actingAs($moderator, 'admin')
            ->post('/admin/listings/'.$publicId.'/approve', [
                'content_version' => $listing->content_version,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(ListingStatus::Published, $listing->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'listing.approved']);
        $this->app['auth']->forgetGuards();

        $this->withHeaders($headers)
            ->getJson('/api/v1/listings')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $publicId)
            ->assertJsonPath('data.0.is_favourited', false);

        $detail = $this->withHeaders($headers)
            ->getJson('/api/v1/listings/'.$publicId)
            ->assertOk()
            ->assertJsonPath('data.seller.display_name', 'أحمد صاحب المعرض')
            ->assertJsonPath('data.views_count', 1)
            ->assertJsonCount(5, 'data.images');

        $this->assertArrayNotHasKey('plate_number', $detail->json('data'));
        $this->assertArrayNotHasKey('vin', $detail->json('data'));
        $this->assertArrayNotHasKey('phone', $detail->json('data.seller'));
        $this->assertStringNotContainsString($normalizedPhone, $detail->getContent());

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$publicId.'/favourite')
            ->assertStatus(201)
            ->assertJsonPath('data.is_favourited', true);

        $this->withHeaders($headers)
            ->postJson('/api/v1/listings/'.$publicId.'/favourite')
            ->assertOk();

        $this->assertSame(1, (int) $listing->fresh()->favourites_count);

        $this->withHeaders($headers)
            ->getJson('/api/v1/favourites')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $publicId);

        $this->withHeaders($headers)
            ->getJson('/api/v1/listings')
            ->assertOk()
            ->assertJsonPath('data.0.is_favourited', true);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/listings/'.$publicId.'/favourite')
            ->assertNoContent();

        $this->assertSame(0, (int) $listing->fresh()->favourites_count);

        $notifications = $this->withHeaders($headers)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'تمت الموافقة على إعلانك')
            ->assertJsonPath('data.0.status', 'published')
            ->assertJsonPath('data.0.read_at', null);

        $notificationId = (string) $notifications->json('data.0.id');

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

        $createdDevice = $this->withHeaders($headers)
            ->postJson('/api/v1/devices', [
                'platform' => 'ios',
                'token' => 'fcm-ios-token',
                'app_version' => '1.0.0',
            ])
            ->assertStatus(201);
        $deviceId = (string) $createdDevice->json('data.id');

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/devices/'.$deviceId)
            ->assertNoContent();
        $this->assertDatabaseMissing('device_tokens', ['token' => 'fcm-ios-token']);

        $viewer = User::factory()->create(['name' => 'مشترٍ محتمل']);
        $viewerHeaders = $this->authHeaders($viewer);
        $this->app['auth']->forgetGuards();

        $this->withHeaders($viewerHeaders)
            ->postJson('/api/v1/listings/'.$publicId.'/contact')
            ->assertOk()
            ->assertJsonPath('data.phone', $normalizedPhone)
            ->assertJsonPath('data.whatsapp_url', 'https://wa.me/201009876543')
            ->assertJsonPath('data.remaining_today', 29);

        $this->withHeaders($viewerHeaders)
            ->postJson('/api/v1/listings/'.$publicId.'/reports', [
                'reason_code' => 'wrong_info',
                'description' => 'بيانات الإعلان غير مطابقة للواقع',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'open');

        $this->assertDatabaseHas('reports', [
            'listing_id' => $listing->id,
            'reporter_user_id' => $viewer->id,
            'reason_code' => 'wrong_info',
            'status' => 'open',
        ]);

        $this->withHeaders($viewerHeaders)
            ->postJson('/api/v1/events', [
                'events' => [
                    [
                        'name' => 'listing_viewed',
                        'occurred_at' => now()->toIso8601String(),
                        'properties' => [
                            'listing_id' => $publicId,
                            'source' => 'e2e',
                            'phone' => $normalizedPhone,
                        ],
                    ],
                    [
                        'name' => 'app_open',
                        'occurred_at' => now()->toIso8601String(),
                        'properties' => ['platform' => 'android'],
                        'anonymous_id' => 'e2e-anon',
                    ],
                ],
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.accepted', 2);

        $event = AnalyticsEvent::query()->where('event_name', 'listing_viewed')->orderByDesc('id')->firstOrFail();
        $this->assertSame($listing->id, (int) $event->listing_id);
        $this->assertArrayNotHasKey('phone', $event->properties);
        $this->assertSame('e2e', $event->properties['source']);

        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)
            ->postJson('/api/v1/my/listings/'.$publicId.'/sold')
            ->assertOk()
            ->assertJsonPath('data.status', 'sold');

        $this->assertNotNull($listing->fresh()->sold_at);

        $this->getJson('/api/v1/listings/'.$publicId)
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'LISTING_NOT_FOUND');

        $this->withHeaders($headers)
            ->postJson('/api/v1/auth/logout', ['device_token' => 'device-token-mobile'])
            ->assertOk();

        $this->assertDatabaseHas('device_tokens', [
            'token' => 'device-token-mobile',
            'is_active' => false,
        ]);
        $owner = User::query()->where('phone', $normalizedPhone)->firstOrFail();
        $this->assertSame(0, $owner->tokens()->count());

        $this->app['auth']->forgetGuards();

        $this->withHeaders($headers)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'AUTH_REQUIRED');
    }

    public function test_otp_gated_account_deletion_anonymizes_user_and_revokes_access(): void
    {
        $user = User::factory()->create([
            'phone' => '+201055566677',
            'name' => 'صاحب حساب للحذف',
        ]);
        $listing = $this->makeListing($user, ListingStatus::Published);
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)
            ->postJson('/api/v1/auth/account/delete/request')
            ->assertOk();

        $this->assertDatabaseHas('otp_codes', [
            'phone' => '+201055566677',
            'purpose' => 'delete_account',
            'consumed_at' => null,
        ]);

        OtpCode::query()->where('phone', '+201055566677')->delete();
        $this->insertOtp('01055566677', '654321', OtpPurpose::DeleteAccount);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/auth/account', ['code' => '000000'])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/auth/account', ['code' => '654321'])
            ->assertNoContent();

        $fresh = User::withTrashed()->findOrFail($user->id);
        $this->assertTrue($fresh->trashed());
        $this->assertSame('deleted', $fresh->status->value);
        $this->assertNull($fresh->name);
        $this->assertNull($fresh->phone);
        $this->assertNotNull($fresh->anonymized_at);

        $this->assertSoftDeleted('listings', ['id' => $listing->id, 'status' => 'deleted']);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withHeaders($headers)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'AUTH_REQUIRED');
    }
}
