<?php

namespace App\Domain\Auth\Services;

use App\Domain\Admin\Services\SettingsService;
use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Enums\UserStatus;
use App\Domain\Auth\Models\OtpCode;
use App\Domain\Auth\Models\User;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class OtpService
{
    public function __construct(
        private readonly SmsSender $sms,
        private readonly AnalyticsRecorder $analytics,
        private readonly SettingsService $settings,
    ) {}

    public function request(string $rawPhone, OtpPurpose $purpose, ?string $ip = null, ?int $userId = null): void
    {
        $phone = $this->normalizeOrFail($rawPhone);
        $now = now();
        $isDelete = $purpose === OtpPurpose::DeleteAccount;
        $cooldown = $isDelete
            ? $this->limit('delete_otp_cooldown_seconds', (int) config('otp.delete_cooldown_seconds', 60))
            : $this->limit('otp_cooldown_seconds', (int) config('otp.cooldown_seconds', 60));
        $hourly = $isDelete
            ? $this->limit('delete_otp_hourly_limit', (int) config('otp.delete_hourly_limit', 3))
            : $this->limit('otp_hourly_limit', (int) config('otp.hourly_limit', 5));
        $daily = $this->limit('otp_daily_limit', (int) config('otp.daily_limit', 10));
        $ipHourly = $this->limit('otp_ip_hourly_limit', (int) config('otp.ip_hourly_limit', 30));
        $ipHash = $this->ipHash($ip);

        $code = $this->generateCode();
        $codeHash = $this->hashCode($code);
        $ttl = $isDelete
            ? $this->limit('delete_otp_ttl_seconds', (int) config('otp.delete_ttl_seconds', (int) config('otp.ttl_seconds', 300)))
            : $this->limit('otp_ttl_seconds', (int) config('otp.ttl_seconds', 300));

        $otpCode = DB::transaction(function () use ($phone, $purpose, $now, $cooldown, $hourly, $daily, $ipHourly, $ipHash, $codeHash, $ttl): OtpCode {
            $latest = OtpCode::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose->value)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($latest && $latest->created_at !== null) {
                $availableAt = $latest->created_at->getTimestamp() + $cooldown;

                if ($now->getTimestamp() < $availableAt) {
                    $this->rateLimited($availableAt - $now->getTimestamp());
                }
            }

            $hourStart = $now->copy()->subHour();
            $hourCount = OtpCode::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose->value)
                ->where('created_at', '>=', $hourStart)
                ->count();

            if ($hourCount >= $hourly) {
                $oldest = OtpCode::query()
                    ->where('phone', $phone)
                    ->where('purpose', $purpose->value)
                    ->where('created_at', '>=', $hourStart)
                    ->min('created_at');

                $this->rateLimited(max(1, strtotime((string) $oldest) + 3600 - $now->getTimestamp()));
            }

            if ($purpose !== OtpPurpose::DeleteAccount) {
                $dayStart = $now->copy()->subDay();
                $dayCount = OtpCode::query()
                    ->where('phone', $phone)
                    ->where('purpose', $purpose->value)
                    ->where('created_at', '>=', $dayStart)
                    ->count();

                if ($dayCount >= $daily) {
                    $oldest = OtpCode::query()
                        ->where('phone', $phone)
                        ->where('purpose', $purpose->value)
                        ->where('created_at', '>=', $dayStart)
                        ->min('created_at');

                    $this->rateLimited(max(1, strtotime((string) $oldest) + 86400 - $now->getTimestamp()));
                }
            }

            if ($ipHash !== null) {
                $ipCount = OtpCode::query()
                    ->where('ip_hash', $ipHash)
                    ->where('created_at', '>=', $hourStart)
                    ->count();

                if ($ipCount >= $ipHourly) {
                    $oldest = OtpCode::query()
                        ->where('ip_hash', $ipHash)
                        ->where('created_at', '>=', $hourStart)
                        ->min('created_at');

                    $this->rateLimited(max(1, strtotime((string) $oldest) + 3600 - $now->getTimestamp()));
                }
            }

            OtpCode::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => $now]);

            return OtpCode::query()->create([
                'phone' => $phone,
                'purpose' => $purpose,
                'code_hash' => $codeHash,
                'attempts' => 0,
                'expires_at' => $now->copy()->addSeconds($ttl),
                'ip_hash' => $ipHash,
            ]);
        });

        $message = $purpose === OtpPurpose::DeleteAccount
            ? "رمز تأكيد حذف حسابك في CarSystem هو: {$code}. صالح لمدة ".(int) ceil($ttl / 60).' دقائق.'
            : "رمز التحقق الخاص بك في CarSystem هو: {$code}. صالح لمدة ".(int) ceil($ttl / 60).' دقائق.';

        try {
            $this->sms->send($phone, $message);
        } catch (\Throwable $e) {
            try {
                DB::transaction(fn (): int => OtpCode::query()
                    ->whereKey($otpCode->getKey())
                    ->delete());
            } catch (\Throwable $cleanupError) {
                throw new \RuntimeException('OTP delivery failed and pending code cleanup failed.', 0, $cleanupError);
            }

            throw $e;
        }

        if (config('otp.log_codes') && ! app()->isProduction()) {
            Log::debug('[OTP-DEV] code generated', ['purpose' => $purpose->value, 'code' => $code]);
        }

        $this->analytics->record('user_otp_requested', $userId, properties: ['purpose' => $purpose->value]);
    }

    /**
     * @return array{user: User, created: bool}
     */
    public function verify(string $rawPhone, string $code, OtpPurpose $purpose, ?string $name = null, ?string $ip = null): array
    {
        $phone = $this->normalizeOrFail($rawPhone);
        $code = trim($code);
        $ipHash = $this->ipHash($ip);

        $key = 'otp:verify:'.hash('sha256', $phone.'|'.($ipHash ?? '').'|'.$purpose->value);
        $maxVerify = (int) config('otp.verify_limit', 10);
        $window = (int) config('otp.verify_window_seconds', 900);

        if (RateLimiter::tooManyAttempts($key, $maxVerify)) {
            $this->rateLimited(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, $window);

        $maxAttempts = $this->limit('otp_max_attempts', (int) config('otp.max_attempts', 5));

        $result = DB::transaction(function () use ($phone, $code, $purpose, $name, $maxAttempts): array {
            $otp = OtpCode::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose->value)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $otp) {
                return ['error' => ErrorCode::OTP_INVALID];
            }

            if ($otp->consumed_at !== null) {
                return ['error' => ErrorCode::OTP_EXPIRED];
            }

            if ($otp->expires_at->isPast()) {
                $otp->forceFill(['consumed_at' => now()])->save();

                return ['error' => ErrorCode::OTP_EXPIRED];
            }

            if ($otp->attempts >= $maxAttempts) {
                $otp->forceFill(['consumed_at' => now()])->save();

                return ['error' => ErrorCode::OTP_ATTEMPTS_EXCEEDED];
            }

            if (! hash_equals($otp->code_hash, $this->hashCode($code))) {
                $otp->attempts = $otp->attempts + 1;

                if ($otp->attempts >= $maxAttempts) {
                    $otp->consumed_at = now();
                    $otp->save();

                    return ['error' => ErrorCode::OTP_ATTEMPTS_EXCEEDED];
                }

                $otp->save();

                return ['error' => ErrorCode::OTP_INVALID];
            }

            $otp->forceFill(['consumed_at' => now()])->save();

            $user = User::query()->where('phone', $phone)->first();

            if ($user !== null && $user->status === UserStatus::Suspended) {
                return ['error' => ErrorCode::ACCOUNT_SUSPENDED];
            }

            if ($user !== null && $user->status === UserStatus::Deleted) {
                $user = null;
            }

            if ($purpose === OtpPurpose::DeleteAccount) {
                if ($user === null) {
                    return ['error' => ErrorCode::OTP_INVALID];
                }

                return ['user' => $user, 'created' => false];
            }

            $created = false;

            if ($user === null) {
                $user = User::query()->create([
                    'phone' => $phone,
                    'phone_hash' => PhoneNormalizer::hash($phone),
                    'phone_verified_at' => now(),
                    'name' => is_string($name) && trim($name) !== '' ? trim($name) : null,
                    'status' => UserStatus::Active,
                    'push_enabled' => true,
                ]);
                $created = true;
            } else {
                if ($user->phone_verified_at === null) {
                    $user->phone_verified_at = now();
                }
                if (is_string($name) && trim($name) !== '' && ($user->name === null || $user->name === '')) {
                    $user->name = trim($name);
                }
                $user->save();
            }

            $user->forceFill(['last_active_at' => now()])->save();

            return ['user' => $user, 'created' => $created];
        });

        if (isset($result['error'])) {
            throw new DomainException($result['error']);
        }

        return $result;
    }

    public function normalizeOrFail(string $rawPhone): string
    {
        $phone = PhoneNormalizer::normalize($rawPhone);

        if ($phone === null) {
            throw DomainException::validation(['phone' => ['رقم الهاتف غير صحيح.']]);
        }

        return $phone;
    }

    public function ipHash(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        return hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    private function limit(string $key, int $default): int
    {
        $all = $this->settings->all();

        return array_key_exists($key, $all) ? (int) $all[$key] : $default;
    }

    private function generateCode(): string
    {
        $length = max(4, (int) config('otp.length', 6));
        $max = (10 ** $length) - 1;

        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function rateLimited(int $retryAfter): never
    {
        $retryAfter = max(1, $retryAfter);

        throw new DomainException(
            ErrorCode::OTP_RATE_LIMITED,
            headers: ['Retry-After' => (string) $retryAfter],
            retryAfter: $retryAfter,
        );
    }
}
