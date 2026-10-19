<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use App\Models\SubKategori;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenyelesaianV2Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected PotensiPending $fragmentasi;

    protected PotensiPending $berulang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();

        $this->fragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $this->berulang = PotensiPending::where('nama', 'Kunjungan Berulang')->first();
    }

    public function test_sub_kategori_index_filter_potensi_pending_dan_aktif(): void
    {
        $res = $this->actingAs($this->picUser)->getJson("/api/master/sub-kategori?potensi_pending_id={$this->fragmentasi->id}&aktif=1");
        $res->assertStatus(200);

        $data = $res->json('data');
        $this->assertNotEmpty($data);
        foreach ($data as $item) {
            $this->assertEquals($this->fragmentasi->id, $item['potensi_pending_id']);
            $this->assertTrue((bool) $item['is_active']);
        }
    }

    public function test_sub_kategori_store_and_update_with_audit(): void
    {
        // 1. Store sub-kategori
        $resStore = $this->actingAs($this->adminUser)->postJson('/api/master/sub-kategori', [
            'potensi_pending_id' => $this->fragmentasi->id,
            'nama' => 'Sub Baru Tes',
        ]);
        $resStore->assertStatus(201);
        $subId = $resStore->json('id');

        $auditStore = AuditLog::where('entitas', 'sub-kategori')->where('entitas_id', $subId)->where('aksi', 'create')->first();
        $this->assertNotNull($auditStore);
        $this->assertEquals('Sub Baru Tes', $auditStore->nilai_baru['nama']);

        // 2. Update sub-kategori
        $resUpdate = $this->actingAs($this->adminUser)->patchJson("/api/master/sub-kategori/{$subId}", [
            'nama' => 'Sub Baru Tes Diubah',
            'is_active' => false,
        ]);
        $resUpdate->assertStatus(200);

        $auditUpdate = AuditLog::where('entitas', 'sub-kategori')->where('entitas_id', $subId)->where('aksi', 'update')->latest()->first();
        $this->assertNotNull($auditUpdate);
        $this->assertEquals('Sub Baru Tes', $auditUpdate->nilai_lama['nama']);
        $this->assertEquals('Sub Baru Tes Diubah', $auditUpdate->nilai_baru['nama']);
        $this->assertFalse((bool) $auditUpdate->nilai_baru['is_active']);
    }

    public function test_sub_kategori_nama_unik_case_insensitive_dan_trimmed(): void
    {
        // "Jarak kunjungan <= 7 hari" is seeded under Fragmentasi
        $resDup = $this->actingAs($this->adminUser)->postJson('/api/master/sub-kategori', [
            'potensi_pending_id' => $this->fragmentasi->id,
            'nama' => '  JARAK KUNJUNGAN <= 7 HARI  ',
        ]);
        $resDup->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);

        // Allowed under a different kategori
        $resDifferentKategori = $this->actingAs($this->adminUser)->postJson('/api/master/sub-kategori', [
            'potensi_pending_id' => $this->berulang->id,
            'nama' => 'Jarak kunjungan <= 7 hari',
        ]);
        $resDifferentKategori->assertStatus(201);
    }

    public function test_master_data_potensi_pending_validations(): void
    {
        // 1. prioritas < 1 fails
        $resPrioritas0 = $this->actingAs($this->adminUser)->postJson('/api/master/potensi-pending', [
            'nama' => 'Kategori Baru',
            'prioritas' => 0,
            'ada_gabung' => false,
        ]);
        $resPrioritas0->assertStatus(422)->assertJsonValidationErrors(['prioritas']);

        // 2. ada_gabung = true requires strategi_gabung
        $resMissingStrategi = $this->actingAs($this->adminUser)->postJson('/api/master/potensi-pending', [
            'nama' => 'Kategori Baru',
            'prioritas' => 2,
            'ada_gabung' => true,
        ]);
        $resMissingStrategi->assertStatus(422)->assertJsonValidationErrors(['strategi_gabung']);

        // 3. ada_gabung = true with valid strategi succeeds
        $resOk = $this->actingAs($this->adminUser)->postJson('/api/master/potensi-pending', [
            'nama' => 'Kategori Baru Valid',
            'prioritas' => 2,
            'ada_gabung' => true,
            'strategi_gabung' => 'latest_tindakan',
        ]);
        $resOk->assertStatus(201);
        $newId = $resOk->json('id');

        // 4. Update ada_gabung to false empties strategi_gabung
        $resUpdate = $this->actingAs($this->adminUser)->patchJson("/api/master/potensi-pending/{$newId}", [
            'ada_gabung' => false,
        ]);
        $resUpdate->assertStatus(200);
        $this->assertNull($resUpdate->json('strategi_gabung'));
    }

    public function test_master_data_jenis_layanan_menerima_exclude_fragmentasi_dan_is_kemo(): void
    {
        $res = $this->actingAs($this->adminUser)->postJson('/api/master/jenis-layanan', [
            'nama' => 'Poli Radioterapi Khusus',
            'exclude_fragmentasi' => true,
            'is_kemo' => true,
        ]);
        $res->assertStatus(201)
            ->assertJson([
                'exclude_fragmentasi' => true,
                'is_kemo' => true,
            ]);
    }

    public function test_master_data_item_is_system_terlindungi(): void
    {
        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();

        // 1. Cannot deactivate
        $resDeactivate = $this->actingAs($this->adminUser)->patchJson("/api/master/status-klaim/{$statusDigabung->id}", [
            'is_active' => false,
        ]);
        $resDeactivate->assertStatus(422)->assertJsonValidationErrors(['is_active']);

        // 2. Cannot rename
        $resRename = $this->actingAs($this->adminUser)->patchJson("/api/master/status-klaim/{$statusDigabung->id}", [
            'nama' => 'Digabung Baru',
        ]);
        $resRename->assertStatus(422)->assertJsonValidationErrors(['nama']);

        // 3. Updating other fields like warna without renaming succeeds
        $resColor = $this->actingAs($this->adminUser)->patchJson("/api/master/status-klaim/{$statusDigabung->id}", [
            'nama' => 'Digabung',
            'warna' => 'darkgray',
        ]);
        $resColor->assertStatus(200)->assertJson(['warna' => 'darkgray']);
    }

    public function test_master_data_nama_unik_tanpa_beda_huruf_dan_setelah_trim(): void
    {
        // "Fragmentasi" already exists
        $res = $this->actingAs($this->adminUser)->postJson('/api/master/potensi-pending', [
            'nama' => '  FRAGMENTASI  ',
            'prioritas' => 5,
            'ada_gabung' => false,
        ]);
        $res->assertStatus(422)->assertJsonValidationErrors(['nama']);
    }

    public function test_dashboard_ringkasan_dengan_group_by_sqlite_dan_tanpa_rupiah(): void
    {
        $layanan = JenisLayanan::firstOrCreate(['nama' => 'Poli Penyakit Dalam']);
        $subKategori = SubKategori::where('potensi_pending_id', $this->fragmentasi->id)->first();

        // Create visits in month 2026-10
        Kunjungan::create([
            'id_kunjungan_simrs' => 8001,
            'tgl_registrasi' => '2026-10-05 09:00:00',
            'no_rm' => '000000801',
            'nama_pasien' => 'Pasien Dashboard 1',
            'jenis_layanan_id' => $layanan->id,
            'potensi_pending_id' => $this->fragmentasi->id,
            'sub_kategori_id' => $subKategori?->id,
            'peran_gabung' => 'digabung',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'tarif' => 500000,
            'version' => 1,
        ]);

        Kunjungan::create([
            'id_kunjungan_simrs' => 8002,
            'tgl_registrasi' => '2026-10-06 10:00:00',
            'no_rm' => '000000802',
            'nama_pasien' => 'Pasien Dashboard 2',
            'jenis_layanan_id' => $layanan->id,
            'sep_jenis' => 'tidak_valid',
            'sep_valid' => false,
            'version' => 1,
        ]);

        $res = $this->actingAs($this->picUser)->getJson('/api/dashboard/ringkasan?bulan=2026-10');
        $res->assertStatus(200);

        $json = $res->json();
        $this->assertEquals('2026-10', $json['periode']);
        $this->assertEquals(2, $json['total_kunjungan']);
        $this->assertEquals(1, $json['total_kasus_pending']);
        $this->assertEquals(1, $json['total_digabung']);
        $this->assertEquals(2, $json['belum_diisi']);

        // sep structure
        $this->assertArrayHasKey('sep', $json);
        $this->assertEquals(1, $json['sep']['valid']);
        $this->assertEquals(0, $json['sep']['rawat_inap']);
        $this->assertEquals(1, $json['sep']['tidak_valid']);

        // Group structures
        $this->assertArrayHasKey('per_potensi_pending', $json);
        $this->assertArrayHasKey('per_sub_kategori', $json);
        $this->assertArrayHasKey('per_status_klaim', $json);
        $this->assertArrayHasKey('per_jenis_layanan', $json);
        $this->assertArrayHasKey('per_pic', $json);

        // Sub kategori check
        $subGroup = collect($json['per_sub_kategori'])->firstWhere('nama', $subKategori?->nama);
        $this->assertNotNull($subGroup);
        $this->assertEquals('Fragmentasi', $subGroup['kategori']);
        $this->assertEquals(1, $subGroup['jumlah']);

        // Assert NO rupiah values anywhere in response keys
        $allKeys = array_keys($json);
        foreach ($allKeys as $k) {
            $this->assertStringNotContainsStringIgnoringCase('rupiah', $k);
            $this->assertStringNotContainsStringIgnoringCase('tarif', $k);
            $this->assertStringNotContainsStringIgnoringCase('biaya', $k);
        }
    }

    public function test_dashboard_sep_menghormati_override(): void
    {
        $layanan = JenisLayanan::firstOrCreate(['nama' => 'Poli Penyakit Dalam']);

        // 1. Rawat inap SEP overridden to valid_manual
        Kunjungan::create([
            'id_kunjungan_simrs' => 8003,
            'tgl_registrasi' => '2026-10-10 09:00:00',
            'no_rm' => '000000803',
            'nama_pasien' => 'Pasien Override 1',
            'jenis_layanan_id' => $layanan->id,
            'no_sep' => 'PASIENRAWATINAP777',
            'sep_jenis' => 'rawat_inap',
            'sep_override_status' => 'valid_manual',
            'version' => 1,
        ]);

        // 2. Valid SEP format overridden to rawat_inap_dikecualikan
        Kunjungan::create([
            'id_kunjungan_simrs' => 8004,
            'tgl_registrasi' => '2026-10-10 10:00:00',
            'no_rm' => '000000804',
            'nama_pasien' => 'Pasien Override 2',
            'jenis_layanan_id' => $layanan->id,
            'no_sep' => '0001R0010001V888888',
            'sep_jenis' => 'valid',
            'sep_override_status' => 'rawat_inap_dikecualikan',
            'version' => 1,
        ]);

        $res = $this->actingAs($this->picUser)->getJson('/api/dashboard/ringkasan?bulan=2026-10');
        $res->assertStatus(200);

        $sep = $res->json('sep');
        // The first visit with override 'valid_manual' counts as valid
        $this->assertGreaterThanOrEqual(1, $sep['valid']);
        // The second visit with override 'rawat_inap_dikecualikan' counts as rawat_inap
        $this->assertGreaterThanOrEqual(1, $sep['rawat_inap']);
    }

    public function test_dashboard_tren_group_by_dan_validasi_format(): void
    {
        $resValid = $this->actingAs($this->picUser)->getJson('/api/dashboard/tren?dari=2026-01&sampai=2026-10');
        $resValid->assertStatus(200)->assertJsonStructure(['data']);

        $resInvalid = $this->actingAs($this->picUser)->getJson('/api/dashboard/tren?dari=invalid&sampai=2026-99');
        $resInvalid->assertStatus(422)->assertJsonValidationErrors(['dari', 'sampai']);
    }

    public function test_audit_log_filter_aksi(): void
    {
        AuditLog::create([
            'user_id' => $this->adminUser->id,
            'entitas' => 'kunjungan',
            'entitas_id' => 999,
            'aksi' => 'override_sep',
            'nilai_lama' => null,
            'nilai_baru' => ['status' => 'valid_manual'],
        ]);

        $res = $this->actingAs($this->adminUser)->getJson('/api/audit-log?aksi=override_sep');
        $res->assertStatus(200);

        $data = $res->json('data');
        $this->assertNotEmpty($data);
        foreach ($data as $log) {
            $this->assertEquals('override_sep', $log['aksi']);
        }
    }
}
