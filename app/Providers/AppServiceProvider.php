<?php

namespace App\Providers;

use App\Domain\Auth\Services\LogSmsSender;
use App\Domain\Auth\Services\SmsSender;
use App\Domain\Notifications\Services\FcmPushSender;
use App\Domain\Notifications\Services\LogPushSender;
use App\Domain\Notifications\Services\PushSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SmsSender::class, function (): SmsSender {
            $driver = (string) config('otp.sms_driver', 'log');

            if ($driver === 'log') {
                return new LogSmsSender();
            }

            return $this->app->make($driver);
        });

        $this->app->bind(PushSender::class, function (): PushSender {
            return config('notifications.push_driver', 'log') === 'fcm'
                ? new FcmPushSender()
                : new LogPushSender();
        });
    }

    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $user = $request->user() ?? $request->user('sanctum');

            if ($user !== null) {
                return Limit::perMinute(120)->by('user:'.$user->getKey());
            }

            return Limit::perMinute(60)->by('ip:'.$this->ipHash($request));
        });

        RateLimiter::for('lookups', function (Request $request) {
            return Limit::perMinute(240)->by('lookups:'.$this->ipHash($request));
        });

        RateLimiter::for('events', function (Request $request) {
            $user = $request->user('sanctum');
            $key = $user !== null ? 'user:'.$user->getKey() : 'ip:'.$this->ipHash($request);

            return Limit::perMinute(60)->by('events:'.$key);
        });

        RateLimiter::for('image-upload', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute(20)->by('images:'.($user?->getKey() ?? $this->ipHash($request)));
        });

        RateLimiter::for('account-delete', function (Request $request) {
            $user = $request->user();

            return Limit::perHour(5)->by('account-delete:'.($user?->getKey() ?? $this->ipHash($request)));
        });
    }

    private function ipHash(Request $request): string
    {
        return hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
    }
}
