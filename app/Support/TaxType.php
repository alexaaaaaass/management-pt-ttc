<?php

namespace App\Support;

use InvalidArgumentException;

final class TaxType
{
    public const PPN = 'PPN';

    public const NON_PPN = 'NON_PPN';

    public const DEFAULT = self::PPN;

    /**
     * Normalisasi nilai tax_type agar selalu bernilai 'PPN' atau 'NON_PPN'.
     */
    public static function normalize(?string $value, string $default = self::DEFAULT): string
    {
        if ($value === null || trim($value) === '') {
            return $default;
        }

        $upper = strtoupper(str_replace(['-', ' '], '_', trim($value)));

        if (in_array($upper, ['NON_PPN', 'NONPPN', 'NO_PPN', 'TANPA_PPN', '0'], true)) {
            return self::NON_PPN;
        }

        if (in_array($upper, ['PPN', 'TAX', 'PKP', '1', '11'], true)) {
            return self::PPN;
        }

        return $default;
    }

    /**
     * Validasi ketat nilai tax_type pada layer Service / Database.
     */
    public static function assertValid(?string $value): string
    {
        $normalized = self::normalize($value, '');
        if (! in_array($normalized, [self::PPN, self::NON_PPN], true)) {
            throw new InvalidArgumentException("Status pajak (tax_type) tidak valid: '{$value}'. Gunakan 'PPN' atau 'NON_PPN'.");
        }

        return $normalized;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::PPN     => 'PPN (Berfaktur Pajak / 11%)',
            self::NON_PPN => 'Non-PPN (Tanpa PPN / 0%)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function shortOptions(): array
    {
        return [
            self::PPN     => 'PPN',
            self::NON_PPN => 'Non-PPN',
        ];
    }

    public static function label(?string $value): string
    {
        return self::normalize($value) === self::NON_PPN ? 'Non-PPN' : 'PPN';
    }

    public static function badgeColor(?string $value): string
    {
        return self::normalize($value) === self::NON_PPN ? 'warning' : 'info';
    }

    public static function defaultPpnRate(?string $value): float
    {
        return self::normalize($value) === self::NON_PPN ? 0.0 : 11.0;
    }

    public static function isPpn(?string $value): bool
    {
        return self::normalize($value) === self::PPN;
    }

    public static function isNonPpn(?string $value): bool
    {
        return self::normalize($value) === self::NON_PPN;
    }
}
