<?php

namespace Tests\Feature\Api;

use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Models\OtpCode;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\PhoneNormalizer;
use App\Domain\Auth\Services\SmsSender;
use App\Domain\Listings\Enums\ListingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_health_and_config_endpoints_render_with_etag(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok');

        $this->getJson('/api/v1/app/config')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['feature_flags', 'limits', 'report_reasons', 'supported_mime', 'support'],
            ]);

        $lookups = $this->getJson('/api/v1/lookups/governorates')->assertOk();

        $etag = $lookups->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->getJson('/api/v1/lookups/governorates', ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_lookup_endpoints_return_seeded_catalog(): void
    {
        $this->getJson('/api/v1/lookups/governorates')
            ->assertOk()
            ->assertJsonCount(27, 'data');

        [$brand, $model, $governorate] = $this->catalog();

        $this->getJson('/api/v1/lookups/governorates/'.$governorate->id.'/areas')
            ->assertOk();

        $this->getJson('/api/v1/lookups/brands')
            ->assertOk();

        $this->getJson('/api/v1/lookups/brands/'.$brand->id.'/models')
            ->assertOk()
            ->assertJsonFragment(['id' => $model->id]);

        $this->getJson('/api/v1/lookups/options')
            ->assertOk()
            ->assertJsonStructure(['data' => ['colors', 'body_types', 'fuel_types', 'transmissions', 'listing_conditions']]);
    }

    public function test_otp_request_stores_code_and_enforces_cooldown(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '01001234567'])
            ->assertOk()
            ->assertJsonPath('data.sent', true);

        $normalized = PhoneNormalizer::normalize('01001234567');
        $this->assertDatabaseHas('otp_codes', [
            'phone' => $normalized,
            'purpose' => 'login',
        ]);

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '01001234567'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'OTP_RATE_LIMITED')
            ->assertHeader('Retry-After');
    }

    public function test_failed_otp_delivery_removes_the_pending_code_and_allows_retry(): void
    {
        $phone = '01001234567';
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): void
            {
                throw new \RuntimeException('Simulated SMS provider failure.');
            }
        });

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone])
            ->assertStatus(500)
            ->assertJsonPath('error.code', 'SERVER_ERROR')
            ->assertJsonStructure(['error' => ['request_id']]);

        $this->assertDatabaseMissing('otp_codes', [
            'phone' => PhoneNormalizer::normalize($phone),
            'purpose' => OtpPurpose::Login->value,
        ]);

        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): void {}
        });

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone])
            ->assertOk();

        $this->assertDatabaseHas('otp_codes', [
            'phone' => PhoneNormalizer::normalize($phone),
            'purpose' => OtpPurpose::Login->value,
        ]);
    }

    public function test_otp_verify_creates_user_and_returns_token(): void
    {
        $this->insertOtp('01001234567', '123456');

        $response = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '01001234567',
            'code' => '123456',
            'name' => 'أحمد محمد',
            'device' => ['platform' => 'android', 'token' => 'device-token-1', 'app_version' => '1.0.0'],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user.name', 'أحمد محمد')
            ->assertJsonPath('data.user.phone', '+201001234567')
            ->assertJsonStructure(['data' => ['token', 'token_expires_at', 'user' => ['id', 'phone', 'status']]]);

        $token = $response->json('data.token');

        $this->assertDatabaseHas('users', [
            'phone' => '+201001234567',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('device_tokens', ['token' => 'device-token-1']);
        $this->assertSame(1, OtpCode::query()->whereNotNull('consumed_at')->count());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.phone', '+201001234567')
            ->assertJsonPath('data.listings_count', 0)
            ->assertJsonPath('data.favourites_count', 0);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/users/me', ['name' => 'اسم جديد'])
            ->assertOk()
            ->assertJsonPath('data.name', 'اسم جديد');
    }

    public function test_otp_verify_rejects_wrong_codes_and_exhausts_attempts(): void
    {
        $this->insertOtp('01001234567', '123456');

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01001234567', 'code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'OTP_INVALID');

        $this->assertSame(1, OtpCode::query()->firstOrFail()->attempts);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_otp_verify_blocks_suspended_account(): void
    {
        $user = User::factory()->suspended()->create(['phone' => '+201001234567']);
        $this->insertOtp('01001234567', '123456');

        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '01001234567',
            'code' => '123456',
        ])->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame('suspended', $user->fresh()->status->value);
    }

    public function test_otp_verify_rejects_expired_code(): void
    {
        $this->insertOtp('01001234567', '123456', overrides: ['expires_at' => now()->subMinute()]);

        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '01001234567',
            'code' => '123456',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'OTP_EXPIRED');
    }

    public function test_unauthenticated_requests_receive_auth_required(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'AUTH_REQUIRED');

        $this->getJson('/api/v1/my/listings')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'AUTH_REQUIRED');
    }

    public function test_suspended_user_token_is_rejected(): void
    {
        $user = User::factory()->suspended()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withHeaders($headers)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_delete_account_flow_anonymizes_user_and_deletes_listings(): void
    {
        $user = User::factory()->create([
            'phone' => '+201001234567',
            'name' => 'صاحب حساب',
        ]);
        $listing = $this->makeListing($user, ListingStatus::Published);
        $headers = $this->authHeaders($user);

        $this->insertOtp('01001234567', '654321', OtpPurpose::DeleteAccount);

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
            ->assertStatus(401);
    }
}
