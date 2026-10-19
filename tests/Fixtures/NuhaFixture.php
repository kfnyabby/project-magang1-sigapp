<?php

namespace Tests\Fixtures;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class NuhaFixture
{
    /**
     * Path to 10-row synthetic XLSX fixture.
     */
    public static function getXlsxFixturePath(): string
    {
        $dir = __DIR__;
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $path = $dir.DIRECTORY_SEPARATOR.'synthetic_nuha_10_rows.xlsx';
        if (file_exists($path)) {
            return $path;
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $headers = [
            'ID KUNJUNGAN',
            'TANGGAL REGISTRASI',
            'NO RM',
            'PASIEN',
            'JENIS KELAMIN',
            'UMUR',
            'POLIKLINIK',
            'DPJP',
            'ASURANSI',
            'NO ASURANSI',
            'SEP',
            'CATATAN',
        ];
        $sheet->fromArray($headers, null, 'A1');

        $rows = [
            // Row 1: Hemodialisa (exclude_fragmentasi: true, is_kemo: false, sep: valid)
            ['400001', '06-10-2026 08:00', '000000001', 'Pasien Sintetis Satu', 'L', '35', 'Hemodialisa', 'dr. Sp.PD', 'BPJS', '0001234567890', '0205R0121026V000001', 'Catatan HD'],
            // Row 2: Fisioterapi (exclude_fragmentasi: true, is_kemo: false, sep: valid) - shared SEP with Row 3
            ['400002', '06-10-2026 08:30', '000000002', 'Pasien Sintetis Dua', 'P', '40', 'Fisioterapi', 'dr. Sp.KFR', 'BPJS', '0002345678901', '0205R0121026V000002', 'Catatan Fisio'],
            // Row 3: Terapi Wicara (exclude_fragmentasi: true, is_kemo: false, sep: valid) - shared SEP with Row 2
            ['400003', '06-10-2026 09:00', '000000002', 'Pasien Sintetis Dua', 'P', '40', 'Terapi Wicara', 'dr. Sp.KFR', 'BPJS', '0002345678901', '0205R0121026V000002', 'Catatan Wicara'],
            // Row 4: Onkologi Obgyn(KEMO) (is_kemo: true, exclude_fragmentasi: false, sep: valid)
            ['400004', '06-10-2026 09:30', '000000004', 'Pasien Sintetis Empat', 'P', '52', 'Onkologi Obgyn(KEMO)', 'dr. Sp.OG', 'BPJS', '0003456789012', '0205R0121026V000004', 'Catatan Kemo'],
            // Row 5: Rawat Inap SEP
            ['400005', '06-10-2026 10:00', '000000005', 'Pasien Sintetis Lima', 'L', '63', 'Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0004567890123', 'PASIENRAWATINAPRPS', 'Pasien RI'],
            // Row 6: SEP kemoRBA2 (tidak valid)
            ['400006', '06-10-2026 10:30', '000000006', 'Pasien Sintetis Enam', 'P', '28', 'Bedah Umum', 'dr. Sp.B', 'BPJS', '0005678901234', 'kemoRBA2', 'SEP Tidak Valid'],
            // Row 7: Duplicate ID (same as row 1: 400001) -> duplikat_dalam_file
            ['400001', '06-10-2026 11:00', '000000001', 'Pasien Sintetis Dobel', 'L', '35', 'Hemodialisa', 'dr. Sp.PD', 'BPJS', '0001234567890', '0205R0121026V000001', 'Duplikat ID'],
            // Row 8: Tanggal rusak -> baris_error
            ['400008', 'TANGGAL_RUSAK_ERROR', '000000008', 'Pasien Rusak Tanggal', 'L', '44', 'Saraf', 'dr. Sp.S', 'BPJS', '0007890123456', '0205R0121026V000008', 'Tanggal Rusak'],
            // Row 9: Variasi huruf kecil & spasi pada poli yang sudah ada ("  fisioterapi  ")
            ['400009', '06-10-2026 11:30', '000000009', 'Pasien Sintetis Sembilan', 'P', '31', '  fisioterapi  ', 'dr. Sp.KFR', 'BPJS', '0008901234567', '0205R0121026V000009', 'Spasi & beda case'],
            // Row 10: Poli Mata normal
            ['400010', '06-10-2026 12:00', '000000010', 'Pasien Sintetis Sepuluh', 'L', '50', 'Mata', 'dr. Sp.M', 'BPJS', '0009012345678', '0205R0121026V000010', 'Poli Mata'],
        ];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 2;
            $sheet->fromArray($row, null, 'A'.$rowNum);
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($path);

        return $path;
    }

    /**
     * Path to synthetic CSV fixture with semicolon delimiter, preserving leading zeroes on NO RM and NO ASURANSI.
     */
    public static function getSemicolonCsvFixturePath(): string
    {
        $dir = __DIR__;
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $path = $dir.DIRECTORY_SEPARATOR.'synthetic_nuha_semicolon.csv';
        if (file_exists($path)) {
            return $path;
        }

        $content = "ID KUNJUNGAN;TANGGAL REGISTRASI;NO RM;PASIEN;JENIS KELAMIN;UMUR;POLIKLINIK;DPJP;ASURANSI;NO ASURANSI;SEP;CATATAN\n";
        $content .= "500001;06-10-2026 13:00;000932255;Pasien Semicolon;L;32;Saraf;dr. Sp.S;BPJS;0001234567890;0205R0121026V000501;Test Semicolon\n";

        file_put_contents($path, $content);

        return $path;
    }
}
