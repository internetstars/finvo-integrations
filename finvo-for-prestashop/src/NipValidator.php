<?php
/**
 * Copyright since 2026 Finvo
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the GNU General Public License (GPL 2.0)
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @author    Finvo <support@finvo.pl>
 * @copyright Since 2026 Finvo
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License (GPL 2.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class FinvoPsNipValidator
{
    private const EU_PATTERNS = [
        'AT' => '~^ATU\d{8}$~',
        'BE' => '~^BE0?\d{9,10}$~',
        'BG' => '~^BG\d{9,10}$~',
        'CY' => '~^CY\d{8}[A-Z]$~',
        'CZ' => '~^CZ\d{8,10}$~',
        'DE' => '~^DE\d{9}$~',
        'DK' => '~^DK\d{8}$~',
        'EE' => '~^EE\d{9}$~',
        'EL' => '~^EL\d{9}$~',
        'ES' => '~^ES[A-Z0-9]\d{7}[A-Z0-9]$~',
        'FI' => '~^FI\d{8}$~',
        'FR' => '~^FR[A-HJ-NP-Z0-9]{2}\d{9}$~',
        'HR' => '~^HR\d{11}$~',
        'HU' => '~^HU\d{8}$~',
        'IE' => '~^IE(?:\d{7}[A-W]{1,2}|\d[A-Z+*]\d{5}[A-W])$~',
        'IT' => '~^IT\d{11}$~',
        'LT' => '~^LT(?:\d{9}|\d{12})$~',
        'LU' => '~^LU\d{8}$~',
        'LV' => '~^LV\d{11}$~',
        'MT' => '~^MT\d{8}$~',
        'NL' => '~^NL\d{9}B\d{2}$~',
        'PT' => '~^PT\d{9}$~',
        'RO' => '~^RO\d{2,10}$~',
        'SE' => '~^SE\d{12}$~',
        'SI' => '~^SI\d{8}$~',
        'SK' => '~^SK\d{10}$~',
        'XI' => '~^XI(?:\d{9}|\d{12}|GD\d{3}|HA\d{3})$~',
    ];

    public static function normalize(string $raw): string
    {
        $upper = strtoupper(trim($raw));
        $cleaned = preg_replace('~[\s.\-]+~', '', $upper);

        return is_string($cleaned) ? $cleaned : '';
    }

    public static function isValidPolishNip(string $raw): bool
    {
        $normalized = self::normalize($raw);
        if (str_starts_with($normalized, 'PL')) {
            $normalized = substr($normalized, 2);
        }

        if (1 !== preg_match('~^\d{10}$~', $normalized)) {
            return false;
        }

        if ('0000000000' === $normalized) {
            return false;
        }

        $weights = [6, 5, 7, 2, 3, 4, 5, 6, 7];
        $sum = 0;

        for ($i = 0; $i < 9; ++$i) {
            $sum += ((int) $normalized[$i]) * $weights[$i];
        }

        $checkDigit = $sum % 11;
        if (10 === $checkDigit) {
            return false;
        }

        return $checkDigit === (int) $normalized[9];
    }

    public static function isValidEuVat(string $raw): bool
    {
        $normalized = self::normalize($raw);
        if (strlen($normalized) < 4) {
            return false;
        }

        $prefix = substr($normalized, 0, 2);
        if ('PL' === $prefix) {
            return self::isValidPolishNip(substr($normalized, 2));
        }

        if (!isset(self::EU_PATTERNS[$prefix])) {
            return false;
        }

        return 1 === preg_match(self::EU_PATTERNS[$prefix], $normalized);
    }

    public static function isValid(string $raw, string $country = 'PL'): bool
    {
        $normalized = self::normalize($raw);
        if ('' === $normalized) {
            return false;
        }

        $countryCode = strtoupper(trim($country));

        if (1 === preg_match('~^[A-Z]{2}~', $normalized)) {
            $prefix = substr($normalized, 0, 2);
            if ('PL' === $prefix) {
                return self::isValidPolishNip($normalized);
            }

            return self::isValidEuVat($normalized);
        }

        if ('PL' === $countryCode || '' === $countryCode) {
            return self::isValidPolishNip($normalized);
        }

        if (1 === preg_match('~^[A-Z]{2}$~', $countryCode)) {
            return self::isValidEuVat($countryCode . $normalized);
        }

        return false;
    }

    public static function getEuCountryCodes(): array
    {
        $codes = array_keys(self::EU_PATTERNS);
        $codes[] = 'PL';

        return $codes;
    }
}
