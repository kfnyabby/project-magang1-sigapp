<?php

namespace App\Support;

class PhoneNormalizer
{
    /**
     * Pola regex untuk nomor seluler Indonesia yang valid:
     * Awalan 628 diikuti 8 sampai 12 digit angka.
     */
    public const MOBILE_REGEX = '/^628\d{8,12}$/';

    /**
     * Normalisasi nomor telepon seluler Indonesia.
     * - Hapus spasi, tanda hubung, tanda kurung, dan awalan '+'.
     * - "08..." menjadi "628...".
     * - "62..." tetap.
     * - String kosong / null menjadi null.
     */
    public static function normalizeMobileId(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        // Hapus spasi, tanda hubung, dan tanda kurung
        $cleaned = preg_replace('/[\s\-\(\)]+/', '', $phone);

        // Hapus awalan '+' jika ada
        if (str_starts_with($cleaned, '+')) {
            $cleaned = substr($cleaned, 1);
        }

        if ($cleaned === '') {
            return null;
        }

        // "08..." menjadi "628..."
        if (str_starts_with($cleaned, '08')) {
            $cleaned = '628' . substr($cleaned, 2);
        }

        return $cleaned;
    }

    /**
     * Periksa apakah nomor seluler valid (cocok ^628\d{8,12}$).
     */
    public static function isValid(?string $phone): bool
    {
        if ($phone === null) {
            return false;
        }

        $normalized = self::normalizeMobileId($phone);
        if ($normalized === null) {
            return false;
        }

        return (bool) preg_match(self::MOBILE_REGEX, $normalized);
    }

    /**
     * Alias method untuk isValid.
     */
    public static function isValidMobileId(?string $phone): bool
    {
        return self::isValid($phone);
    }

    /**
     * Masking nomor telepon untuk audit log (hanya 4 digit terakhir, contoh "****7890").
     */
    public static function mask(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        $last4 = substr($phone, -4);
        return '****' . $last4;
    }
}
