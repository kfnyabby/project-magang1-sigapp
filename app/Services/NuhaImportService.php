<?php

namespace App\Services;

use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

use App\Support\SepClassifier;

class NuhaImportService
{
    /**
     * Standard SEP validation delegated to SepClassifier.
     */
    public function isValidSep(?string $sep): bool
    {
        return SepClassifier::isValid($sep);
    }

    /**
     * Parse date string dd-mm-yyyy hh:mm or Excel date format into DateTime.
     */
    public function parseTanggalRegistrasi(mixed $value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }

        if (is_numeric($value)) {
            // Excel timestamp conversion
            try {
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value));
            } catch (Exception $e) {
                return null;
            }
        }

        $str = trim((string) $value);

        $formats = [
            'd-m-Y H:i',
            'd/m/Y H:i',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'd-m-Y H:i:s',
            'd/m/Y H:i:s',
        ];

        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $str);
                if ($dt !== false) {
                    return $dt;
                }
            } catch (Exception $e) {
                // Continue to next format
            }
        }

        try {
            return Carbon::parse($str);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Parse spreadsheet file into normalized row array.
     */
    public function parseFile(string $filePath, string $originalName): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray(null, true, true, true);

        if (empty($rows)) {
            throw new Exception('File kosong.');
        }

        // Find header row
        $headerRowKey = null;
        $headers = [];

        foreach ($rows as $rKey => $row) {
            $rowUpper = array_map(fn ($val) => strtoupper(trim((string) $val)), $row);
            $values = array_values($rowUpper);

            // Check if key columns exist in this row
            if (in_array('ID KUNJUNGAN', $values) || in_array('ID_KUNJUNGAN', $values) || in_array('NO RM', $values) || in_array('NO_RM', $values)) {
                $headerRowKey = $rKey;
                $headers = $rowUpper;
                break;
            }
        }

        if (! $headerRowKey) {
            // Fallback to first row
            $headerRowKey = 1;
            $headers = array_map(fn ($val) => strtoupper(trim((string) $val)), $rows[1]);
        }

        // Required headers mapping normalization
        $normalizedHeaders = [];
        foreach ($headers as $colLetter => $headerText) {
            $cleaned = str_replace(['_', '  '], [' ', ' '], trim($headerText));
            $normalizedHeaders[$colLetter] = $cleaned;
        }

        // Validate required headers
        $requiredFields = ['ID KUNJUNGAN', 'NO RM', 'POLIKLINIK'];
        $missingFields = [];
        $foundHeaders = array_values($normalizedHeaders);

        foreach ($requiredFields as $req) {
            $found = false;
            foreach ($foundHeaders as $fh) {
                if (str_contains($fh, $req)) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $missingFields[] = $req;
            }
        }

        if (! empty($missingFields)) {
            throw new Exception('Kolom file tidak sesuai: '.implode(', ', $missingFields), 422);
        }

        // Map column letters to field keys
        $colMap = [];
        foreach ($normalizedHeaders as $col => $text) {
            if (str_contains($text, 'ID KUNJUNGAN')) {
                $colMap['id_kunjungan_simrs'] = $col;
            } elseif (str_contains($text, 'TANGGAL REGISTRASI') || str_contains($text, 'TGL REGISTRASI')) {
                $colMap['tgl_registrasi'] = $col;
            } elseif (str_contains($text, 'NO RM') || str_contains($text, 'NORM')) {
                $colMap['no_rm'] = $col;
            } elseif (str_contains($text, 'PASIEN') || str_contains($text, 'NAMA')) {
                $colMap['nama_pasien'] = $col;
            } elseif (str_contains($text, 'JENIS KELAMIN') || str_contains($text, 'JK')) {
                $colMap['jenis_kelamin'] = $col;
            } elseif (str_contains($text, 'UMUR')) {
                $colMap['umur'] = $col;
            } elseif (str_contains($text, 'POLIKLINIK') || str_contains($text, 'POLI')) {
                $colMap['poliklinik'] = $col;
            } elseif (str_contains($text, 'DPJP')) {
                $colMap['dpjp'] = $col;
            } elseif (str_contains($text, 'ASURANSI') && ! str_contains($text, 'NO ASURANSI')) {
                $colMap['asuransi'] = $col;
            } elseif (str_contains($text, 'NO ASURANSI') || str_contains($text, 'NO_ASURANSI')) {
                $colMap['no_asuransi'] = $col;
            } elseif (str_contains($text, 'SEP')) {
                $colMap['no_sep'] = $col;
            } elseif (str_contains($text, 'CATATAN')) {
                $colMap['catatan'] = $col;
            }
        }

        $dataRows = [];
        $totalRows = 0;

        $seenSimrsIds = [];

        for ($i = $headerRowKey + 1; $i <= count($rows); $i++) {
            $r = $rows[$i];

            $idKunjungan = isset($colMap['id_kunjungan_simrs']) ? trim((string) ($r[$colMap['id_kunjungan_simrs']] ?? '')) : null;
            if (empty($idKunjungan)) {
                continue; // Skip empty rows
            }

            $idKunjunganInt = (int) $idKunjungan;
            if (isset($seenSimrsIds[$idKunjunganInt])) {
                continue; // Deduplikasi ID ganda di dalam file yang sama
            }
            $seenSimrsIds[$idKunjunganInt] = true;

            $noRmRaw = isset($colMap['no_rm']) ? trim((string) ($r[$colMap['no_rm']] ?? '')) : '';
            // Preserve leading zeros e.g. 9 digits
            $noRm = str_pad($noRmRaw, 9, '0', STR_PAD_LEFT);

            $asuransi = isset($colMap['asuransi']) ? trim((string) ($r[$colMap['asuransi']] ?? '')) : 'BPJS';
            // Check if BPJS
            $isBpjs = empty($asuransi) || str_contains(strtoupper($asuransi), 'BPJS') || str_contains(strtoupper($asuransi), 'JKN');

            $poliklinik = isset($colMap['poliklinik']) ? trim((string) ($r[$colMap['poliklinik']] ?? '')) : 'Umum';

            $sep = isset($colMap['no_sep']) ? trim((string) ($r[$colMap['no_sep']] ?? '')) : null;
            $sepJenis = SepClassifier::classify($sep);
            $sepValid = ($sepJenis === SepClassifier::JENIS_VALID);

            $tglRegistrasi = isset($colMap['tgl_registrasi']) ? $this->parseTanggalRegistrasi($r[$colMap['tgl_registrasi']] ?? null) : null;
            $hasError = false;
            $errorMessage = null;

            if (! $tglRegistrasi) {
                $hasError = true;
                $errorMessage = 'Format tanggal registrasi tidak valid atau tidak terbaca.';
            }

            $totalRows++;

            $dataRows[] = [
                'id_kunjungan_simrs' => $idKunjunganInt,
                'tgl_registrasi' => $tglRegistrasi ? $tglRegistrasi->toDateTimeString() : null,
                'no_rm' => $noRm,
                'nama_pasien' => isset($colMap['nama_pasien']) ? trim((string) ($r[$colMap['nama_pasien']] ?? '')) : 'PASIEN',
                'jenis_kelamin' => isset($colMap['jenis_kelamin']) ? trim((string) ($r[$colMap['jenis_kelamin']] ?? '')) : null,
                'umur' => isset($colMap['umur']) ? trim((string) ($r[$colMap['umur']] ?? '')) : null,
                'dpjp' => isset($colMap['dpjp']) ? trim((string) ($r[$colMap['dpjp']] ?? '')) : null,
                'asuransi' => $asuransi,
                'no_asuransi' => isset($colMap['no_asuransi']) ? trim((string) ($r[$colMap['no_asuransi']] ?? '')) : null,
                'no_sep' => $sep,
                'sep_valid' => $sepValid,
                'sep_jenis' => $sepJenis,
                'poliklinik' => $poliklinik,
                'catatan' => isset($colMap['catatan']) ? trim((string) ($r[$colMap['catatan']] ?? '')) : null,
                'is_bpjs' => $isBpjs,
                'has_error' => $hasError,
                'error_message' => $errorMessage,
            ];
        }

        return [
            'original_name' => $originalName,
            'total_baris' => $totalRows,
            'rows' => $dataRows,
        ];
    }
}
