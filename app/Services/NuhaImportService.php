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
    public function isValidSep(?string $sep, ?string $catatan = null): bool
    {
        return SepClassifier::isValid($sep, $catatan);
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

        return null;
    }

    /**
     * Parse boolean string ("True"/"False"/1/0/empty) into nullable boolean.
     */
    public static function parseBoolean(?string $value): ?bool
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (strcasecmp($trimmed, 'true') === 0 || $trimmed === '1') {
            return true;
        }
        if (strcasecmp($trimmed, 'false') === 0 || $trimmed === '0') {
            return false;
        }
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
            $rowUpper = array_map(function ($val) {
                return strtoupper(trim(preg_replace('/\s+/', ' ', str_replace('_', ' ', (string) $val))));
            }, $row);
            $values = array_values($rowUpper);

            if (in_array('ID KUNJUNGAN', $values) || in_array('NO RM', $values) || in_array('NORM', $values)) {
                $headerRowKey = $rKey;
                $headers = $rowUpper;
                break;
            }
        }

        if (! $headerRowKey) {
            $headerRowKey = 1;
            $headers = array_map(function ($val) {
                return strtoupper(trim(preg_replace('/\s+/', ' ', str_replace('_', ' ', (string) $val))));
            }, $rows[1] ?? []);
        }

        // Normalisasi header
        $normalizedHeaders = [];
        foreach ($headers as $colLetter => $headerText) {
            $cleaned = strtoupper(trim(preg_replace('/\s+/', ' ', str_replace('_', ' ', (string) $headerText))));
            $normalizedHeaders[$colLetter] = $cleaned;
        }

        // Petakan kolom ke field
        $colMap = [];
        $poliHeaderName = null;

        foreach ($normalizedHeaders as $col => $text) {
            if (str_contains($text, 'ID KUNJUNGAN')) {
                $colMap['id_kunjungan_simrs'] = $col;
            } elseif (str_contains($text, 'TANGGAL REGISTRASI') || str_contains($text, 'TGL REGISTRASI')) {
                $colMap['tgl_registrasi'] = $col;
            } elseif (str_contains($text, 'NO RM') || str_contains($text, 'NORM')) {
                $colMap['no_rm'] = $col;
            } elseif (
                (str_contains($text, 'PASIEN') || str_contains($text, 'NAMA'))
                && ! str_contains($text, 'VALIDASI')
                && ! str_contains($text, 'CASEMIX')
                && ! str_contains($text, 'DOKTER')
                && ! str_contains($text, 'DPJP')
                && ! str_contains($text, 'PETUGAS')
                && ! str_contains($text, 'USER')
                && ! str_contains($text, 'OPERATOR')
            ) {
                if (! isset($colMap['nama_pasien']) || str_contains($text, 'PASIEN')) {
                    $colMap['nama_pasien'] = $col;
                }
            } elseif (str_contains($text, 'JENIS KELAMIN') || $text === 'JK') {
                $colMap['jenis_kelamin'] = $col;
            } elseif (str_contains($text, 'UMUR')) {
                $colMap['umur'] = $col;
            } elseif (str_contains($text, 'POLIKLINIK') || str_contains($text, 'SPESIALIS') || str_contains($text, 'POLI')) {
                if (! isset($colMap['poliklinik'])) {
                    $colMap['poliklinik'] = $col;
                    $poliHeaderName = $text;
                }
            } elseif (str_contains($text, 'DPJP')) {
                $colMap['dpjp'] = $col;
            } elseif (str_contains($text, 'NO ASURANSI') || str_contains($text, 'NOMOR ASURANSI')) {
                $colMap['no_asuransi'] = $col;
            } elseif (str_contains($text, 'ASURANSI')) {
                $colMap['asuransi'] = $col;
            } elseif (str_contains($text, 'SEP')) {
                $colMap['no_sep'] = $col;
            } elseif (str_contains($text, 'TINDAK LANJUT')) {
                $colMap['tindak_lanjut_igd'] = $col;
            } elseif (str_contains($text, 'KETERANGAN KLAIM') || str_contains($text, 'EKLAIM CATATAN')) {
                $colMap['keterangan_klaim'] = $col;
            } elseif (str_contains($text, 'KETERANGAN') || str_contains($text, 'CATATAN')) {
                $colMap['catatan'] = $col;
            } elseif (str_contains($text, 'BUAT KLAIM')) {
                $colMap['eklaim_buat_klaim'] = $col;
            } elseif (str_contains($text, 'GROUPING')) {
                $colMap['eklaim_grouping_inacbg'] = $col;
            } elseif (str_contains($text, 'FINAL INACBG') || str_contains($text, 'FINAL INA')) {
                $colMap['eklaim_final_inacbg'] = $col;
            } elseif (str_contains($text, 'FINALISASI KLAIM') || str_contains($text, 'FINALISASI')) {
                $colMap['eklaim_finalisasi_klaim'] = $col;
            } elseif (str_contains($text, 'DATACENTER')) {
                $colMap['eklaim_datacenter'] = $col;
            }
        }

        // Validasi kolom wajib: ID KUNJUNGAN, TANGGAL REGISTRASI, NO RM, PASIEN, ASURANSI, SEP, dan salah satu alias poli
        $missingFields = [];
        if (! isset($colMap['id_kunjungan_simrs'])) {
            $missingFields[] = 'ID KUNJUNGAN';
        }
        if (! isset($colMap['tgl_registrasi'])) {
            $missingFields[] = 'TANGGAL REGISTRASI';
        }
        if (! isset($colMap['no_rm'])) {
            $missingFields[] = 'NO RM';
        }
        if (! isset($colMap['nama_pasien'])) {
            $missingFields[] = 'PASIEN';
        }
        if (! isset($colMap['asuransi'])) {
            $missingFields[] = 'ASURANSI';
        }
        if (! isset($colMap['no_sep'])) {
            $missingFields[] = 'SEP';
        }
        if (! isset($colMap['poliklinik'])) {
            $missingFields[] = 'POLIKLINIK';
        }

        if (! empty($missingFields)) {
            throw new Exception('Kolom file tidak sesuai: '.implode(', ', $missingFields), 422);
        }

        // Deteksi jenis_sumber otomatis:
        // 'igd' bila ada kolom TINDAK LANJUT;
        // 'rawat_jalan' bila kolom poli bernama SPESIALIS;
        // 'hemodialisa' bila semua baris berpoli Hemodialisa;
        // 'fisioterapi' bila semua poli termasuk {Fisioterapi, Okupasi Terapi, Terapi Wicara, Rehab Medik};
        // selain itu 'umum'.
        if (isset($colMap['tindak_lanjut_igd'])) {
            $jenisSumber = 'igd';
        } elseif ($poliHeaderName !== null && str_contains($poliHeaderName, 'SPESIALIS')) {
            $jenisSumber = 'rawat_jalan';
        } else {
            $collectedPoliValues = [];
            for ($i = $headerRowKey + 1; $i <= count($rows); $i++) {
                $r = $rows[$i];
                $hasData = false;
                foreach ($r as $val) {
                    if (trim((string) $val) !== '') {
                        $hasData = true;
                        break;
                    }
                }
                if (! $hasData) {
                    continue;
                }
                $pVal = isset($colMap['poliklinik']) ? trim((string) ($r[$colMap['poliklinik']] ?? '')) : '';
                if ($pVal !== '') {
                    $collectedPoliValues[] = $pVal;
                }
            }

            if (! empty($collectedPoliValues)) {
                $allHemodialisa = true;
                foreach ($collectedPoliValues as $p) {
                    if (strcasecmp($p, 'Hemodialisa') !== 0) {
                        $allHemodialisa = false;
                        break;
                    }
                }

                $fisioSet = ['fisioterapi', 'okupasi terapi', 'terapi wicara', 'rehab medik'];
                $allFisio = true;
                foreach ($collectedPoliValues as $p) {
                    if (! in_array(strtolower($p), $fisioSet)) {
                        $allFisio = false;
                        break;
                    }
                }

                if ($allHemodialisa) {
                    $jenisSumber = 'hemodialisa';
                } elseif ($allFisio) {
                    $jenisSumber = 'fisioterapi';
                } else {
                    $jenisSumber = 'umum';
                }
            } else {
                $jenisSumber = 'umum';
            }
        }

        $totalBaris = 0;
        $duplikatDalamFile = 0;
        $barisError = 0;
        $barisBukanBpjs = 0;
        $barisDitolakAsuransi = 0;

        $seenSimrsIds = [];
        $candidateRows = [];
        $allParsedRows = [];

        $hasEklaim = isset($colMap['eklaim_buat_klaim'])
            || isset($colMap['eklaim_grouping_inacbg'])
            || isset($colMap['eklaim_final_inacbg'])
            || isset($colMap['eklaim_finalisasi_klaim'])
            || isset($colMap['eklaim_datacenter']);

        for ($i = $headerRowKey + 1; $i <= count($rows); $i++) {
            $r = $rows[$i];

            // Cek apakah seluruh baris kosong
            $hasData = false;
            foreach ($r as $val) {
                if (trim((string) $val) !== '') {
                    $hasData = true;
                    break;
                }
            }
            if (! $hasData) {
                continue; // Lewati baris kosong di spreadsheet
            }

            $nomorBaris = $i;
            $idRaw = isset($colMap['id_kunjungan_simrs']) ? trim((string) ($r[$colMap['id_kunjungan_simrs']] ?? '')) : '';
            $tglRaw = isset($colMap['tgl_registrasi']) ? ($r[$colMap['tgl_registrasi']] ?? null) : null;
            $noRmRaw = isset($colMap['no_rm']) ? trim((string) ($r[$colMap['no_rm']] ?? '')) : '';
            $namaPasien = isset($colMap['nama_pasien']) ? trim((string) ($r[$colMap['nama_pasien']] ?? '')) : '';
            $jenisKelamin = isset($colMap['jenis_kelamin']) ? trim((string) ($r[$colMap['jenis_kelamin']] ?? '')) : null;
            $umur = isset($colMap['umur']) ? trim((string) ($r[$colMap['umur']] ?? '')) : null;
            $dpjp = isset($colMap['dpjp']) ? trim((string) ($r[$colMap['dpjp']] ?? '')) : null;
            $asuransiRaw = isset($colMap['asuransi']) ? trim((string) ($r[$colMap['asuransi']] ?? '')) : '';
            $noAsuransi = isset($colMap['no_asuransi']) ? trim((string) ($r[$colMap['no_asuransi']] ?? '')) : null;
            $sepRaw = isset($colMap['no_sep']) ? trim((string) ($r[$colMap['no_sep']] ?? '')) : null;
            $catatanRaw = isset($colMap['catatan']) ? trim((string) ($r[$colMap['catatan']] ?? '')) : null;
            $tindakLanjutIgd = isset($colMap['tindak_lanjut_igd']) ? trim((string) ($r[$colMap['tindak_lanjut_igd']] ?? '')) : null;
            $keteranganKlaim = isset($colMap['keterangan_klaim']) ? trim((string) ($r[$colMap['keterangan_klaim']] ?? '')) : null;
            $poliRaw = isset($colMap['poliklinik']) ? (string) ($r[$colMap['poliklinik']] ?? '') : 'Umum';

            // Pad NO RM numerik < 9 digit
            if (ctype_digit($noRmRaw) && strlen($noRmRaw) > 0 && strlen($noRmRaw) < 9) {
                $noRm = str_pad($noRmRaw, 9, '0', STR_PAD_LEFT);
            } else {
                $noRm = $noRmRaw;
            }

            // Jenis Layanan & poli_asal
            if ($jenisSumber === 'igd') {
                $namaLayanan = config('sigapp.igd_layanan_nama', 'IGD');
                $poliAsal = self::normalizePoliName($poliRaw);
            } else {
                $namaLayanan = self::normalizePoliName($poliRaw);
                $poliAsal = null;
            }

            // SEP classification
            $sepJenis = SepClassifier::classify($sepRaw, $catatanRaw);
            $sepValid = ($sepJenis === SepClassifier::JENIS_VALID);

            // Parse eklaim booleans jika ada kolom eklaim
            $eklaim = null;
            if ($hasEklaim) {
                $eklaim = [
                    'buat_klaim' => isset($colMap['eklaim_buat_klaim']) ? self::parseBoolean((string) ($r[$colMap['eklaim_buat_klaim']] ?? '')) : null,
                    'grouping_inacbg' => isset($colMap['eklaim_grouping_inacbg']) ? self::parseBoolean((string) ($r[$colMap['eklaim_grouping_inacbg']] ?? '')) : null,
                    'final_inacbg' => isset($colMap['eklaim_final_inacbg']) ? self::parseBoolean((string) ($r[$colMap['eklaim_final_inacbg']] ?? '')) : null,
                    'finalisasi_klaim' => isset($colMap['eklaim_finalisasi_klaim']) ? self::parseBoolean((string) ($r[$colMap['eklaim_finalisasi_klaim']] ?? '')) : null,
                    'datacenter' => isset($colMap['eklaim_datacenter']) ? self::parseBoolean((string) ($r[$colMap['eklaim_datacenter']] ?? '')) : null,
                ];
            }

            $totalBaris++;

            // 1. Validasi ID Kunjungan (kosong atau tidak numerik)
            if ($idRaw === '') {
                $barisError++;
                $allParsedRows[] = [
                    'nomor_baris' => $nomorBaris,
                    'id_kunjungan_simrs' => null,
                    'tgl_registrasi' => is_string($tglRaw) ? $tglRaw : null,
                    'no_rm' => $noRm !== '' ? $noRm : null,
                    'nama_pasien' => $namaPasien !== '' ? $namaPasien : null,
                    'jenis_kelamin' => $jenisKelamin,
                    'umur' => $umur,
                    'jenis_layanan' => $namaLayanan,
                    'dpjp' => $dpjp,
                    'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                    'no_sep' => $sepRaw,
                    'sep_jenis' => $sepJenis,
                    'keterangan' => $catatanRaw,
                    'tindak_lanjut_igd' => $tindakLanjutIgd,
                    'status_baris' => 'error',
                    'alasan' => 'ID Kunjungan kosong',
                ];
                continue;
            }

            if (! is_numeric($idRaw) || (int) $idRaw <= 0) {
                $barisError++;
                $allParsedRows[] = [
                    'nomor_baris' => $nomorBaris,
                    'id_kunjungan_simrs' => $idRaw,
                    'tgl_registrasi' => is_string($tglRaw) ? $tglRaw : null,
                    'no_rm' => $noRm !== '' ? $noRm : null,
                    'nama_pasien' => $namaPasien !== '' ? $namaPasien : null,
                    'jenis_kelamin' => $jenisKelamin,
                    'umur' => $umur,
                    'jenis_layanan' => $namaLayanan,
                    'dpjp' => $dpjp,
                    'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                    'no_sep' => $sepRaw,
                    'sep_jenis' => $sepJenis,
                    'keterangan' => $catatanRaw,
                    'tindak_lanjut_igd' => $tindakLanjutIgd,
                    'status_baris' => 'error',
                    'alasan' => 'ID Kunjungan SIMRS tidak valid',
                ];
                continue;
            }

            $idKunjunganInt = (int) $idRaw;

            // 2. Validasi NO RM (kosong)
            if ($noRmRaw === '') {
                $barisError++;
                $allParsedRows[] = [
                    'nomor_baris' => $nomorBaris,
                    'id_kunjungan_simrs' => $idKunjunganInt,
                    'tgl_registrasi' => is_string($tglRaw) ? $tglRaw : null,
                    'no_rm' => null,
                    'nama_pasien' => $namaPasien !== '' ? $namaPasien : null,
                    'jenis_kelamin' => $jenisKelamin,
                    'umur' => $umur,
                    'jenis_layanan' => $namaLayanan,
                    'dpjp' => $dpjp,
                    'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                    'no_sep' => $sepRaw,
                    'sep_jenis' => $sepJenis,
                    'keterangan' => $catatanRaw,
                    'tindak_lanjut_igd' => $tindakLanjutIgd,
                    'status_baris' => 'error',
                    'alasan' => 'NO RM kosong',
                ];
                continue;
            }

            // 3. Validasi Nama Pasien (kosong)
            if ($namaPasien === '') {
                $barisError++;
                $allParsedRows[] = [
                    'nomor_baris' => $nomorBaris,
                    'id_kunjungan_simrs' => $idKunjunganInt,
                    'tgl_registrasi' => is_string($tglRaw) ? $tglRaw : null,
                    'no_rm' => $noRm,
                    'nama_pasien' => null,
                    'jenis_kelamin' => $jenisKelamin,
                    'umur' => $umur,
                    'jenis_layanan' => $namaLayanan,
                    'dpjp' => $dpjp,
                    'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                    'no_sep' => $sepRaw,
                    'sep_jenis' => $sepJenis,
                    'keterangan' => $catatanRaw,
                    'tindak_lanjut_igd' => $tindakLanjutIgd,
                    'status_baris' => 'error',
                    'alasan' => 'Nama pasien kosong',
                ];
                continue;
            }

            // 4. Validasi Tanggal Registrasi (kosong atau tidak terbaca)
            if ($tglRaw === null || trim((string) $tglRaw) === '') {
                $barisError++;
                $allParsedRows[] = [
                    'nomor_baris' => $nomorBaris,
                    'id_kunjungan_simrs' => $idKunjunganInt,
                    'tgl_registrasi' => null,
                    'no_rm' => $noRm,
                    'nama_pasien' => $namaPasien,
                    'jenis_kelamin' => $jenisKelamin,
                    'umur' => $umur,
                    'jenis_layanan' => $namaLayanan,
                    'dpjp' => $dpjp,
                    'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                    'no_sep' => $sepRaw,
                    'sep_jenis' => $sepJenis,
                    'keterangan' => $catatanRaw,
                    'tindak_lanjut_igd' => $tindakLanjutIgd,
                    'status_baris' => 'error',
                    'alasan' => 'Tanggal registrasi kosong',
                ];
                continue;
            }

            $tglRegistrasi = $this->parseTanggalRegistrasi($tglRaw);
            if (! $tglRegistrasi) {
                $barisError++;
                $allParsedRows[] = [
                    'nomor_baris' => $nomorBaris,
                    'id_kunjungan_simrs' => $idKunjunganInt,
                    'tgl_registrasi' => is_string($tglRaw) ? $tglRaw : null,
                    'no_rm' => $noRm,
                    'nama_pasien' => $namaPasien,
                    'jenis_kelamin' => $jenisKelamin,
                    'umur' => $umur,
                    'jenis_layanan' => $namaLayanan,
                    'dpjp' => $dpjp,
                    'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                    'no_sep' => $sepRaw,
                    'sep_jenis' => $sepJenis,
                    'keterangan' => $catatanRaw,
                    'tindak_lanjut_igd' => $tindakLanjutIgd,
                    'status_baris' => 'error',
                    'alasan' => 'Format tanggal registrasi tidak valid',
                ];
                continue;
            }

            // 5. Duplikasi dalam file
            if (isset($seenSimrsIds[$idKunjunganInt])) {
                $duplikatDalamFile++;
                $allParsedRows[] = [
                    'nomor_baris' => $nomorBaris,
                    'id_kunjungan_simrs' => $idKunjunganInt,
                    'tgl_registrasi' => $tglRegistrasi->format('Y-m-d H:i'),
                    'no_rm' => $noRm,
                    'nama_pasien' => $namaPasien,
                    'jenis_kelamin' => $jenisKelamin,
                    'umur' => $umur,
                    'jenis_layanan' => $namaLayanan,
                    'dpjp' => $dpjp,
                    'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                    'no_sep' => $sepRaw,
                    'sep_jenis' => $sepJenis,
                    'keterangan' => $catatanRaw,
                    'tindak_lanjut_igd' => $tindakLanjutIgd,
                    'status_baris' => 'duplikat_file',
                    'alasan' => 'ID Kunjungan duplikat dalam file',
                ];
                continue;
            }
            $seenSimrsIds[$idKunjunganInt] = true;

            // 4. Filter asuransi per jenis_sumber
            $asuransiNorm = trim(preg_replace('/\s+/', ' ', $asuransiRaw));
            if ($jenisSumber === 'igd') {
                $acceptedIgd = config('sigapp.asuransi_diterima.igd', ['BPJS - INACBGS']);
                $isAccepted = false;
                foreach ($acceptedIgd as $val) {
                    if (strcasecmp($asuransiNorm, trim(preg_replace('/\s+/', ' ', $val))) === 0) {
                        $isAccepted = true;
                        break;
                    }
                }
                if (! $isAccepted) {
                    $barisDitolakAsuransi++;
                    $allParsedRows[] = [
                        'nomor_baris' => $nomorBaris,
                        'id_kunjungan_simrs' => $idKunjunganInt,
                        'tgl_registrasi' => $tglRegistrasi->format('Y-m-d H:i'),
                        'no_rm' => $noRm,
                        'nama_pasien' => $namaPasien,
                        'jenis_kelamin' => $jenisKelamin,
                        'umur' => $umur,
                        'jenis_layanan' => $namaLayanan,
                        'dpjp' => $dpjp,
                        'asuransi' => $asuransiRaw !== '' ? $asuransiRaw : 'KOSONG',
                        'no_sep' => $sepRaw,
                        'sep_jenis' => $sepJenis,
                        'keterangan' => $catatanRaw,
                        'tindak_lanjut_igd' => $tindakLanjutIgd,
                        'status_baris' => 'ditolak_asuransi',
                        'alasan' => "Asuransi '{$asuransiRaw}' tidak diterima untuk IGD",
                    ];
                    continue;
                }
            } else {
                $isBpjs = empty($asuransiRaw) || str_contains(strtoupper($asuransiRaw), 'BPJS') || str_contains(strtoupper($asuransiRaw), 'JKN');
                if (! $isBpjs) {
                    $barisBukanBpjs++;
                    $allParsedRows[] = [
                        'nomor_baris' => $nomorBaris,
                        'id_kunjungan_simrs' => $idKunjunganInt,
                        'tgl_registrasi' => $tglRegistrasi->format('Y-m-d H:i'),
                        'no_rm' => $noRm,
                        'nama_pasien' => $namaPasien,
                        'jenis_kelamin' => $jenisKelamin,
                        'umur' => $umur,
                        'jenis_layanan' => $namaLayanan,
                        'dpjp' => $dpjp,
                        'asuransi' => $asuransiRaw,
                        'no_sep' => $sepRaw,
                        'sep_jenis' => $sepJenis,
                        'keterangan' => $catatanRaw,
                        'tindak_lanjut_igd' => $tindakLanjutIgd,
                        'status_baris' => 'bukan_bpjs',
                        'alasan' => "Asuransi '{$asuransiRaw}' bukan BPJS",
                    ];
                    continue;
                }
            }

            // 5. Candidate Row
            $parsedRowIndex = count($allParsedRows);

            $candidateRows[] = [
                'id_kunjungan_simrs' => $idKunjunganInt,
                'tgl_registrasi' => $tglRegistrasi->toDateTimeString(),
                'tgl_registrasi_display' => $tglRegistrasi->format('Y-m-d H:i'),
                'no_rm' => $noRm,
                'nama_pasien' => $namaPasien,
                'jenis_kelamin' => $jenisKelamin,
                'umur' => $umur,
                'dpjp' => $dpjp,
                'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                'no_asuransi' => $noAsuransi,
                'no_sep' => $sepRaw,
                'sep_valid' => $sepValid,
                'sep_jenis' => $sepJenis,
                'poliklinik' => $namaLayanan,
                'poli_asal' => $poliAsal,
                'catatan' => $catatanRaw,
                'tindak_lanjut_igd' => $tindakLanjutIgd,
                'keterangan_klaim' => $keteranganKlaim,
                'eklaim' => $eklaim,
                'nomor_baris' => $nomorBaris,
                'parsed_row_index' => $parsedRowIndex,
            ];

            $allParsedRows[] = [
                'nomor_baris' => $nomorBaris,
                'id_kunjungan_simrs' => $idKunjunganInt,
                'tgl_registrasi' => $tglRegistrasi->format('Y-m-d H:i'),
                'no_rm' => $noRm,
                'nama_pasien' => $namaPasien,
                'jenis_kelamin' => $jenisKelamin,
                'umur' => $umur,
                'jenis_layanan' => $namaLayanan,
                'dpjp' => $dpjp,
                'asuransi' => empty($asuransiRaw) ? 'BPJS' : $asuransiRaw,
                'no_sep' => $sepRaw,
                'sep_jenis' => $sepJenis,
                'keterangan' => $catatanRaw,
                'tindak_lanjut_igd' => $tindakLanjutIgd,
                'status_baris' => 'baru',
                'alasan' => null,
            ];
        }

        return [
            'original_name' => $originalName,
            'jenis_sumber' => $jenisSumber,
            'total_baris' => $totalBaris,
            'duplikat_dalam_file' => $duplikatDalamFile,
            'baris_error' => $barisError,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'baris_ditolak_asuransi' => $barisDitolakAsuransi,
            'rows' => $candidateRows,
            'all_rows' => $allParsedRows,
        ];
    }
}
