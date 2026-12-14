<?php

namespace App\Support;

/**
 * Mozambican mobile numbers.
 *
 * Every phone number is stored in E.164 format (+258 followed by 9 digits) so
 * that "84 123 4567", "841234567", "+258 84 123 4567" and "00258841234567"
 * all end up as the same account. Only mobile ranges are accepted
 * (82–87), because the number is used to receive SMS codes.
 */
final class PhoneNumber
{
    public const COUNTRY_CODE = '258';

    /** Mobile network prefixes in Mozambique (Tmcel, Vodacom, Movitel). */
    public const MOBILE_PREFIXES = ['82', '83', '84', '85', '86', '87'];

    /**
     * Returns the number in E.164 format, or null when it is not a valid
     * Mozambican mobile number.
     */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($digits, '00'.self::COUNTRY_CODE)) {
            $digits = substr($digits, 2 + strlen(self::COUNTRY_CODE));
        } elseif (str_starts_with($digits, self::COUNTRY_CODE) && strlen($digits) === 12) {
            $digits = substr($digits, strlen(self::COUNTRY_CODE));
        }

        if (strlen($digits) !== 9 || ! in_array(substr($digits, 0, 2), self::MOBILE_PREFIXES, true)) {
            return null;
        }

        return '+'.self::COUNTRY_CODE.$digits;
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    /**
     * Hides the middle digits so the number can appear in logs and support
     * screens without exposing it: +258 84 *** **67.
     */
    public static function mask(string $e164): string
    {
        $local = substr($e164, -9);

        return '+'.self::COUNTRY_CODE.' '.substr($local, 0, 2).' *** **'.substr($local, -2);
    }
}
