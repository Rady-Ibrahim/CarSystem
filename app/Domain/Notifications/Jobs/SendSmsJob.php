<?php

namespace App\Domain\Notifications\Jobs;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\SmsSender;
use App\Domain\Notifications\Models\NotificationDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $notificationId,
        public readonly int $userId,
        public readonly string $message,
    ) {
        $this->onQueue((string) config('notifications.queues.sms', 'notifications'));
    }

    public function handle(SmsSender $sender): void
    {
        $existing = NotificationDelivery::query()
            ->where('notification_id', $this->notificationId)
            ->where('channel', 'sms')
            ->first();

        if ($existing !== null && in_array($existing->status, ['sent', 'skipped'], true)) {
            return;
        }

        $delivery = $existing ?? new NotificationDelivery([
            'notification_id' => $this->notificationId,
            'user_id' => $this->userId,
            'channel' => 'sms',
            'status' => 'queued',
        ]);

        $delivery->provider = (string) config('otp.sms_driver', 'log');
        $delivery->attempts = (int) $delivery->attempts + 1;

        $user = User::query()->find($this->userId);

        if ($user === null || ! $user->isActive()) {
            $this->finish($delivery, 'skipped', 'user_inactive');

            return;
        }

        if (! is_string($user->phone) || $user->phone === '') {
            $this->finish($delivery, 'skipped', 'missing_phone');

            return;
        }

        try {
            $sender->send($user->phone, $this->message);
            $this->finish($delivery, 'sent', null);
        } catch (\Throwable) {
            $this->finish($delivery, 'failed', 'sms_send_failed');
        }
    }

    private function finish(NotificationDelivery $delivery, string $status, ?string $errorCode): void
    {
        $delivery->status = $status;
        $delivery->error_code = $errorCode;
        $delivery->sent_at = $status === 'sent' ? now() : null;
        $delivery->save();
    }
}
