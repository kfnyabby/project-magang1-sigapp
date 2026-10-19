<?php

namespace Tests\Feature;

use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use App\Models\SubKategori;
use App\Models\User;
use App\Services\NuhaImportService;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Tahap7ReviewTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected JenisLayanan $poliPenyakitDalam;

    protected JenisLayanan $poliBedah;

    protected PotensiPending $fragmentasi;

    protected PotensiPending $berulang;

    protected StatusKlaim $statusTahan;

    protected StatusKlaim $statusLayak;

    protected StatusKlaim $statusDigabung;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();

        $this->poliPenyakitDalam = JenisLayanan::firstOrCreate(['nama' => 'Poli Penyakit Dalam']);
        $this->poliBedah = JenisLayanan::firstOrCreate(['nama' => 'Poli Bedah']);

        $this->fragmentasi = PotensiPending::where('kode', 'fragmentasi')->first()
            ?? PotensiPending::where('nama', 'Fragmentasi')->first();
        $this->berulang = PotensiPending::where('nama', 'Kunjungan Berulang')->first();

        $this->statusTahan = StatusKlaim::where('nama', 'Tahan')->first();
        $this->statusLayak = StatusKlaim::where('nama', 'Layak')->first();
        $this->statusDigabung = StatusKlaim::where('kode', 'digabung')->first();
    }

    public function test_item1_missing_status_digabung_returns_500(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 9101,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000910',
            'nama_pasien' => 'Pasien Missing Digabung',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 500000,
            'version' => 1,
        ]);
        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 9102,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000910',
            'nama_pasien' => 'Pasien Missing Digabung',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 400000,
            'version' => 1,
        ]);

        // Temporarily clear kode 'digabung'
        StatusKlaim::where('kode', 'digabung')->update(['kode' => null]);

        $res = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->berulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);

        $res->assertStatus(500)
            ->assertJson(['message' => "Status 'Digabung' tidak ditemukan; jalankan migrasi/seeder."]);
    }

    public function test_item2_pemulihan_utama_mempertahankan_status_saat_ini_dan_digabung_dipulihkan(): void
    {
        // Visit 1 starts as Tahan
        $v1 = Kunjungan::create([
            'id_kunjungan_simrs' => 9201,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000920',
            'nama_pasien' => 'Pasien Status Restore Test',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusTahan->id,
            'tarif' => 600000,
            'version' => 1,
        ]);

        // Visit 2 starts as Tahan
        $v2 = Kunjungan::create([
            'id_kunjungan_simrs' => 9202,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000920',
            'nama_pasien' => 'Pasien Status Restore Test',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusTahan->id,
            'tarif' => 400000,
            'version' => 1,
        ]);

        // Merge: v1 is utama, v2 is digabung
        $resStore = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->berulang->id,
            'kunjungan_utama_id' => $v1->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
        ]);
        $resStore->assertStatus(201);
        $groupId = $resStore->json('id');

        $v1->refresh();
        $v2->refresh();
        $this->assertEquals('utama', $v1->peran_gabung);
        $this->assertEquals('digabung', $v2->peran_gabung);
        $this->assertEquals($this->statusDigabung->id, $v2->status_klaim_id);

        // Update v1 (utama) from Tahan to Layak while merged
        $resPatchUtama = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v1->id}", [
            'status_klaim_id' => $this->statusLayak->id,
            'version' => $v1->version,
        ]);
        $resPatchUtama->assertStatus(200);

        $v1->refresh();
        $this->assertEquals($this->statusLayak->id, $v1->status_klaim_id);

        // Destroy group
        $resDestroy = $this->actingAs($this->picUser)->deleteJson("/api/kelompok-tagihan/{$groupId}");
        $resDestroy->assertStatus(200);

        $v1->refresh();
        $v2->refresh();

        // v1 (kunjungan utama) must MAINTAIN current status (Layak)
        $this->assertEquals($this->statusLayak->id, $v1->status_klaim_id);
        $this->assertNull($v1->kelompok_id);
        $this->assertNull($v1->peran_gabung);

        // v2 (anggota digabung) must RESTORE pre-merge status (Tahan)
        $this->assertEquals($this->statusTahan->id, $v2->status_klaim_id);
        $this->assertNull($v2->kelompok_id);
        $this->assertNull($v2->peran_gabung);
    }

    public function test_item3_update_alasan_efektif_dan_tidak_terhapus_bila_422(): void
    {
        $v1 = Kunjungan::create([
            'id_kunjungan_simrs' => 9301,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000930',
            'nama_pasien' => 'Pasien Alasan Update',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000,
            'version' => 1,
        ]);
        $v2 = Kunjungan::create([
            'id_kunjungan_simrs' => 9302,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000930',
            'nama_pasien' => 'Pasien Alasan Update',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 500000,
            'version' => 1,
        ]);

        // Merge: v2 is non-earliest with valid reason and highest tarif
        $resStore = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->berulang->id,
            'kunjungan_utama_id' => $v2->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
            'alasan_pemilihan_utama' => 'Alasan awal yang valid dan panjang',
        ])->assertStatus(201);
        $groupId = $resStore->json('id');

        // Update with alasan_pemilihan_utama = null on non-earliest main visit -> must fail 422
        $resUpdateFail = $this->actingAs($this->picUser)->patchJson("/api/kelompok-tagihan/{$groupId}", [
            'kunjungan_utama_id' => $v2->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
            'alasan_pemilihan_utama' => null,
        ]);
        $resUpdateFail->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_pemilihan_utama']);

        // Group's reason in database must NOT be cleared
        $group = KelompokTagihan::find($groupId);
        $this->assertEquals('Alasan awal yang valid dan panjang', $group->alasan_pemilihan_utama);

        // Update without sending alasan_pemilihan_utama key should preserve existing reason
        $resUpdateKeep = $this->actingAs($this->picUser)->patchJson("/api/kelompok-tagihan/{$groupId}", [
            'kunjungan_utama_id' => $v2->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
            'catatan' => 'Catatan diperbarui',
        ]);
        $resUpdateKeep->assertStatus(200);

        $group->refresh();
        $this->assertEquals('Alasan awal yang valid dan panjang', $group->alasan_pemilihan_utama);
        $this->assertEquals('Catatan diperbarui', $group->catatan);
    }

    public function test_item4_kunjungan_update_guard_digabung_dan_utama_serta_subkategori(): void
    {
        $subFrag = SubKategori::where('kode', 'fragmentasi_jarak')->first();

        $v1 = Kunjungan::create([
            'id_kunjungan_simrs' => 9401,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000940',
            'nama_pasien' => 'Pasien Guard Kunjungan',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 800000,
            'version' => 1,
        ]);

        $v2 = Kunjungan::create([
            'id_kunjungan_simrs' => 9402,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000940',
            'nama_pasien' => 'Pasien Guard Kunjungan',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 400000,
            'version' => 1,
        ]);

        // Merge under Fragmentasi
        $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->fragmentasi->id,
            'kunjungan_utama_id' => $v1->id,
            'kunjungan_ids' => [$v1->id, $v2->id],
            'alasan_pemilihan_utama' => 'Tarif tertinggi fragmentasi',
        ])->assertStatus(201);

        $v1->refresh();
        $v2->refresh();

        // 1. Full PATCH on digabung visit with UNCHANGED values must SUCCEED (200)
        $resFullPatchOk = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v2->id}", [
            'status_klaim_id' => $v2->status_klaim_id,
            'potensi_pending_id' => $v2->potensi_pending_id,
            'sub_kategori_id' => $v2->sub_kategori_id,
            'kendala' => 'Catatan kendala anggota',
            'version' => $v2->version,
        ]);
        $resFullPatchOk->assertStatus(200);

        // 2. PATCH on utama with different category than group must FAIL (422)
        $resUtamaDiffKat = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$v1->id}", [
            'potensi_pending_id' => $this->berulang->id, // Mismatch with group Fragmentasi
            'version' => $v1->version,
        ]);
        $resUtamaDiffKat->assertStatus(422)
            ->assertJsonValidationErrors(['potensi_pending_id']);

        // 3. Deactivated sub-category accepted if unchanged
        $vUngrouped = Kunjungan::create([
            'id_kunjungan_simrs' => 9403,
            'tgl_registrasi' => '2026-10-02 08:00:00',
            'no_rm' => '000000941',
            'nama_pasien' => 'Pasien Sub Inactive',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'potensi_pending_id' => $this->fragmentasi->id,
            'sub_kategori_id' => $subFrag->id,
            'version' => 1,
        ]);

        // Deactivate subFrag
        $subFrag->update(['is_active' => false]);

        // Patch with unchanged sub_kategori_id -> 200
        $resSubUnchanged = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$vUngrouped->id}", [
            'sub_kategori_id' => $subFrag->id,
            'kendala' => 'Kendala update',
            'version' => $vUngrouped->version,
        ]);
        $resSubUnchanged->assertStatus(200);

        // Re-activate subFrag
        $subFrag->update(['is_active' => true]);
    }

    public function test_item5_export_jenis_sep_dan_sub_kategori(): void
    {
        $subFrag = SubKategori::where('kode', 'fragmentasi_jarak')->first();

        // Visit with override valid_manual
        $k = Kunjungan::create([
            'id_kunjungan_simrs' => 9501,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000950',
            'nama_pasien' => 'Pasien Export SEP',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'potensi_pending_id' => $this->fragmentasi->id,
            'sub_kategori_id' => $subFrag?->id,
            'no_sep' => 'PASIENRAWATINAP111',
            'sep_jenis' => 'rawat_inap',
            'sep_override_status' => 'valid_manual', // Override!
            'version' => 1,
        ]);

        $res = $this->actingAs($this->picUser)->get('/api/export/kunjungan');
        $res->assertStatus(200);

        // Parse streamed response into PhpSpreadsheet
        $tempPath = tempnam(sys_get_temp_dir(), 'export_test_').'.xlsx';
        file_put_contents($tempPath, $res->streamedContent());

        $spreadsheet = IOFactory::load($tempPath);
        $sheet = $spreadsheet->getActiveSheet();

        // Header check
        $this->assertEquals('Jenis SEP', $sheet->getCell('H1')->getValue());
        $this->assertEquals('Sub-kategori', $sheet->getCell('J1')->getValue());

        // Value check: cell H2 must respect override (sep_efektif = valid)
        $this->assertEquals('valid', $sheet->getCell('H2')->getValue());
        $this->assertEquals($subFrag?->nama, $sheet->getCell('J2')->getValue());

        @unlink($tempPath);
    }

    public function test_item6_saran_fragmentasi_validasi_dan_lookup_kode(): void
    {
        // 1. Invalid date format
        $resFormat = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=01-10-2026&tanggal_sampai=2026-10-15');
        $resFormat->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_dari']);

        // 2. tanggal_sampai < tanggal_dari
        $resOrder = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-15&tanggal_sampai=2026-10-10');
        $resOrder->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_sampai']);

        // 3. Rentang > 92 hari
        $resRange = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-01-01&tanggal_sampai=2026-05-01');
        $resRange->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_sampai']);

        // 4. Valid query looks up by kode ('fragmentasi', 'fragmentasi_jarak', 'fragmentasi_akut')
        Kunjungan::create([
            'id_kunjungan_simrs' => 9601,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000960',
            'nama_pasien' => 'Pasien Saran Kode',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        Kunjungan::create([
            'id_kunjungan_simrs' => 9602,
            'tgl_registrasi' => '2026-10-05 08:00:00',
            'no_rm' => '000000960',
            'nama_pasien' => 'Pasien Saran Kode',
            'jenis_layanan_id' => $this->poliBedah->id,
            'version' => 1,
        ]);

        $resOk = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-01&tanggal_sampai=2026-10-10');
        $resOk->assertStatus(200);

        $cluster = collect($resOk->json('data'))->firstWhere('no_rm', '000000960');
        $this->assertNotNull($cluster);
        $this->assertEquals('fragmentasi_jarak', SubKategori::find($cluster['sub_kategori_saran']['id'])?->kode);
    }

    public function test_item7_nuha_import_id_kunjungan_non_numerik_dihitung_sebagai_baris_error(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $headers = [
            'ID KUNJUNGAN',
            'TGL REGISTRASI',
            'NO RM',
            'NAMA PASIEN',
            'JENIS KELAMIN',
            'UMUR',
            'POLIKLINIK',
            'DPJP',
            'ASURANSI',
            'NO ASURANSI',
            'NO SEP',
            'CATATAN',
        ];
        $sheet->fromArray($headers, null, 'A1');

        // Row 2: valid numeric ID
        $sheet->fromArray([
            '97001',
            '01-10-2026 08:00',
            '000000971',
            'Pasien Numerik',
            'L',
            '40 Thn',
            'Poli Penyakit Dalam',
            'dr. Test',
            'BPJS',
            '0001234567890',
            '0001R0010001V000001',
            'Catatan',
        ], null, 'A2');

        // Row 3: NON-NUMERIC ID
        $sheet->fromArray([
            'NON_NUMERIC_ID',
            '01-10-2026 09:00',
            '000000972',
            'Pasien Non Numerik',
            'P',
            '35 Thn',
            'Poli Penyakit Dalam',
            'dr. Test',
            'BPJS',
            '0001234567891',
            '0001R0010001V000002',
            'Catatan',
        ], null, 'A3');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_non_numeric_').'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        $uploadedFile = new UploadedFile($tempPath, 'test_non_numeric.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $service = app(NuhaImportService::class);
        $result = $service->parseFile($uploadedFile->getRealPath(), $uploadedFile->getClientOriginalName());

        $this->assertEquals(2, $result['total_baris']);
        $this->assertEquals(1, $result['baris_error'], 'Baris dengan ID non-numerik harus dihitung sebagai baris_error');
        $this->assertEquals(1, count($result['rows']));
        $this->assertEquals(97001, $result['rows'][0]['id_kunjungan_simrs']);

        @unlink($tempPath);
    }
}
