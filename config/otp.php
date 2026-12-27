<?php

return [
    'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    'length' => (int) env('OTP_LENGTH', 6),
    'cooldown_seconds' => (int) env('OTP_COOLDOWN_SECONDS', 60),
    'hourly_limit' => (int) env('OTP_HOURLY_LIMIT', 5),
    'daily_limit' => (int) env('OTP_DAILY_LIMIT', 10),
    'ip_hourly_limit' => (int) env('OTP_IP_HOURLY_LIMIT', 30),
    'verify_limit' => (int) env('OTP_VERIFY_LIMIT', 10),
    'verify_window_seconds' => (int) env('OTP_VERIFY_WINDOW_SECONDS', 900),
    'delete_hourly_limit' => (int) env('DELETE_OTP_HOURLY_LIMIT', 3),
    'delete_cooldown_seconds' => (int) env('DELETE_OTP_COOLDOWN_SECONDS', 60),
    'log_codes' => (bool) env('OTP_LOG_CODES', env('APP_ENV', 'production') === 'local'),
    'sms_driver' => env('SMS_DRIVER', 'log'),
];
