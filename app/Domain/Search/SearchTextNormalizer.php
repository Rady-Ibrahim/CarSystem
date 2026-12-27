<?php

namespace App\Domain\Search;

final class SearchTextNormalizer
{
    public static function normalize(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
            if ($normalized !== false) {
                $text = $normalized;
            }
        }

        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $text) ?? $text;
        $text = str_replace("\u{0640}", '', $text);

        $text = strtr($text, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ٱ' => 'ا',
            'ى' => 'ي',
            'ة' => 'ه',
            'ؤ' => 'و',
            'ئ' => 'ي',
            'ء' => '',
            'ک' => 'ك',
            'ی' => 'ي',
            '٠' => '0',
            '١' => '1',
            '٢' => '2',
            '٣' => '3',
            '٤' => '4',
            '٥' => '5',
            '٦' => '6',
            '٧' => '7',
            '٨' => '8',
            '٩' => '9',
            '۰' => '0',
            '۱' => '1',
            '۲' => '2',
            '۳' => '3',
            '۴' => '4',
            '۵' => '5',
            '۶' => '6',
            '۷' => '7',
            '۸' => '8',
            '۹' => '9',
        ]);

        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * @return array<int, string>
     */
    public static function tokens(string $query): array
    {
        $normalized = self::normalize($query);

        if (mb_strlen($normalized) < 2) {
            return [];
        }

        $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = array_values(array_filter($tokens, fn (string $token) => mb_strlen($token) >= 2));

        return array_slice($tokens, 0, 8);
    }

    public static function booleanQuery(string $query): string
    {
        $tokens = self::tokens($query);

        $prepared = [];

        foreach ($tokens as $token) {
            $safe = str_replace(['+', '-', '>', '<', '(', ')', '~', '*', '"', '@', '\\'], '', $token);
            if ($safe === '') {
                continue;
            }
            $prepared[] = '+"'.$safe.'"';
        }

        return implode(' ', $prepared);
    }
}
