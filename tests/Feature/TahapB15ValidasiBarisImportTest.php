<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Kunjungan;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TahapB15ValidasiBarisImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();
    }

    /**
     * Helper to create CSV UploadedFile from array of rows.
     */
    protected function createCsvFile(string $filename, array $headers, array $rows): UploadedFile
    {
        $handle = fopen('php://memory', 'r+');
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return UploadedFile::fake()->createWithContent($filename, $content);
    }

    /**
     * Test tiap kolom wajib kosong menghasilkan status 'error' dengan alasan jelas di pratinjau.
     */
    public function test_tiap_kolom_wajib_kosong_menghasilkan_error_dengan_alasan_jelas(): void
    {
        $headers = [
            'ID KUNJUNGAN',
            'TANGGAL REGISTRASI',
            'NO RM',
            'PASIEN',
            'JENIS KELAMIN',
            'UMUR',
            'SPESIALIS', // rawat_jalan detection
            'DPJP',
            'ASURANSI',
            'NO ASURANSI',
            'SEP',
            'CATATAN',
        ];

        $rows = [
            // Baris 1: ID Kunjungan kosong
            ['', '01-10-2026 08:00', '000000001', 'Pasien Contoh Satu', 'L', '30', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0001', '0205R0121026V000001', 'Catatan 1'],
            // Baris 2: ID Kunjungan non-numerik
            ['BUKAN_ANGKA', '01-10-2026 08:30', '000000002', 'Pasien Contoh Dua', 'P', '32', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0002', '0205R0121026V000002', 'Catatan 2'],
            // Baris 3: NO RM kosong
            ['700003', '01-10-2026 09:00', '', 'Pasien Contoh Tiga', 'L', '40', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0003', '0205R0121026V000003', 'Catatan 3'],
            // Baris 4: Nama Pasien kosong
            ['700004', '01-10-2026 09:30', '000000004', '', 'P', '25', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0004', '0205R0121026V000004', 'Catatan 4'],
            // Baris 5: Tanggal Registrasi kosong
            ['700005', '', '000000005', 'Pasien Contoh Lima', 'L', '55', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0005', '0205R0121026V000005', 'Catatan 5'],
            // Baris 6: Tanggal Registrasi format rusak / tidak terbaca
            ['700006', 'TANGGAL_RUSAK_XYZ', '000000006', 'Pasien Contoh Enam', 'P', '48', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0006', '0205R0121026V000006', 'Catatan 6'],
            // Baris 7: Baris Valid 1
            ['700007', '01-10-2026 10:00', '000000007', 'Pasien Valid Satu', 'L', '35', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0007', '0205R0121026V000007', 'Catatan 7'],
            // Baris 8: Baris Valid 2
            ['700008', '01-10-2026 10:30', '000000008', 'Pasien Valid Dua', 'P', '29', 'Poli Penyakit Dalam', 'dr. Sp.PD', 'BPJS', '0008', '0205R0121026V000008', 'Catatan 8'],
        ];

        $file = $this->createCsvFile('test_mandatory_fields.csv', $headers, $rows);

        // 1. Preview
        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $file,
        ]);
        $previewResp->assertStatus(200);

        $previewData = $previewResp->json();
        $this->assertEquals(8, $previewData['total_baris']);
        $this->assertEquals(6, $previewData['baris_error'], '6 baris dengan kolom wajib kosong/rusak harus dihitung sebagai baris_error');
        $this->assertEquals(2, $previewData['baris_baru'], '2 baris valid harus dihitung sebagai baris_baru');

        $token = $previewData['preview_token'];

        // 2. Cek endpoint preview baris
        $barisResp = $this->actingAs($this->picUser)->getJson("/api/imports/preview/{$token}/baris?per_page=50");
        $barisResp->assertStatus(200);
        $barisData = $barisResp->json('data');
        $this->assertCount(8, $barisData);

        // Map nomor baris ke data baris (nomor baris dihitung mulai baris 2 di spreadsheet setelah header)
        $barisByNomor = collect($barisData)->keyBy('nomor_baris');

        // Baris 2 (data 1): ID Kunjungan kosong
        $b1 = $barisByNomor[2];
        $this->assertEquals('error', $b1['status_baris']);
        $this->assertEquals('ID Kunjungan kosong', $b1['alasan']);

        // Baris 3 (data 2): ID Kunjungan non-numerik
        $b2 = $barisByNomor[3];
        $this->assertEquals('error', $b2['status_baris']);
        $this->assertEquals('ID Kunjungan SIMRS tidak valid', $b2['alasan']);

        // Baris 4 (data 3): NO RM kosong
        $b3 = $barisByNomor[4];
        $this->assertEquals('error', $b3['status_baris']);
        $this->assertEquals('NO RM kosong', $b3['alasan']);

        // Baris 5 (data 4): Nama Pasien kosong
        $b4 = $barisByNomor[5];
        $this->assertEquals('error', $b4['status_baris']);
        $this->assertEquals('Nama pasien kosong', $b4['alasan']);

        // Baris 6 (data 5): Tanggal Registrasi kosong
        $b5 = $barisByNomor[6];
        $this->assertEquals('error', $b5['status_baris']);
        $this->assertEquals('Tanggal registrasi kosong', $b5['alasan']);

        // Baris 7 (data 6): Tanggal Registrasi format rusak
        $b6 = $barisByNomor[7];
        $this->assertEquals('error', $b6['status_baris']);
        $this->assertEquals('Format tanggal registrasi tidak valid', $b6['alasan']);

        // Baris 8 & 9 (data 7 & 8): Baris valid
        $b7 = $barisByNomor[8];
        $this->assertEquals('baru', $b7['status_baris']);
        $this->assertNull($b7['alasan']);

        $b8 = $barisByNomor[9];
        $this->assertEquals('baru', $b8['status_baris']);
        $this->assertNull($b8['alasan']);

        // 3. Filter preview baris dengan ?status=error
        $errorOnlyResp = $this->actingAs($this->picUser)->getJson("/api/imports/preview/{$token}/baris?status=error");
        $errorOnlyResp->assertStatus(200);
        $this->assertCount(6, $errorOnlyResp->json('data'));
    }

    /**
     * Test konfirmasi menyimpan baris valid dan mengabaikan baris error, serta import ulang tidak mengubah hasil.
     */
    public function test_konfirmasi_menyimpan_baris_valid_dan_import_ulang_tidak_mengubah_hasil(): void
    {
        $headers = [
            'ID KUNJUNGAN',
            'TANGGAL REGISTRASI',
            'NO RM',
            'PASIEN',
            'JENIS KELAMIN',
            'UMUR',
            'SPESIALIS',
            'DPJP',
            'ASURANSI',
            'NO ASURANSI',
            'SEP',
            'CATATAN',
        ];

        $rows = [
            // Baris error: NO RM kosong
            ['700010', '02-10-2026 08:00', '', 'Pasien Error RM', 'L', '30', 'Poli Bedah', 'dr. Sp.B', 'BPJS', '0001', '0205R0121026V000010', 'Catatan E1'],
            // Baris error: Nama pasien kosong
            ['700011', '02-10-2026 08:30', '000000011', '', 'P', '35', 'Poli Bedah', 'dr. Sp.B', 'BPJS', '0002', '0205R0121026V000011', 'Catatan E2'],
            // Baris valid 1
            ['700012', '02-10-2026 09:00', '000000012', 'Pasien Valid Pertama', 'L', '40', 'Poli Bedah', 'dr. Sp.B', 'BPJS', '0003', '0205R0121026V000012', 'Catatan V1'],
            // Baris valid 2
            ['700013', '02-10-2026 09:30', '000000013', 'Pasien Valid Kedua', 'P', '45', 'Poli Bedah', 'dr. Sp.B', 'BPJS', '0004', '0205R0121026V000013', 'Catatan V2'],
        ];

        $file = $this->createCsvFile('test_confirm_partial_valid.csv', $headers, $rows);

        // Preview pertama
        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $file,
        ]);
        $previewResp->assertStatus(200);
        $token = $previewResp->json('preview_token');
        $this->assertEquals(2, $previewResp->json('baris_baru'));
        $this->assertEquals(2, $previewResp->json('baris_error'));

        // Konfirmasi import
        $confirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token,
        ]);
        $confirmResp->assertStatus(201);

        // Cek ImportBatch yang terbentuk
        $batchId = $confirmResp->json('import_id');
        $batch = ImportBatch::find($batchId);
        $this->assertNotNull($batch);
        $this->assertEquals(2, $batch->jumlah_baru);
        $this->assertEquals(0, $batch->jumlah_dilewati);
        $this->assertEquals(2, $batch->jumlah_error, 'jumlah_error pada import_batch harus mencatat baris error');

        // Pastikan hanya baris valid yang tersimpan di kunjungan
        $this->assertTrue(Kunjungan::where('id_kunjungan_simrs', 700012)->exists());
        $this->assertTrue(Kunjungan::where('id_kunjungan_simrs', 700013)->exists());
        $this->assertFalse(Kunjungan::where('id_kunjungan_simrs', 700010)->exists(), 'Baris error tidak boleh disimpan');
        $this->assertFalse(Kunjungan::where('id_kunjungan_simrs', 700011)->exists(), 'Baris error tidak boleh disimpan');

        // Uji Import Ulang file yang sama:
        $reuploadFile = $this->createCsvFile('test_confirm_partial_valid.csv', $headers, $rows);
        $rePreviewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $reuploadFile,
        ]);
        $rePreviewResp->assertStatus(200);

        // Baris valid sebelumnya harus berubah status menjadi sudah_ada (baris_baru = 0, baris_sudah_ada = 2, baris_error = 2)
        $this->assertEquals(0, $rePreviewResp->json('baris_baru'), 'Import ulang tidak boleh mendeteksi baris baru');
        $this->assertEquals(2, $rePreviewResp->json('baris_sudah_ada'), 'Baris yang sebelumnya sudah tersimpan harus berstatus sudah_ada');
        $this->assertEquals(2, $rePreviewResp->json('baris_error'), 'Baris error tetap terhitung error');

        // Konfirmasi ulang
        $reToken = $rePreviewResp->json('preview_token');
        $reConfirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $reToken,
        ]);
        $reConfirmResp->assertStatus(201);

        $reBatch = ImportBatch::find($reConfirmResp->json('import_id'));
        $this->assertEquals(0, $reBatch->jumlah_baru);
        $this->assertEquals(2, $reBatch->jumlah_dilewati);
        $this->assertEquals(2, $reBatch->jumlah_error);

        // Jumlah kunjungan di DB tetap 2
        $this->assertEquals(2, Kunjungan::count());
    }

    /**
     * Test validasi baris wajib juga berlaku untuk jenis_sumber IGD.
     */
    public function test_validasi_baris_wajib_berlaku_untuk_file_igd(): void
    {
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
            'TINDAK LANJUT',
        ];

        $rows = [
            // Baris 1: ID Kunjungan kosong di IGD
            ['', '03-10-2026 08:00', '000000021', 'Pasien IGD Satu', 'L', '28', 'UMUM', 'dr. Jaga', 'BPJS - INACBGS', '0001', '0205R0121026V000021', 'Catatan 1', 'KRS'],
            // Baris 2: NO RM kosong di IGD
            ['700022', '03-10-2026 08:30', '', 'Pasien IGD Dua', 'P', '33', 'UMUM', 'dr. Jaga', 'BPJS - INACBGS', '0002', '0205R0121026V000022', 'Catatan 2', 'KRS'],
            // Baris 3: Nama Pasien kosong di IGD
            ['700023', '03-10-2026 09:00', '000000023', '', 'L', '45', 'UMUM', 'dr. Jaga', 'BPJS - INACBGS', '0003', '0205R0121026V000023', 'Catatan 3', 'KRS'],
            // Baris 4: Baris valid IGD
            ['700024', '03-10-2026 09:30', '000000024', 'Pasien IGD Valid', 'P', '50', 'UMUM', 'dr. Jaga', 'BPJS - INACBGS', '0004', '0205R0121026V000024', 'Catatan 4', 'KRS'],
        ];

        $file = $this->createCsvFile('test_igd_mandatory_fields.csv', $headers, $rows);

        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $file,
        ]);
        $previewResp->assertStatus(200);

        $this->assertEquals('igd', $previewResp->json('jenis_sumber'));
        $this->assertEquals(4, $previewResp->json('total_baris'));
        $this->assertEquals(3, $previewResp->json('baris_error'));
        $this->assertEquals(1, $previewResp->json('baris_baru'));

        $token = $previewResp->json('preview_token');

        // Cek konfirmasi batch
        $batchResp = $this->actingAs($this->picUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token],
        ]);
        $batchResp->assertStatus(201);

        $this->assertEquals(1, $batchResp->json('data.0.jumlah_baru'));
        $this->assertEquals(3, $batchResp->json('data.0.jumlah_error'));

        $this->assertTrue(Kunjungan::where('id_kunjungan_simrs', 700024)->exists());
        $this->assertFalse(Kunjungan::where('id_kunjungan_simrs', 700022)->exists());
    }
}
