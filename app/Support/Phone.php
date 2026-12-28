<?php

namespace App\Support;

final class Phone
{
    /**
     * Normalize user input to E.164, or return null when it is not a valid phone number.
     *
     * Numbers without a leading "+" are treated as Russian: 8XXXXXXXXXX, 7XXXXXXXXXX or XXXXXXXXXX.
     * "+8 9XX XXX-XX-XX" is a Russian mobile number with a mistyped prefix. No country code starts with 89,
     * while other "+8" numbers (Japan, Vietnam, Hong Kong) are valid and stay unchanged.
     */
    public static function normalize(string $input): ?string
    {
        $input = trim($input);

        if (! preg_match('/^\+?[\d\s().-]+$/', $input)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $input);

        if (! str_starts_with($input, '+')) {
            $digits = match (true) {
                strlen($digits) === 10 => '7'.$digits,
                strlen($digits) === 11 && in_array($digits[0], ['7', '8'], true) => '7'.substr($digits, 1),
                default => '',
            };
        }

        if (preg_match('/^89\d{9}$/', $digits)) {
            $digits = '7'.substr($digits, 1);
        }

        if (str_starts_with($digits, '7') && strlen($digits) !== 11) {
            return null;
        }

        return preg_match('/^[1-9]\d{7,14}$/', $digits) ? '+'.$digits : null;
    }

    /** Format a Russian number for display. Other numbers stay as they are. */
    public static function format(string $phone): string
    {
        return preg_replace('/^\+7(\d{3})(\d{3})(\d{2})(\d{2})$/', '+7 $1 $2-$3-$4', self::normalize($phone) ?? $phone);
    }
}
