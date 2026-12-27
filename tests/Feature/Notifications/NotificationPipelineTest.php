<?php

namespace Tests\Feature\Notifications;

use App\Domain\Admin\Services\FeatureFlagService;
use App\Domain\Auth\Models\DeviceToken;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\SmsSender;
use App\Domain\Notifications\Exceptions\InvalidDeviceTokenException;
use App\Domain\Notifications\Jobs\SendPushJob;
use App\Domain\Notifications\Jobs\SendSmsJob;
use App\Domain\Notifications\Models\NotificationDelivery;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Notifications\Services\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class NotificationPipelineTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_listing_status_notification_writes_in_app_and_sends_push(): void
    {
        $user = User::factory()->create(['push_enabled' => true]);
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => 'device-ok',
            'is_active' => true,
        ]);

        $id = app(NotificationService::class)->listingStatusChanged(
            $user,
            'تمت الموافقة على إعلانك',
            'إعلانك أصبح منشوراً الآن.',
            '01LISTINGPUBLICID000000001',
            'published',
            'approved',
        );

        $this->assertNotNull($id);
        $this->assertDatabaseHas('notifications', ['id' => $id, 'notifiable_id' => $user->id]);
        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $id,
            'user_id' => $user->id,
            'channel' => 'push',
            'status' => 'sent',
            'attempts' => 1,
        ]);
    }

    public function test_push_is_skipped_when_disabled_or_no_devices_or_feature_off(): void
    {
        $service = app(NotificationService::class);

        $noDevices = User::factory()->create(['push_enabled' => true]);
        $id = $service->listingStatusChanged($noDevices, 'عنوان', 'نص');
        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $id,
            'channel' => 'push',
            'status' => 'skipped',
            'error_code' => 'no_active_devices',
        ]);

        $disabled = User::factory()->create(['push_enabled' => false]);
        DeviceToken::query()->create([
            'user_id' => $disabled->id,
            'platform' => 'android',
            'token' => 'device-disabled',
            'is_active' => true,
        ]);
        $id = $service->listingStatusChanged($disabled, 'عنوان', 'نص');
        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $id,
            'channel' => 'push',
            'status' => 'skipped',
            'error_code' => 'push_disabled',
        ]);

        app(FeatureFlagService::class)->set('push_notifications_enabled', false);

        $featureOff = User::factory()->create(['push_enabled' => true]);
        DeviceToken::query()->create([
            'user_id' => $featureOff->id,
            'platform' => 'ios',
            'token' => 'device-feature-off',
            'is_active' => true,
        ]);
        $id = $service->listingStatusChanged($featureOff, 'عنوان', 'نص');
        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $id,
            'channel' => 'push',
            'status' => 'skipped',
            'error_code' => 'feature_disabled',
        ]);
    }

    public function test_push_job_is_idempotent_and_disables_invalid_tokens(): void
    {
        $user = User::factory()->create(['push_enabled' => true]);
        $good = DeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => 'good-token',
            'is_active' => true,
        ]);
        $bad = DeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'ios',
            'token' => 'bad-token',
            'is_active' => true,
        ]);

        $sender = new class implements PushSender
        {
            public int $calls = 0;

            public function send(DeviceToken $device, string $title, string $body, array $data = []): ?string
            {
                $this->calls++;

                if ($device->token === 'bad-token') {
                    throw new InvalidDeviceTokenException('UNREGISTERED');
                }

                return 'projects/test/messages/1';
            }
        };
        $this->app->instance(PushSender::class, $sender);

        $notificationId = (string) Str::uuid();
        $job = new SendPushJob($notificationId, $user->id, 'عنوان', 'نص');

        $job->handle($sender, app(FeatureFlagService::class));

        $this->assertSame(2, $sender->calls);
        $this->assertFalse($bad->fresh()->is_active);
        $this->assertTrue($good->fresh()->is_active);
        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $notificationId,
            'status' => 'sent',
            'provider_message_id' => 'projects/test/messages/1',
            'attempts' => 1,
        ]);

        $job->handle($sender, app(FeatureFlagService::class));
        $this->assertSame(2, $sender->calls);
        $this->assertSame(1, (int) NotificationDelivery::query()->where('notification_id', $notificationId)->value('attempts'));
    }

    public function test_push_failure_is_recorded_without_throwing(): void
    {
        $user = User::factory()->create(['push_enabled' => true]);
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'token' => 'token',
            'is_active' => true,
        ]);

        $sender = new class implements PushSender
        {
            public function send(DeviceToken $device, string $title, string $body, array $data = []): ?string
            {
                throw new \RuntimeException('boom');
            }
        };
        $this->app->instance(PushSender::class, $sender);

        $id = app(NotificationService::class)->listingStatusChanged($user, 'عنوان', 'نص');

        $this->assertDatabaseHas('notifications', ['id' => $id]);
        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $id,
            'channel' => 'push',
            'status' => 'failed',
            'error_code' => 'push_send_failed',
        ]);
    }

    public function test_sms_job_is_idempotent_and_only_sent_when_requested(): void
    {
        $sent = [];
        $sender = new class($sent) implements SmsSender
        {
            /** @var array<int, array{phone: string, message: string}> */
            public array $messages = [];

            public function __construct(array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->messages[] = ['phone' => $phone, 'message' => $message];
            }
        };
        $this->app->instance(SmsSender::class, $sender);

        $user = User::factory()->create(['phone' => '+201012345678']);
        $service = app(NotificationService::class);

        $noSms = $service->listingStatusChanged($user, 'عنوان', 'نص');
        $this->assertSame(0, NotificationDelivery::query()->where('channel', 'sms')->count());
        $this->assertDatabaseMissing('notification_deliveries', ['notification_id' => $noSms, 'channel' => 'sms']);

        $withSms = $service->listingStatusChanged($user, 'عنوان', 'نص', null, null, null, true, 'رسالة SMS');
        $this->assertCount(1, $sender->messages);
        $this->assertSame('رسالة SMS', $sender->messages[0]['message']);
        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $withSms,
            'channel' => 'sms',
            'status' => 'sent',
            'attempts' => 1,
        ]);

        (new SendSmsJob($withSms, $user->id, 'رسالة SMS'))->handle($sender);
        $this->assertCount(1, $sender->messages);
        $this->assertSame(1, (int) NotificationDelivery::query()->where('notification_id', $withSms)->where('channel', 'sms')->value('attempts'));
    }

    public function test_suspended_or_deleted_users_are_skipped(): void
    {
        $suspended = User::factory()->suspended()->create();
        $this->assertNull(app(NotificationService::class)->listingStatusChanged($suspended, 'عنوان', 'نص'));
        $this->assertDatabaseCount('notifications', 0);

        $job = new SendSmsJob((string) Str::uuid(), $suspended->id, 'رسالة');
        $job->handle(app(SmsSender::class));

        $this->assertDatabaseHas('notification_deliveries', [
            'notification_id' => $job->notificationId,
            'channel' => 'sms',
            'status' => 'skipped',
            'error_code' => 'user_inactive',
        ]);
    }
}
