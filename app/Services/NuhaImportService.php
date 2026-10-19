<?php

namespace App\Services;

use App\Support\SepClassifier;
use Carbon\Carbon;
use Exception;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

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
     * Normalisasi nama poliklinik: trim dan jadikan spasi ganda menjadi tunggal.
     */
    public static function normalizePoliName(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', $name));
    }

    /**
     * Cek apakah poliklinik dikecualikan dari fragmentasi berdasarkan daftar default di config.
     * Menggunakan pencocokan kata/frasa utuh (case-insensitive).
     */
    public static function shouldExcludeFragmentasi(string $namaPoli): bool
    {
        $defaults = config('sigapp.exclude_fragmentasi_default', [
            'Hemodialisa',
            'Fisioterapi',
            'Terapi Wicara',
            'Okupasi Terapi',
            'Rehab Medik',
        ]);

        foreach ($defaults as $item) {
            $pattern = '/\b'.preg_quote($item, '/').'\b/i';
            if (preg_match($pattern, $namaPoli)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse date string dd-mm-yyyy hh:mm or explicit supported formats into Carbon DateTime.
     * Ambiguous fallback Carbon::parse removed per PRD v2.
     */
    public function parseTanggalRegistrasi(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Handle numeric Excel timestamp
        if (is_numeric($value) && (float) $value > 0 && (float) $value < 2958465) {
            try {
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value));
            } catch (\Throwable $e) {
                return null;
            }
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        $formats = [
            'd-m-Y H:i',
            'd/m/Y H:i',
            'd-m-Y H:i:s',
            'd/m/Y H:i:s',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
        ];

        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $str);
                if ($dt !== false) {
                    $errors = Carbon::getLastErrors();
                    if (empty($errors['warning_count']) && empty($errors['error_count'])) {
                        return $dt;
                    }
                }
            } catch (\Throwable $e) {
                // Continue to next format
            }
        }

        // Gagal parse secara eksplisit -> baris error
        return null;
    }

    /**
     * Parse spreadsheet file into normalized row array.
     */
    public function parseFile(string $filePath, string $originalName): array
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        // Gunakan StringValueBinder agar semua sel (termasuk pada CSV) dibaca sebagai teks utuh
        Cell::setValueBinder(new StringValueBinder());

        $isCsv = ($extension === 'csv');
        if (! $isCsv) {
            try {
                $readerType = IOFactory::identify($filePath);
                if ($readerType === 'Csv') {
                    $isCsv = true;
                }
            } catch (\Throwable $e) {
                // Ignore identification error and fallback to standard loader
            }
        }

        if ($isCsv) {
            $reader = new Csv();
            // Deteksi delimiter dari baris pertama: koma atau titik koma
            $delimiter = ',';
            $handle = fopen($filePath, 'r');
            if ($handle) {
                while (($line = fgets($handle)) !== false) {
                    $lineTrim = trim($line);
                    if ($lineTrim !== '') {
                        $countSemicolon = substr_count($lineTrim, ';');
                        $countComma = substr_count($lineTrim, ',');
                        if ($countSemicolon > $countComma) {
                            $delimiter = ';';
                        }
                        break;
                    }
                }
                fclose($handle);
            }
            $reader->setDelimiter($delimiter);
            $spreadsheet = $reader->load($filePath);
        } else {
            $spreadsheet = IOFactory::load($filePath);
        }

        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray(null, true, false, true);

        if (empty($rows)) {
            throw new Exception('File kosong.');
        }

        // Cari baris header
        $headerRowKey = null;
        $headers = [];

        foreach ($rows as $rKey => $row) {
            $rowUpper = array_map(fn ($val) => strtoupper(trim((string) $val)), $row);
            $values = array_values($rowUpper);

            if (in_array('ID KUNJUNGAN', $values) || in_array('ID_KUNJUNGAN', $values) ||
                in_array('NO RM', $values) || in_array('NO_RM', $values) || in_array('NORM', $values)) {
                $headerRowKey = $rKey;
                $headers = $rowUpper;
                break;
            }
        }

        if (! $headerRowKey) {
            $headerRowKey = 1;
            $headers = array_map(fn ($val) => strtoupper(trim((string) $val)), $rows[1] ?? []);
        }

        // Normalisasi header
        $normalizedHeaders = [];
        foreach ($headers as $colLetter => $headerText) {
            $cleaned = str_replace(['_', '  '], [' ', ' '], trim($headerText));
            $normalizedHeaders[$colLetter] = $cleaned;
        }

        // Validasi kolom wajib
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

        // Petakan huruf kolom ke field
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

        $totalBaris = 0;
        $duplikatDalamFile = 0;
        $barisError = 0;
        $barisBukanBpjs = 0;

        $seenSimrsIds = [];
        $candidateRows = [];

        for ($i = $headerRowKey + 1; $i <= count($rows); $i++) {
            $r = $rows[$i];

            $idRaw = isset($colMap['id_kunjungan_simrs']) ? trim((string) ($r[$colMap['id_kunjungan_simrs']] ?? '')) : '';
            if ($idRaw === '') {
                continue; // Lewati baris kosong
            }

            $totalBaris++;

            if (! is_numeric($idRaw) || (int) $idRaw <= 0) {
                $barisError++;
                continue;
            }

            $idKunjunganInt = (int) $idRaw;

            // 1. Cek duplikasi ID dalam file: baris pertama dipakai, sisanya dilewati dan dihitung
            if (isset($seenSimrsIds[$idKunjunganInt])) {
                $duplikatDalamFile++;
                continue;
            }
            $seenSimrsIds[$idKunjunganInt] = true;

            // 2. Parse tanggal eksplisit: jika gagal, baris error (tidak disimpan)
            $tglRaw = isset($colMap['tgl_registrasi']) ? ($r[$colMap['tgl_registrasi']] ?? null) : null;
            $tglRegistrasi = $this->parseTanggalRegistrasi($tglRaw);
            if (! $tglRegistrasi) {
                $barisError++;
                continue;
            }

            // 3. Asuransi BPJS vs non-BPJS: kolom ASURANSI kosong dianggap BPJS sesuai PRD
            $asuransiRaw = isset($colMap['asuransi']) ? trim((string) ($r[$colMap['asuransi']] ?? '')) : '';
            $isBpjs = empty($asuransiRaw) || str_contains(strtoupper($asuransiRaw), 'BPJS') || str_contains(strtoupper($asuransiRaw), 'JKN');
            if (! $isBpjs) {
                $barisBukanBpjs++;
                continue;
            }

            // 4. Pad NO RM numerik < 9 digit dengan nol di depan
            $noRmRaw = isset($colMap['no_rm']) ? trim((string) ($r[$colMap['no_rm']] ?? '')) : '';
            if (ctype_digit($noRmRaw) && strlen($noRmRaw) > 0 && strlen($noRmRaw) < 9) {
                $noRm = str_pad($noRmRaw, 9, '0', STR_PAD_LEFT);
            } else {
                $noRm = $noRmRaw;
            }

            // 5. NO ASURANSI tetap sebagai string
            $noAsuransi = isset($colMap['no_asuransi']) ? trim((string) ($r[$colMap['no_asuransi']] ?? '')) : null;

            // 6. Normalisasi nama poli (trim dan satukan spasi ganda)
            $poliRaw = isset($colMap['poliklinik']) ? (string) ($r[$colMap['poliklinik']] ?? '') : 'Umum';
            $poliNormalized = self::normalizePoliName($poliRaw);

            // 7. Klasifikasi SEP via SepClassifier
            $sep = isset($colMap['no_sep']) ? trim((string) ($r[$colMap['no_sep']] ?? '')) : null;
            $sepJenis = SepClassifier::classify($sep);
            $sepValid = ($sepJenis === SepClassifier::JENIS_VALID);

            $candidateRows[] = [
                'id_kunjungan_simrs' => $idKunjunganInt,
                'tgl_registrasi' => $tglRegistrasi->toDateTimeString(),
                'tgl_registrasi_display' => $tglRegistrasi->format('Y-m-d H:i'),
                'no_rm' => $noRm,
                'nama_pasien' => isset($colMap['nama_pasien']) ? trim((string) ($r[$colMap['nama_pasien']] ?? '')) : 'PASIEN',
                'jenis_kelamin' => isset($colMap['jenis_kelamin']) ? trim((string) ($r[$colMap['jenis_kelamin']] ?? '')) : null,
                'umur' => isset($colMap['umur']) ? trim((string) ($r[$colMap['umur']] ?? '')) : null,
                'dpjp' => isset($colMap['dpjp']) ? trim((string) ($r[$colMap['dpjp']] ?? '')) : null,
                'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                'no_asuransi' => $noAsuransi,
                'no_sep' => $sep,
                'sep_valid' => $sepValid,
                'sep_jenis' => $sepJenis,
                'poliklinik' => $poliNormalized,
                'catatan' => isset($colMap['catatan']) ? trim((string) ($r[$colMap['catatan']] ?? '')) : null,
            ];
        }

        return [
            'original_name' => $originalName,
            'total_baris' => $totalBaris,
            'duplikat_dalam_file' => $duplikatDalamFile,
            'baris_error' => $barisError,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'rows' => $candidateRows,
        ];
    }
}
