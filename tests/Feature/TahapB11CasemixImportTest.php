<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TahapB11CasemixImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected User $otherPicUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();
        $this->otherPicUser = User::create([
            'username' => 'yuni',
            'name' => 'Yuni',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'is_active' => true,
        ]);
    }

    /**
     * Helper to create a fake CSV UploadedFile.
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

    public function test_igd_format_detection_insurance_filter_and_detail_json(): void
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
            'KETERANGAN KLAIM',
            'VALIDATOR',
        ];

        $rows = [
            // Row 1: Valid IGD row with BPJS - INACBGS
            ['500001', '10-10-2026 08:00', '12345', 'Pasien IGD Satu', 'L', '30', 'UMUM', 'dr. Jaga', 'BPJS - INACBGS', '0001', '0205R0121026V000001', 'Catatan IGD 1', 'KRS', 'Klaim OK', 'Dr. Validator Secret'],
            // Row 2: Rejected insurance (UMUM)
            ['500002', '10-10-2026 08:30', '12346', 'Pasien IGD Dua', 'P', '25', 'UMUM', 'dr. Jaga', 'UMUM', '0002', '0205R0121026V000002', 'Catatan IGD 2', 'RAWAT', 'Klaim Mandiri', 'Dr. Validator Secret'],
            // Row 3: Rejected insurance (BPJS KESEHATAN instead of BPJS - INACBGS)
            ['500003', '10-10-2026 09:00', '12347', 'Pasien IGD Tiga', 'L', '40', 'UMUM', 'dr. Jaga', 'BPJS KESEHATAN', '0003', '0205R0121026V000003', 'Catatan IGD 3', 'KRS', '', 'Dr. Validator Secret'],
        ];

        $file = $this->createCsvFile('export_igd.csv', $headers, $rows);

        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $file,
        ]);

        $previewResp->assertStatus(200);
        $previewResp->assertJson([
            'jenis_sumber' => 'igd',
            'total_baris' => 3,
            'baris_baru' => 1,
            'baris_ditolak_asuransi' => 2,
        ]);

        $token = $previewResp->json('preview_token');

        // Verify baris endpoint
        $barisResp = $this->actingAs($this->picUser)->getJson("/api/imports/preview/{$token}/baris");
        $barisResp->assertStatus(200);
        $barisData = $barisResp->json('data');
        $this->assertCount(3, $barisData);

        // Row 1 should have jenis_layanan = "IGD", status = "baru"
        $this->assertSame('IGD', $barisData[0]['jenis_layanan']);
        $this->assertSame('baru', $barisData[0]['status_baris']);
        $this->assertSame('KRS', $barisData[0]['tindak_lanjut_igd']);

        // Row 2 should be ditolak_asuransi and mention 'UMUM' in reason
        $this->assertSame('ditolak_asuransi', $barisData[1]['status_baris']);
        $this->assertStringContainsString('UMUM', $barisData[1]['alasan']);

        // Row 3 should be ditolak_asuransi and mention 'BPJS KESEHATAN'
        $this->assertSame('ditolak_asuransi', $barisData[2]['status_baris']);
        $this->assertStringContainsString('BPJS KESEHATAN', $barisData[2]['alasan']);

        // Confirm import
        $confirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token,
        ]);

        $confirmResp->assertStatus(201);
        $confirmResp->assertJson([
            'jenis_sumber' => 'igd',
            'jumlah_baru' => 1,
        ]);

        // Check inserted visit and detail_json
        $visit = Kunjungan::where('id_kunjungan_simrs', 500001)->first();
        $this->assertNotNull($visit);
        $this->assertSame('IGD', $visit->jenisLayanan->nama);

        $detail = $visit->detail_json;
        $this->assertIsArray($detail);
        $this->assertSame('UMUM', $detail['poli_asal']);
        $this->assertSame('KRS', $detail['tindak_lanjut_igd']);
        $this->assertSame('Klaim OK', $detail['keterangan_klaim']);
        $this->assertSame('Catatan IGD 1', $detail['keterangan']);

        // Must not contain validator info
        $this->assertArrayNotHasKey('validator', $detail);
        $this->assertArrayNotHasKey('VALIDATOR', $detail);
        $this->assertStringNotContainsString('Validator Secret', json_encode($detail));
    }

    public function test_rawat_jalan_format_spesialis_alias_and_eklaim_booleans(): void
    {
        $headers = [
            'id kunjungan',
            'tanggal registrasi',
            'no rm',
            'pasien',
            'jenis kelamin',
            'umur',
            'spesialis', // Alias of poli
            'dpjp',
            'asuransi',
            'no asuransi',
            'sep',
            'keterangan', // Alias of catatan
            'eklaim_buat_klaim',
            'eklaim_grouping_inacbg',
            'eklaim_final_inacbg',
            'eklaim_finalisasi_klaim',
            'eklaim_datacenter',
            'petugas_validasi',
        ];

        $rows = [
            [
                '500010',
                '11-10-2026 09:00',
                '00012345',
                'Pasien Rawat Jalan 1',
                'P',
                '45',
                'Penyakit Dalam',
                'dr. Sp.PD',
                'BPJS KESEHATAN',
                '00099',
                '0205R0121026V000010',
                'Catatan Rawat Jalan',
                'True',
                'False',
                '1',
                '0',
                '',
                'Petugas Rahasia',
            ],
        ];

        $file = $this->createCsvFile('export_rajal.csv', $headers, $rows);

        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $file,
        ]);

        $previewResp->assertStatus(200);
        $previewResp->assertJson([
            'jenis_sumber' => 'rawat_jalan',
            'total_baris' => 1,
            'baris_baru' => 1,
        ]);

        $token = $previewResp->json('preview_token');

        // Confirm
        $confirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token,
        ]);
        $confirmResp->assertStatus(201);

        $visit = Kunjungan::where('id_kunjungan_simrs', 500010)->first();
        $this->assertNotNull($visit);
        $this->assertSame('Penyakit Dalam', $visit->jenisLayanan->nama);

        $detail = $visit->detail_json;
        $this->assertIsArray($detail);
        $this->assertNotNull($detail['eklaim']);
        $this->assertTrue($detail['eklaim']['buat_klaim']);
        $this->assertFalse($detail['eklaim']['grouping_inacbg']);
        $this->assertTrue($detail['eklaim']['final_inacbg']);
        $this->assertFalse($detail['eklaim']['finalisasi_klaim']);
        $this->assertNull($detail['eklaim']['datacenter']);

        // Ensure validator is not saved
        $this->assertArrayNotHasKey('petugas_validasi', $detail);
        $this->assertStringNotContainsString('Petugas Rahasia', json_encode($detail));
    }

    public function test_hemodialisa_and_fisioterapi_format_detections(): void
    {
        // 1. Hemodialisa file (all rows Hemodialisa)
        $hdHeaders = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP'];
        $hdRows = [
            ['500021', '12-10-2026 08:00', '000000001', 'Pasien HD 1', 'Hemodialisa', 'BPJS', '0205R0121026V000021'],
            ['500022', '12-10-2026 09:00', '000000002', 'Pasien HD 2', 'hemodialisa', 'BPJS', '0205R0121026V000022'],
        ];
        $hdFile = $this->createCsvFile('export_hd.csv', $hdHeaders, $hdRows);

        $hdResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $hdFile]);
        $hdResp->assertStatus(200);
        $hdResp->assertJson(['jenis_sumber' => 'hemodialisa']);

        // 2. Fisioterapi file (all rows in {Fisioterapi, Okupasi Terapi, Terapi Wicara, Rehab Medik})
        $fisioHeaders = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLI', 'ASURANSI', 'SEP'];
        $fisioRows = [
            ['500031', '13-10-2026 08:00', '000000003', 'Pasien Fisio 1', 'Fisioterapi', 'BPJS', '0205R0121026V000031'],
            ['500032', '13-10-2026 08:30', '000000004', 'Pasien Fisio 2', 'Terapi Wicara', 'BPJS', '0205R0121026V000032'],
            ['500033', '13-10-2026 09:00', '000000005', 'Pasien Fisio 3', 'Okupasi Terapi', 'BPJS', '0205R0121026V000033'],
        ];
        $fisioFile = $this->createCsvFile('export_fisio.csv', $fisioHeaders, $fisioRows);

        $fisioResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $fisioFile]);
        $fisioResp->assertStatus(200);
        $fisioResp->assertJson(['jenis_sumber' => 'fisioterapi']);
    }

    public function test_sep_batal_classification_dashboard_and_fragmentasi_exclusion(): void
    {
        $headers = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP', 'CATATAN'];
        $rows = [
            // Row 1: SEP string is "BATAL"
            ['500041', '14-10-2026 08:00', '000000041', 'Pasien Batal 1', 'Bedah Umum', 'BPJS', 'BATAL', 'Kunjungan dibatalkan'],
            // Row 2: Catatan string is "BATAL"
            ['500042', '14-10-2026 08:30', '000000041', 'Pasien Batal 2', 'Bedah Umum', 'BPJS', '0205R0121026V000042', 'batal'],
            // Row 3: Normal valid SEP
            ['500043', '14-10-2026 09:00', '000000041', 'Pasien Normal 3', 'Bedah Umum', 'BPJS', '0205R0121026V000043', 'Normal'],
        ];

        $file = $this->createCsvFile('export_batal.csv', $headers, $rows);

        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file]);
        $previewResp->assertStatus(200);
        $previewResp->assertJson([
            'sep' => [
                'valid' => 1,
                'rawat_inap' => 0,
                'tidak_valid' => 0,
                'batal' => 2,
            ],
        ]);

        $token = $previewResp->json('preview_token');
        $this->actingAs($this->picUser)->postJson('/api/imports', ['preview_token' => $token])->assertStatus(201);

        // Verify visits in DB
        $v1 = Kunjungan::where('id_kunjungan_simrs', 500041)->first();
        $this->assertSame('batal', $v1->sep_jenis);
        $this->assertFalse((bool) $v1->sep_valid);

        $v2 = Kunjungan::where('id_kunjungan_simrs', 500042)->first();
        $this->assertSame('batal', $v2->sep_jenis);
        $this->assertFalse((bool) $v2->sep_valid);

        // Check Dashboard summary: 'batal' is counted separately from 'tidak_valid'
        $dashResp = $this->actingAs($this->picUser)->getJson('/api/dashboard/ringkasan?bulan=2026-10');
        $dashResp->assertStatus(200);
        $dashResp->assertJson([
            'sep' => [
                'batal' => 2,
                'tidak_valid' => 0,
            ],
        ]);

        // Check filter sep_jenis=batal on kunjungan index
        $indexResp = $this->actingAs($this->picUser)->getJson('/api/kunjungan?sep_jenis=batal');
        $indexResp->assertStatus(200);
        $this->assertSame(2, $indexResp->json('meta.total'));

        // Check saran fragmentasi: kunjungan batal must NOT be clustered into saran fragmentasi
        $saranResp = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-10&tanggal_sampai=2026-10-20');
        $saranResp->assertStatus(200);
        $dikecualikan = $saranResp->json('dikecualikan');
        $this->assertArrayHasKey('batal', $dikecualikan);
        $this->assertSame(2, $dikecualikan['batal']);
    }

    public function test_preview_baris_pagination_filtering_and_security(): void
    {
        $headers = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP', 'CATATAN', 'TINDAK LANJUT'];
        $rows = [
            ['500051', '15-10-2026 08:00', '000000051', 'Pasien Alpha Satu', 'UMUM', 'BPJS - INACBGS', '0205R0121026V000051', 'Catatan 1', 'KRS'],
            ['500052', '15-10-2026 08:30', '000000052', 'Pasien Beta Dua', 'UMUM', 'UMUM', '0205R0121026V000052', 'Catatan 2', 'RAWAT'],
            ['500053', 'INVALID_DATE', '000000053', 'Pasien Gamma Tiga', 'UMUM', 'BPJS - INACBGS', '0205R0121026V000053', 'Catatan 3', 'KRS'],
        ];

        $file = $this->createCsvFile('export_preview_baris.csv', $headers, $rows);

        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file]);
        $previewResp->assertStatus(200);
        $token = $previewResp->json('preview_token');

        // 1. Another user cannot access preview baris (403)
        $this->actingAs($this->otherPicUser)
            ->getJson("/api/imports/preview/{$token}/baris")
            ->assertStatus(403);

        // 2. Expired or non-existent token (410)
        $this->actingAs($this->picUser)
            ->getJson('/api/imports/preview/pv_invalidtoken/baris')
            ->assertStatus(410);

        // 3. Filter by status: ditolak_asuransi
        $filterStatusResp = $this->actingAs($this->picUser)
            ->getJson("/api/imports/preview/{$token}/baris?status=ditolak_asuransi");
        $filterStatusResp->assertStatus(200);
        $this->assertSame(1, $filterStatusResp->json('meta.total'));
        $this->assertSame('Pasien Beta Dua', $filterStatusResp->json('data.0.nama_pasien'));

        // 4. Search q: "alpha"
        $searchResp = $this->actingAs($this->picUser)
            ->getJson("/api/imports/preview/{$token}/baris?q=alpha");
        $searchResp->assertStatus(200);
        $this->assertSame(1, $searchResp->json('meta.total'));
        $this->assertSame('Pasien Alpha Satu', $searchResp->json('data.0.nama_pasien'));

        // 5. Pagination per_page=1
        $pageResp = $this->actingAs($this->picUser)
            ->getJson("/api/imports/preview/{$token}/baris?per_page=1&page=2");
        $pageResp->assertStatus(200);
        $this->assertSame(3, $pageResp->json('meta.total'));
        $this->assertSame(1, count($pageResp->json('data')));
        $this->assertSame(2, $pageResp->json('meta.current_page'));
    }

    public function test_batch_confirmation_atomic_rollback_on_failure(): void
    {
        // File 1: Valid file
        $f1Headers = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP'];
        $f1Rows = [
            ['500061', '16-10-2026 08:00', '000000061', 'Pasien Batch Satu', 'Hemodialisa', 'BPJS', '0205R0121026V000061'],
        ];
        $file1 = $this->createCsvFile('batch_1.csv', $f1Headers, $f1Rows);
        $token1 = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file1])->json('preview_token');

        // File 2: Preview data tampered to cause failure during transaction (e.g. invalid poli)
        $f2Headers = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP'];
        $f2Rows = [
            ['500062', '16-10-2026 09:00', '000000062', 'Pasien Batch Dua', 'Hemodialisa', 'BPJS', '0205R0121026V000062'],
        ];
        $file2 = $this->createCsvFile('batch_2.csv', $f2Headers, $f2Rows);
        $token2 = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file2])->json('preview_token');

        // Tamper token 2 cached data so it requests an impossible poliklinik during confirm without creating master
        $cached2 = Cache::get('nuha_import_'.$token2);
        $cached2['jenis_layanan_baru'] = []; // Prevents creation of the unknown poli
        $cached2['rows'][0]['poliklinik'] = 'POLI_YANG_BENAR_BENAR_TIDAK_ADA_DI_DATABASE';
        Cache::put('nuha_import_'.$token2, $cached2, now()->addMinutes(10));

        // Attempt batch confirm
        $batchResp = $this->actingAs($this->picUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token1, $token2],
        ]);

        $batchResp->assertStatus(422);

        // Assert ATOMIC ROLLBACK: File 1's visit 500061 must NOT be saved!
        $this->assertDatabaseMissing('kunjungan', ['id_kunjungan_simrs' => 500061]);
        $this->assertDatabaseMissing('import_batches', ['nama_file' => 'batch_1.csv']);
    }

    public function test_batch_confirmation_successful_with_cross_file_deduplication(): void
    {
        // File 1: Has visit 500071 and 500072
        $f1Headers = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP'];
        $f1Rows = [
            ['500071', '17-10-2026 08:00', '000000071', 'Pasien F1 1', 'Hemodialisa', 'BPJS', '0205R0121026V000071'],
            ['500072', '17-10-2026 08:30', '000000072', 'Pasien F1 2', 'Hemodialisa', 'BPJS', '0205R0121026V000072'],
        ];
        $file1 = $this->createCsvFile('cross_1.csv', $f1Headers, $f1Rows);
        $token1 = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file1])->json('preview_token');

        // File 2: Has visit 500072 (cross-file duplicate!) and new visit 500073
        $f2Headers = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP'];
        $f2Rows = [
            ['500072', '17-10-2026 08:30', '000000072', 'Pasien F1 2', 'Hemodialisa', 'BPJS', '0205R0121026V000072'],
            ['500073', '17-10-2026 09:00', '000000073', 'Pasien F2 3', 'Hemodialisa', 'BPJS', '0205R0121026V000073'],
        ];
        $file2 = $this->createCsvFile('cross_2.csv', $f2Headers, $f2Rows);
        $token2 = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file2])->json('preview_token');

        $batchResp = $this->actingAs($this->picUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token1, $token2],
        ]);

        $batchResp->assertStatus(201);
        $data = $batchResp->json('data');
        $this->assertCount(2, $data);

        // Batch 1 has 2 new visits, 0 skipped
        $this->assertSame(2, $data[0]['jumlah_baru']);
        $this->assertSame(0, $data[0]['jumlah_dilewati']);
        $this->assertSame('hemodialisa', $data[0]['jenis_sumber']);

        // Batch 2 has 1 new visit (500073), 1 skipped (500072 duplicate from File 1)
        $this->assertSame(1, $data[1]['jumlah_baru']);
        $this->assertSame(1, $data[1]['jumlah_dilewati']);
        $this->assertSame('hemodialisa', $data[1]['jenis_sumber']);

        // Check history includes jenis_sumber
        $histResp = $this->actingAs($this->picUser)->getJson('/api/imports');
        $histResp->assertStatus(200);
        $this->assertSame('hemodialisa', $histResp->json('data.0.jenis_sumber'));

        // Re-importing File 1 preview should now detect 0 new rows (baris_baru: 0, baris_sudah_ada: 2)
        $reimportFile = $this->createCsvFile('cross_1.csv', $f1Headers, $f1Rows);
        $reimportResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $reimportFile]);
        $reimportResp->assertStatus(200);
        $this->assertSame(0, $reimportResp->json('baris_baru'));
        $this->assertSame(2, $reimportResp->json('baris_sudah_ada'));
    }

    public function test_import_max_rows_limit_returns_422(): void
    {
        config(['sigapp.import_max_rows' => 2]);

        $headers = ['ID KUNJUNGAN', 'TANGGAL REGISTRASI', 'NO RM', 'PASIEN', 'POLIKLINIK', 'ASURANSI', 'SEP'];
        $rows = [
            ['500081', '18-10-2026 08:00', '000000081', 'Pasien Limit 1', 'Hemodialisa', 'BPJS', '0205R0121026V000081'],
            ['500082', '18-10-2026 08:30', '000000082', 'Pasien Limit 2', 'Hemodialisa', 'BPJS', '0205R0121026V000082'],
            ['500083', '18-10-2026 09:00', '000000083', 'Pasien Limit 3', 'Hemodialisa', 'BPJS', '0205R0121026V000083'],
        ];

        $file = $this->createCsvFile('limit_rows.csv', $headers, $rows);

        $resp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file]);
        $resp->assertStatus(422);
        $resp->assertJsonFragment([
            'message' => 'Jumlah baris (3) melebihi batas maksimal 2 baris.',
        ]);
    }

    public function test_pasien_column_is_not_overwritten_by_nama_validasi_casemix(): void
    {
        $headers = [
            'ID KUNJUNGAN',
            'TANGGAL REGISTRASI',
            'NO RM',
            'PASIEN',
            'SPESIALIS',
            'ASURANSI',
            'SEP',
            'NAMA VALIDASI CASEMIX',
        ];

        $rows = [
            ['600001', '20-10-2026 08:00', '000099991', 'Budi Santoso Asli', 'Bedah Onkologi', 'BPJS', '0205R0121026V000091', 'dr. Verifikator Casemix'],
            ['600002', '20-10-2026 08:30', '000099992', 'Siti Rahma Asli', 'Bedah Onkologi', 'BPJS', '0205R0121026V000092', 'Petugas Validator'],
        ];

        $file = $this->createCsvFile('casemix_with_validator.csv', $headers, $rows);

        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', ['file' => $file]);
        $previewResp->assertStatus(200);

        $token = $previewResp->json('preview_token');

        // Check baris endpoint
        $barisResp = $this->actingAs($this->picUser)->getJson("/api/imports/preview/{$token}/baris");
        $barisResp->assertStatus(200);
        $barisData = $barisResp->json('data');

        $this->assertSame('Budi Santoso Asli', $barisData[0]['nama_pasien']);
        $this->assertSame('Siti Rahma Asli', $barisData[1]['nama_pasien']);

        // Check confirmation and stored kunjungan record
        $confirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', ['preview_token' => $token]);
        $confirmResp->assertStatus(201);

        $kunjungan1 = Kunjungan::where('id_kunjungan_simrs', 600001)->first();
        $this->assertNotNull($kunjungan1);
        $this->assertSame('Budi Santoso Asli', $kunjungan1->nama_pasien);
        $this->assertNotSame('dr. Verifikator Casemix', $kunjungan1->nama_pasien);
    }
}
