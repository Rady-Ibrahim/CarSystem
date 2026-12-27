<?php

namespace App\Domain\Auth\Services;

final class PhoneNormalizer
{
    public static function normalize(string $phone): ?string
    {
        $value = trim($phone);
        $value = preg_replace('/[\s\-().]+/', '', $value) ?? '';

        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        }

        if (str_starts_with($value, '+20')) {
            $national = substr($value, 3);
        } elseif (str_starts_with($value, '20') && strlen($value) === 12) {
            $national = substr($value, 2);
        } elseif (str_starts_with($value, '0') && strlen($value) === 11) {
            $national = substr($value, 1);
        } elseif (str_starts_with($value, '1') && strlen($value) === 10) {
            $national = $value;
        } else {
            return null;
        }

        if (! preg_match('/^1[0125][0-9]{8}$/', $national)) {
            return null;
        }

        return '+20'.$national;
    }

    public static function hash(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        return hash_hmac('sha256', $phone, (string) config('app.key'));
    }
}
