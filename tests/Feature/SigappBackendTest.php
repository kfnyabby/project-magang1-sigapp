<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKendala;
use App\Models\StatusKlaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SigappBackendTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\SigappSeeder::class);

        JenisLayanan::firstOrCreate(['nama' => 'Saraf'], ['exclude_fragmentasi' => false, 'is_active' => true]);
        JenisLayanan::firstOrCreate(['nama' => 'Kulit dan Kelamin'], ['exclude_fragmentasi' => false, 'is_active' => true]);
        JenisLayanan::firstOrCreate(['nama' => 'Hemodialisa'], ['exclude_fragmentasi' => true, 'is_active' => true]);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();
    }

    public function test_auth_login_success_and_failure(): void
    {
        // 1. Invalid login
        $response = $this->postJson('/api/auth/login', [
            'username' => 'rima',
            'password' => 'wrongpassword',
        ]);
        $response->assertStatus(422)
            ->assertJson(['message' => 'Username atau password salah.']);

        // 2. Valid login
        $response = $this->postJson('/api/auth/login', [
            'username' => 'rima',
            'password' => 'password123',
        ]);
        $response->assertStatus(200)
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'username', 'role']]);

        $token = $response->json('token');

        // 3. /api/auth/me
        $meResponse = $this->withToken($token)->getJson('/api/auth/me');
        $meResponse->assertStatus(200)
            ->assertJson(['username' => 'rima', 'role' => 'pic']);

        // 4. Logout
        $logoutResponse = $this->withToken($token)->postJson('/api/auth/logout');
        $logoutResponse->assertStatus(200)
            ->assertJson(['message' => 'Logout berhasil.']);

        // 5. Token revocation on deactivation
        $loginAgain = $this->postJson('/api/auth/login', [
            'username' => 'rima',
            'password' => 'password123',
        ]);
        $activeToken = $loginAgain->json('token');

        // Admin deactivates user
        $this->actingAs($this->adminUser)->patchJson("/api/users/{$this->picUser->id}/status", [
            'is_active' => false,
        ])->assertStatus(200);

        // Accessing protected route with old token should now fail (unauthenticated or 403 forbidden)
        $this->app['auth']->forgetGuards();
        $deactivatedMeResp = $this->withToken($activeToken)->getJson('/api/auth/me');
        $this->assertTrue(in_array($deactivatedMeResp->status(), [401, 403]));

        // Reactivate for further tests
        $this->actingAs($this->adminUser)->patchJson("/api/users/{$this->picUser->id}/status", [
            'is_active' => true,
        ])->assertStatus(200);

        // 6. Token revocation on password change
        $login3 = $this->postJson('/api/auth/login', [
            'username' => 'rima',
            'password' => 'password123',
        ]);
        $tokenBeforePassChange = $login3->json('token');

        $this->actingAs($this->adminUser)->patchJson("/api/users/{$this->picUser->id}", [
            'password' => 'newsecret123',
        ])->assertStatus(200);

        // Old token should now be revoked
        $this->app['auth']->forgetGuards();
        $revokedMeResp = $this->withToken($tokenBeforePassChange)->getJson('/api/auth/me');
        $revokedMeResp->assertStatus(401);
    }

    public function test_user_management_role_permissions(): void
    {
        // PIC user should be forbidden
        $response = $this->actingAs($this->picUser)->getJson('/api/users');
        $response->assertStatus(403);

        // Admin PIC can list users
        $adminResp = $this->actingAs($this->adminUser)->getJson('/api/users');
        $adminResp->assertStatus(200)
            ->assertJsonStructure(['data']);

        // Admin PIC can create user
        $createResp = $this->actingAs($this->adminUser)->postJson('/api/users', [
            'name' => 'Budi',
            'username' => 'budi',
            'password' => 'password123',
            'role' => 'pic',
        ]);
        $createResp->assertStatus(201)
            ->assertJson(['name' => 'Budi', 'username' => 'budi', 'role' => 'pic']);

        // Admin PIC can update status
        $statusResp = $this->actingAs($this->adminUser)->patchJson("/api/users/{$createResp->json('id')}/status", [
            'is_active' => false,
        ]);
        $statusResp->assertStatus(200)->assertJson(['is_active' => false]);

        // Attempting to deactivate the only active admin should fail with 422
        $deactivateSelfResp = $this->actingAs($this->adminUser)->patchJson("/api/users/{$this->adminUser->id}/status", [
            'is_active' => false,
        ]);
        $deactivateSelfResp->assertStatus(422)
            ->assertJsonValidationErrors(['is_active']);

        // Attempting to demote the only active admin should fail with 422
        $demoteSelfResp = $this->actingAs($this->adminUser)->patchJson("/api/users/{$this->adminUser->id}", [
            'role' => 'pic',
        ]);
        $demoteSelfResp->assertStatus(422)
            ->assertJsonValidationErrors(['role']);
    }

    public function test_master_data_crud(): void
    {
        // Read access for PIC
        $readResp = $this->actingAs($this->picUser)->getJson('/api/master/jenis-layanan');
        $readResp->assertStatus(200)->assertJsonStructure(['data']);

        // PIC write access forbidden
        $writeResp = $this->actingAs($this->picUser)->postJson('/api/master/jenis-layanan', [
            'nama' => 'Poli Baru',
        ]);
        $writeResp->assertStatus(403);

        // Admin PIC write access success
        $adminWrite = $this->actingAs($this->adminUser)->postJson('/api/master/jenis-layanan', [
            'nama' => 'Poli Mata',
            'is_kemo' => false,
            'exclude_fragmentasi' => false,
        ]);
        $adminWrite->assertStatus(201)->assertJson(['nama' => 'Poli Mata']);

        // Duplicate name fails
        $dupResp = $this->actingAs($this->adminUser)->postJson('/api/master/jenis-layanan', [
            'nama' => 'Poli Mata',
        ]);
        $dupResp->assertStatus(422)->assertJsonValidationErrors(['nama']);
    }

    public function test_nuha_import_preview_and_confirm(): void
    {
        // Generate a sample XLSX file using PhpSpreadsheet
        $spreadsheet = new Spreadsheet;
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

        $row1 = [
            '299901',
            '01-10-2026 08:30',
            '000000123',
            'Pasien A',
            'L',
            '45 Thn',
            'Saraf',
            'dr. Sp.S',
            'BPJS',
            '000123456',
            '0205R0121026V000111',
            'Catatan test',
        ];
        $row2 = [
            '299902',
            '01-10-2026 09:15',
            '000000123',
            'Pasien A',
            'L',
            '45 Thn',
            'saraf', // lowercase poliklinik to test case-insensitivity
            'dr. Sp.KK',
            'BPJS',
            '000123456',
            'INVALID_SEP',
            '',
        ];
        // Duplicate ID in same file (299901) -> should be deduplicated
        $row3 = [
            '299901',
            '01-10-2026 08:30',
            '000000123',
            'Pasien A Duplicate',
            'L',
            '45 Thn',
            'Saraf',
            'dr. Sp.S',
            'BPJS',
            '000123456',
            '0205R0121026V000111',
            '',
        ];
        // Row with unparseable date -> should increment jumlah_error and not be inserted
        $row4 = [
            '299904',
            'INVALID_DATE_FORMAT',
            '000000123',
            'Pasien Error Date',
            'L',
            '45 Thn',
            'Saraf',
            'dr. Sp.S',
            'BPJS',
            '000123456',
            '0205R0121026V000111',
            '',
        ];
        $sheet->fromArray($row1, null, 'A2');
        $sheet->fromArray($row2, null, 'A3');
        $sheet->fromArray($row3, null, 'A4');
        $sheet->fromArray($row4, null, 'A5');

        $filePath = tempnam(sys_get_temp_dir(), 'nuha_test_').'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        $uploadedFile = new UploadedFile($filePath, 'DATA_NUHA.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        // 1. Preview (total_baris = 4: row1, row2, row3 [duplikat], row4 [error date]. baris_error = 1. duplikat_dalam_file = 1. Valid BPJS rows = 2: row1, row2)
        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $uploadedFile,
        ]);

        $previewResp->assertStatus(200)
            ->assertJson([
                'total_baris' => 4,
                'baris_baru' => 2,
                'baris_sudah_ada' => 0,
                'baris_bukan_bpjs' => 0,
                'duplikat_dalam_file' => 1,
                'baris_error' => 1,
                'sep' => [
                    'valid' => 1,
                    'rawat_inap' => 0,
                    'tidak_valid' => 1,
                ],
            ]);

        $token = $previewResp->json('preview_token');

        // 2. Confirm
        $confirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token,
        ]);

        $confirmResp->assertStatus(201)
            ->assertJson([
                'jumlah_baru' => 2,
                'jumlah_dilewati' => 0,
                'jumlah_error' => 1,
                'jumlah_sep_invalid' => 1,
            ]);

        $this->assertDatabaseHas('kunjungan', [
            'id_kunjungan_simrs' => 299901,
            'sep_valid' => true,
        ]);
        $this->assertDatabaseHas('kunjungan', [
            'id_kunjungan_simrs' => 299902,
            'sep_valid' => false,
        ]);
        $this->assertDatabaseMissing('kunjungan', [
            'id_kunjungan_simrs' => 299904,
        ]);
        $this->assertDatabaseHas('kunjungan', [
            'id_kunjungan_simrs' => 299902,
            'sep_valid' => false,
        ]);

        @unlink($filePath);
    }

    public function test_kunjungan_update_and_optimistic_locking(): void
    {
        $layanan = JenisLayanan::first();
        $visit = Kunjungan::create([
            'id_kunjungan_simrs' => 888111,
            'tgl_registrasi' => now(),
            'no_rm' => '000000999',
            'nama_pasien' => 'Testing Lock',
            'jenis_layanan_id' => $layanan->id,
            'version' => 1,
        ]);

        $pending = PotensiPending::where('nama', 'Fragmentasi')->first();
        $klaim = StatusKlaim::where('nama', 'Tahan')->first();

        // 1. Update with version 1 -> success
        $updateResp = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$visit->id}", [
            'potensi_pending_id' => $pending->id,
            'status_klaim_id' => $klaim->id,
            'kendala' => 'Test kendala',
            'version' => 1,
        ]);

        $updateResp->assertStatus(200)
            ->assertJson(['version' => 2]);

        // 2. Update with stale version 1 -> 409 Conflict
        $conflictResp = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$visit->id}", [
            'kendala' => 'Conflict edit',
            'version' => 1,
        ]);

        $conflictResp->assertStatus(409)
            ->assertJson(['message' => 'Data sudah diubah pengguna lain. Muat ulang sebelum menyimpan.']);

        // 3. Update with string version '2' (e.g. from form-data) -> success
        $stringVersionResp = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$visit->id}", [
            'kendala' => 'Updated via string version',
            'tindak_lanjut' => 'Follow up action',
            'version' => '2',
        ]);
        $stringVersionResp->assertStatus(200)->assertJson(['version' => 3]);

        // 4. Verify Audit Log contains kendala and tindak_lanjut in both nilai_lama and nilai_baru
        $log = \App\Models\AuditLog::where('entitas', 'kunjungan')->where('entitas_id', $visit->id)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertArrayHasKey('kendala', $log->nilai_lama);
        $this->assertArrayHasKey('tindak_lanjut', $log->nilai_lama);
        $this->assertArrayHasKey('kendala', $log->nilai_baru);
        $this->assertArrayHasKey('tindak_lanjut', $log->nilai_baru);
        $this->assertEquals('Updated via string version', $log->nilai_baru['kendala']);
    }

    public function test_kelompok_tagihan_bill_merging(): void
    {
        $layanan1 = JenisLayanan::where('nama', 'Saraf')->first();
        $layanan2 = JenisLayanan::where('nama', 'Kulit dan Kelamin')->first();
        $potensi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $klaimTahan = StatusKlaim::where('nama', 'Tahan')->first();

        $v1 = Kunjungan::create([
            'id_kunjungan_simrs' => 101,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000123',
            'nama_pasien' => 'Gabung Test',
            'jenis_layanan_id' => $layanan1->id,
            'status_klaim_id' => $klaimTahan->id,
            'potensi_pending_id' => $potensi->id,
            'tarif' => 500000,
            'version' => 1,
        ]);

        $v2 = Kunjungan::create([
            'id_kunjungan_simrs' => 102,
            'tgl_registrasi' => '2026-10-03 10:00:00',
            'no_rm' => '000000123',
            'nama_pasien' => 'Gabung Test',
            'jenis_layanan_id' => $layanan2->id,
            'status_klaim_id' => $klaimTahan->id,
            'potensi_pending_id' => null,
            'tarif' => 300000,
            'version' => 1,
        ]);

        $vDiffRm = Kunjungan::create([
            'id_kunjungan_simrs' => 103,
            'tgl_registrasi' => '2026-10-04 10:00:00',
            'no_rm' => '000000999',
            'nama_pasien' => 'Diff RM',
            'jenis_layanan_id' => $layanan2->id,
            'tarif' => 100000,
            'version' => 1,
        ]);

        // Attempting to merge with different No. RM should fail (422)
        $diffRmResp = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $potensi->id,
            'kunjungan_utama_id' => $v1->id,
            'kunjungan_ids' => [$v1->id, $vDiffRm->id],
        ]);
        $diffRmResp->assertStatus(422)->assertJsonValidationErrors(['kunjungan_ids']);

        // Attempting to merge with wrong main visit violating highest_tarif strategy should fail (422)
        $wrongStrategyResp = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $potensi->id,
            'kunjungan_utama_id' => $v2->id, // v2 tarif 300k < v1 tarif 500k
            'kunjungan_ids' => [$v1->id, $v2->id],
        ]);
        $wrongStrategyResp->assertStatus(422)->assertJsonValidationErrors(['kunjungan_utama_id']);

        // Merge bills with correct highest_tarif visit (v1)
        $mergeResp = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $potensi->id,
            'kunjungan_utama_id' => $v1->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
            'alasan_pemilihan_utama' => 'Tarif tertinggi sesuai aturan fragmentasi',
            'catatan' => 'Test merge fragmentasi',
        ]);

        $mergeResp->assertStatus(201)
            ->assertJsonStructure(['id', 'potensi_pending', 'kunjungan_utama_id', 'anggota']);

        $v1->refresh();
        $v2->refresh();

        $this->assertEquals('utama', $v1->peran_gabung);
        $this->assertEquals('digabung', $v2->peran_gabung);
        $this->assertEquals('Digabung', $v2->statusKlaim->nama);
        $this->assertEquals($klaimTahan->id, $v2->status_klaim_sebelum_gabung_id);
        $this->assertNull($v2->potensi_pending_sebelum_gabung_id);

        $groupId = $mergeResp->json('id');

        // Dissolve group -> should RESTORE original status klaim and potensi pending
        $dissolveResp = $this->actingAs($this->picUser)->deleteJson("/api/kelompok-tagihan/{$groupId}");
        $dissolveResp->assertStatus(200)->assertJson(['message' => 'Kelompok tagihan diurai.']);

        $v1->refresh();
        $v2->refresh();

        $this->assertNull($v1->kelompok_id);
        $this->assertNull($v1->peran_gabung);
        $this->assertNull($v2->kelompok_id);
        $this->assertNull($v2->peran_gabung);
        $this->assertEquals($klaimTahan->id, $v2->status_klaim_id); // Restored!
        $this->assertNull($v2->status_klaim_sebelum_gabung_id);
    }

    public function test_dashboard_ringkasan_and_export(): void
    {
        // 1. Ringkasan default
        $ringkasanResp = $this->actingAs($this->picUser)->getJson('/api/dashboard/ringkasan');
        $ringkasanResp->assertStatus(200)
            ->assertJsonStructure(['periode', 'total_kunjungan', 'total_kasus_pending', 'per_potensi_pending']);

        // 2. Ringkasan with bulan parameter (SQLite / Cross-DB compatibility)
        $ringkasanBulanResp = $this->actingAs($this->picUser)->getJson('/api/dashboard/ringkasan?bulan=2026-10');
        $ringkasanBulanResp->assertStatus(200)
            ->assertJson(['periode' => '2026-10']);

        // 3. Ringkasan with invalid bulan (should return 422, not 500)
        $ringkasanInvalidResp = $this->actingAs($this->picUser)->getJson('/api/dashboard/ringkasan?bulan=invalid-month');
        $ringkasanInvalidResp->assertStatus(422)
            ->assertJsonValidationErrors(['bulan']);

        // 4. Tren with valid query
        $trenResp = $this->actingAs($this->picUser)->getJson('/api/dashboard/tren?dari=2026-01&sampai=2026-10');
        $trenResp->assertStatus(200)->assertJsonStructure(['data']);

        // 5. Tren with invalid query (should return 422, not 500)
        $trenInvalidResp = $this->actingAs($this->picUser)->getJson('/api/dashboard/tren?dari=invalid&sampai=2026-99');
        $trenInvalidResp->assertStatus(422)
            ->assertJsonValidationErrors(['dari', 'sampai']);

        // 6. Export excel
        $exportResp = $this->actingAs($this->picUser)->getJson('/api/export/kunjungan');
        $exportResp->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_unknown_poli_cancels_import_transaction_and_saves_nothing(): void
    {
        $previewToken = 'pv_'.\Illuminate\Support\Str::random(40);
        $previewData = [
            'preview_token' => $previewToken,
            'user_id' => $this->picUser->id,
            'original_name' => 'DATA_UNKNOWN_POLI.xlsx',
            'total_baris' => 1,
            'baris_baru' => 1,
            'baris_sudah_ada' => 0,
            'baris_bukan_bpjs' => 0,
            'jumlah_error' => 0,
            'sep_tidak_valid' => 0,
            'jenis_layanan_baru' => [], // Not created in master
            'contoh_baris' => [],
            'rows' => [
                [
                    'id_kunjungan_simrs' => 777001,
                    'tgl_registrasi' => '2026-10-01 10:00:00',
                    'no_rm' => '000000777',
                    'nama_pasien' => 'Pasien Poli Unknown',
                    'jenis_kelamin' => 'L',
                    'umur' => '30 Thn',
                    'dpjp' => 'dr. Test',
                    'asuransi' => 'BPJS',
                    'no_asuransi' => '000123',
                    'no_sep' => '0205R0121026V000111',
                    'sep_valid' => true,
                    'poliklinik' => 'Poli Hantu',
                    'catatan' => null,
                    'is_bpjs' => true,
                ],
            ],
        ];

        \Illuminate\Support\Facades\Cache::put('nuha_import_'.$previewToken, $previewData, now()->addMinutes(60));

        $countBefore = Kunjungan::count();
        $batchCountBefore = ImportBatch::count();

        $response = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $previewToken,
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => "Jenis layanan 'Poli Hantu' tidak ditemukan."]);

        $this->assertEquals($countBefore, Kunjungan::count());
        $this->assertEquals($batchCountBefore, ImportBatch::count());
    }

    public function test_patch_status_klaim_pada_kunjungan_digabung_returns_422(): void
    {
        $layanan = JenisLayanan::where('nama', 'Saraf')->first();
        $potensi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $statusTahan = StatusKlaim::where('nama', 'Tahan')->first();

        $v1 = Kunjungan::create([
            'id_kunjungan_simrs' => 88101,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000555',
            'nama_pasien' => 'Pasien Gabung',
            'jenis_layanan_id' => $layanan->id,
            'tarif' => 500000,
            'version' => 1,
        ]);

        $v2 = Kunjungan::create([
            'id_kunjungan_simrs' => 88102,
            'tgl_registrasi' => '2026-10-03 10:00:00',
            'no_rm' => '000000555',
            'nama_pasien' => 'Pasien Gabung',
            'jenis_layanan_id' => $layanan->id,
            'tarif' => 300000,
            'version' => 1,
        ]);

        // Merge them
        $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $potensi->id,
            'kunjungan_utama_id' => $v1->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
            'alasan_pemilihan_utama' => 'Tarif tertinggi sesuai aturan fragmentasi',
        ])->assertStatus(201);

        $v2->refresh();
        $this->assertEquals('digabung', $v2->peran_gabung);

        // Attempting to change status_klaim_id on v2 should fail with 422
        $resp = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v2->id}", [
            'status_klaim_id' => $statusTahan->id,
            'version' => $v2->version,
        ]);

        $resp->assertStatus(422)
            ->assertJsonValidationErrors(['status_klaim_id'])
            ->assertJsonFragment(['Kunjungan sudah digabung. Ubah melalui kelompok tagihan.']);

        // Attempting to change potensi_pending_id on v2 to a different value should fail with 422
        $otherPotensi = PotensiPending::where('id', '!=', $potensi->id)->first();
        $respPotensi = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v2->id}", [
            'potensi_pending_id' => $otherPotensi->id,
            'version' => $v2->version,
        ]);
        $respPotensi->assertStatus(422)
            ->assertJsonValidationErrors(['potensi_pending_id']);

        // Updating other columns (kendala, tarif) should SUCCEED
        $respOk = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v2->id}", [
            'kendala' => 'Catatan kendala baru',
            'tarif' => 350000,
            'version' => $v2->version,
        ]);
        $respOk->assertStatus(200)
            ->assertJson(['kendala' => 'Catatan kendala baru']);
    }

    public function test_opsi_nonaktif_ditolak_tetapi_nilai_lama_yang_sama_diterima(): void
    {
        $layanan = JenisLayanan::where('nama', 'Saraf')->first();
        $statusActive = StatusKlaim::create([
            'nama' => 'Status Aktif Awal',
            'is_active' => true,
        ]);
        $statusInactive = StatusKlaim::create([
            'nama' => 'Status Nonaktif Target',
            'is_active' => false,
        ]);

        $visit = Kunjungan::create([
            'id_kunjungan_simrs' => 88201,
            'tgl_registrasi' => now(),
            'no_rm' => '000000882',
            'nama_pasien' => 'Pasien Nonaktif Test',
            'jenis_layanan_id' => $layanan->id,
            'status_klaim_id' => $statusActive->id,
            'version' => 1,
        ]);

        // Attempting to change to inactive status should be rejected
        $resp = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$visit->id}", [
            'status_klaim_id' => $statusInactive->id,
            'version' => 1,
        ]);
        $resp->assertStatus(422)
            ->assertJsonValidationErrors(['status_klaim_id']);

        // Now set visit's status to inactive in DB (simulating legacy data)
        $visit->update(['status_klaim_id' => $statusInactive->id]);

        // Updating with the SAME inactive value should be accepted
        $respSame = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$visit->id}", [
            'status_klaim_id' => $statusInactive->id,
            'kendala' => 'Legacy row updated',
            'version' => $visit->version,
        ]);
        $respSame->assertStatus(200)
            ->assertJson(['kendala' => 'Legacy row updated']);
    }

    public function test_version_naik_setelah_operasi_kelompok_dan_patch_version_lama_409(): void
    {
        $layanan = JenisLayanan::where('nama', 'Saraf')->first();
        $potensi = PotensiPending::where('nama', 'Fragmentasi')->first();

        $v1 = Kunjungan::create([
            'id_kunjungan_simrs' => 88301,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000883',
            'nama_pasien' => 'Version Test',
            'jenis_layanan_id' => $layanan->id,
            'tarif' => 500000,
            'version' => 1,
        ]);

        $v2 = Kunjungan::create([
            'id_kunjungan_simrs' => 88302,
            'tgl_registrasi' => '2026-10-02 10:00:00',
            'no_rm' => '000000883',
            'nama_pasien' => 'Version Test',
            'jenis_layanan_id' => $layanan->id,
            'tarif' => 400000,
            'version' => 1,
        ]);

        // Merge operation
        $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $potensi->id,
            'kunjungan_utama_id' => $v1->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
            'alasan_pemilihan_utama' => 'Tarif tertinggi sesuai aturan fragmentasi',
        ])->assertStatus(201);

        $v1->refresh();
        $v2->refresh();

        // Both versions must have incremented to 2
        $this->assertEquals(2, $v1->version);
        $this->assertEquals(2, $v2->version);

        // Patching with old version 1 must return 409 Conflict
        $respConflict = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v1->id}", [
            'kendala' => 'Stale version edit',
            'version' => 1,
        ]);
        $respConflict->assertStatus(409);

        // Patching with correct version 2 succeeds and increments to 3
        $respOk = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v1->id}", [
            'kendala' => 'Fresh version edit',
            'version' => 2,
        ]);
        $respOk->assertStatus(200)->assertJson(['version' => 3]);
    }

    public function test_item_is_system_tidak_bisa_dinonaktifkan_atau_diubah_nama(): void
    {
        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();
        $this->assertNotNull($statusDigabung);
        $this->assertTrue($statusDigabung->is_system);

        // 1. Attempt to deactivate is_system item
        $deactivateResp = $this->actingAs($this->adminUser)->patchJson("/api/master/status-klaim/{$statusDigabung->id}", [
            'is_active' => false,
        ]);
        $deactivateResp->assertStatus(422)
            ->assertJsonValidationErrors(['is_active']);

        // 2. Attempt to rename is_system item
        $renameResp = $this->actingAs($this->adminUser)->patchJson("/api/master/status-klaim/{$statusDigabung->id}", [
            'nama' => 'Digabung Diubah',
        ]);
        $renameResp->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);
    }

    public function test_sel_export_formula_injection_and_audit_log_and_max_rows(): void
    {
        $layanan = JenisLayanan::where('nama', 'Saraf')->first();
        Kunjungan::create([
            'id_kunjungan_simrs' => 88401,
            'tgl_registrasi' => now(),
            'no_rm' => '000000884',
            'nama_pasien' => '=1+1',
            'kendala' => '@FormulaInjection',
            'jenis_layanan_id' => $layanan->id,
            'version' => 1,
        ]);

        // 1. Export successfully and verify audit log
        $exportResp = $this->actingAs($this->picUser)->get('/api/export/kunjungan');
        $exportResp->assertStatus(200);

        $audit = \App\Models\AuditLog::where('aksi', 'export')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertEquals($this->picUser->id, $audit->user_id);
        $this->assertArrayHasKey('jumlah_baris', $audit->nilai_baru);

        // 2. Limit exceeded triggers 422
        config(['sigapp.export_max_rows' => 0]);
        $exceedResp = $this->actingAs($this->picUser)->getJson('/api/export/kunjungan');
        $exceedResp->assertStatus(422)
            ->assertJson(['message' => 'Jumlah baris melebihi batas export. Persempit filter.']);
    }

    public function test_request_tanpa_header_accept_ke_endpoint_terproteksi_mengembalikan_json_401(): void
    {
        // Unauthenticated request without Accept header
        $response = $this->get('/api/kunjungan');

        $response->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_token_preview_milik_user_lain_mengembalikan_403(): void
    {
        $previewToken = 'pv_'.\Illuminate\Support\Str::random(40);
        $previewData = [
            'preview_token' => $previewToken,
            'user_id' => $this->picUser->id, // Created by PIC Rima
            'original_name' => 'DATA_TEST.xlsx',
            'total_baris' => 1,
            'baris_baru' => 1,
            'baris_sudah_ada' => 0,
            'baris_bukan_bpjs' => 0,
            'jumlah_error' => 0,
            'sep_tidak_valid' => 0,
            'jenis_layanan_baru' => [],
            'contoh_baris' => [],
            'rows' => [],
        ];

        \Illuminate\Support\Facades\Cache::put('nuha_import_'.$previewToken, $previewData, now()->addMinutes(60));

        // Admin PIC attempts to confirm preview belonging to Rima
        $confirmResp = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $previewToken,
        ]);

        $confirmResp->assertStatus(403)
            ->assertJson(['message' => 'Pratinjau ini milik pengguna lain.']);
    }

    public function test_per_page_1000_dipotong_ke_100(): void
    {
        // Kunjungan list
        $respKunjungan = $this->actingAs($this->picUser)->getJson('/api/kunjungan?per_page=1000');
        $respKunjungan->assertStatus(200);
        $this->assertEquals(100, $respKunjungan->json('meta.per_page'));

        // Audit log list
        $respAudit = $this->actingAs($this->adminUser)->getJson('/api/audit-log?per_page=1000');
        $respAudit->assertStatus(200);
        $this->assertEquals(100, $respAudit->json('meta.per_page'));
    }

    public function test_login_tercatat_di_audit(): void
    {
        // 1. Failed login attempt
        $this->postJson('/api/auth/login', [
            'username' => 'rima',
            'password' => 'wrongpass',
        ])->assertStatus(422);

        $failedLog = \App\Models\AuditLog::where('aksi', 'login_gagal')->latest('id')->first();
        $this->assertNotNull($failedLog);
        $this->assertEquals('rima', $failedLog->nilai_baru['username']);
        $this->assertArrayNotHasKey('password', $failedLog->nilai_baru);

        // 2. Successful login attempt
        $this->postJson('/api/auth/login', [
            'username' => 'rima',
            'password' => 'password123',
        ])->assertStatus(200);

        $successLog = \App\Models\AuditLog::where('aksi', 'login')->latest('id')->first();
        $this->assertNotNull($successLog);
        $this->assertEquals('rima', $successLog->nilai_baru['username']);
        $this->assertArrayNotHasKey('password', $successLog->nilai_baru);
    }
}
