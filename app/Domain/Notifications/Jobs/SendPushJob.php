<?php

namespace App\Domain\Notifications\Jobs;

use App\Domain\Admin\Services\FeatureFlagService;
use App\Domain\Auth\Models\DeviceToken;
use App\Domain\Auth\Models\User;
use App\Domain\Notifications\Exceptions\InvalidDeviceTokenException;
use App\Domain\Notifications\Models\NotificationDelivery;
use App\Domain\Notifications\Services\PushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $notificationId,
        public readonly int $userId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {
        $this->onQueue((string) config('notifications.queues.push', 'notifications'));
    }

    public function handle(PushSender $sender, FeatureFlagService $features): void
    {
        $existing = NotificationDelivery::query()
            ->where('notification_id', $this->notificationId)
            ->where('channel', 'push')
            ->first();

        if ($existing !== null && in_array($existing->status, ['sent', 'skipped'], true)) {
            return;
        }

        $delivery = $existing ?? new NotificationDelivery([
            'notification_id' => $this->notificationId,
            'user_id' => $this->userId,
            'channel' => 'push',
            'status' => 'queued',
        ]);

        $delivery->provider = (string) config('notifications.push_driver', 'log');
        $delivery->attempts = (int) $delivery->attempts + 1;

        $user = User::query()->find($this->userId);

        if ($user === null || ! $user->isActive()) {
            $this->finish($delivery, 'skipped', 'user_inactive');

            return;
        }

        if (! $features->enabled('push_notifications_enabled')) {
            $this->finish($delivery, 'skipped', 'feature_disabled');

            return;
        }

        if (! $user->push_enabled) {
            $this->finish($delivery, 'skipped', 'push_disabled');

            return;
        }

        $devices = DeviceToken::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->get();

        if ($devices->isEmpty()) {
            $this->finish($delivery, 'skipped', 'no_active_devices');

            return;
        }

        $sent = 0;
        $failed = 0;
        $errorCode = null;
        $providerMessageId = null;

        foreach ($devices as $device) {
            try {
                $messageId = $sender->send($device, $this->title, $this->body, $this->data);
                $sent++;
                $providerMessageId ??= $messageId;
            } catch (InvalidDeviceTokenException) {
                $device->forceFill(['is_active' => false])->save();
                $failed++;
                $errorCode ??= 'invalid_device_token';
            } catch (\Throwable $e) {
                $failed++;
                $errorCode ??= 'push_send_failed';

                Log::warning('push_send_failed', [
                    'notification_id' => $this->notificationId,
                    'user_id' => $this->userId,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        if ($sent > 0) {
            $delivery->provider_message_id = $providerMessageId;
            $this->finish($delivery, 'sent', null);

            return;
        }

        $this->finish($delivery, 'failed', $errorCode ?? 'push_send_failed');
    }

    private function finish(NotificationDelivery $delivery, string $status, ?string $errorCode): void
    {
        $delivery->status = $status;
        $delivery->error_code = $errorCode;
        $delivery->sent_at = $status === 'sent' ? now() : null;
        $delivery->save();
    }
}
