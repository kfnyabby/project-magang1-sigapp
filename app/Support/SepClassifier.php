<?php

namespace App\Support;

class SepClassifier
{
    public const JENIS_VALID = 'valid';
    public const JENIS_RAWAT_INAP = 'rawat_inap';
    public const JENIS_TIDAK_VALID = 'tidak_valid';

    /**
     * Classify SEP number into valid, rawat_inap, or tidak_valid.
     */
    public static function classify(?string $sep): string
    {
        if ($sep === null) {
            return self::JENIS_TIDAK_VALID;
        }

        $trimmed = trim($sep);

        if ($trimmed === '') {
            return self::JENIS_TIDAK_VALID;
        }

        if (preg_match('/^PASIENRAWATINAP/i', $trimmed)) {
            return self::JENIS_RAWAT_INAP;
        }

        if (preg_match('/^\d{4}R\d{7}V\d{6}$/i', $trimmed)) {
            return self::JENIS_VALID;
        }

        return self::JENIS_TIDAK_VALID;
    }

    /**
     * Helper to check if SEP is valid.
     */
    public static function isValid(?string $sep): bool
    {
        return self::classify($sep) === self::JENIS_VALID;
    }
}
