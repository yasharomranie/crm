<?php

namespace App\Support;

/**
 * Normalising and checking the identifiers a contractor is registered by.
 * Persian/Arabic digits and letters are folded to one spelling first, so the
 * same company typed two ways is recognised as one.
 */
class IranianIdentity
{
    private const DIGITS = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /**
     * Digits only, always Latin ("۱۲۳ ۴۵" -> "12345"); null when nothing is left.
     */
    public static function digits(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', strtr(trim($value), self::DIGITS)) ?? '';

        return $digits === '' ? null : $digits;
    }

    /**
     * A spelling-insensitive key for duplicate detection: Arabic ي/ك become
     * Persian ی/ک, digits become Latin, and spaces, half-spaces, tatweel and
     * diacritics are dropped.
     */
    public static function nameKey(string $name): string
    {
        $key = strtr(trim($name), self::DIGITS + ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه', 'ۀ' => 'ه']);
        $key = preg_replace('/[\s\x{200C}\x{200D}\x{0640}\x{064B}-\x{065F}]+/u', '', $key) ?? $key;

        return mb_strtolower($key);
    }

    /**
     * The 10-digit Iranian national code (کد ملی) with its check digit.
     */
    public static function isValidNationalCode(?string $value): bool
    {
        $code = static::digits($value);

        if ($code === null || strlen($code) !== 10 || count(array_unique(str_split($code))) === 1) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $code[$i] * (10 - $i);
        }

        $remainder = $sum % 11;
        $check = (int) $code[9];

        return $remainder < 2 ? $check === $remainder : $check === 11 - $remainder;
    }

    /**
     * A legal entity's شناسه ملی is 11 digits. Its check digit is not
     * verified here - only the length - so a valid number is never refused.
     */
    public static function isValidLegalNationalId(?string $value): bool
    {
        $id = static::digits($value);

        return $id !== null && strlen($id) === 11;
    }

    /**
     * An Iranian IBAN ("IR" + 24 digits), checked with the standard mod-97 rule.
     */
    public static function normalizeIban(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $iban = strtoupper(preg_replace('/[\s\-]+/', '', strtr(trim($value), self::DIGITS)) ?? '');

        return $iban === '' ? null : $iban;
    }

    public static function isValidIban(?string $value): bool
    {
        $iban = static::normalizeIban($value);

        if ($iban === null || ! preg_match('/^IR\d{24}$/', $iban)) {
            return false;
        }

        $rearranged = substr($iban, 4).'1827'.substr($iban, 2, 2);
        $remainder = 0;

        foreach (str_split($rearranged, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }
}
