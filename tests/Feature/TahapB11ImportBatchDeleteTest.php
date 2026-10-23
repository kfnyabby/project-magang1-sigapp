<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TahapB11ImportBatchDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $picUser;

    private JenisLayanan $jenisLayanan;

    private StatusKlaim $statusBelumKlaim;

    private StatusKlaim $statusDigabung;

    private PotensiPending $potensiPreOp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::factory()->create([
            'username' => 'admin_pic_b11',
            'role' => 'admin_pic',
            'is_active' => true,
        ]);

        $this->picUser = User::factory()->create([
            'username' => 'pic_b11',
            'role' => 'pic',
            'is_active' => true,
        ]);

        $this->jenisLayanan = JenisLayanan::create([
            'nama' => 'Poli Bedah Umum',
            'is_active' => true,
        ]);

        $this->statusBelumKlaim = StatusKlaim::create([
            'nama' => 'Belum Diproses',
            'kode' => 'belum_diproses',
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->statusDigabung = StatusKlaim::create([
            'nama' => 'Digabung',
            'kode' => 'digabung',
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->potensiPreOp = PotensiPending::create([
            'nama' => 'Pre Operasi',
            'kode' => null,
            'prioritas' => 1,
            'ada_gabung' => true,
            'strategi_gabung' => 'latest_tindakan',
            'is_active' => true,
            'is_system' => true,
        ]);
    }

    private function createKunjungan(int $simrsId, ?int $batchId = null, array $attrs = []): Kunjungan
    {
        return Kunjungan::create(array_merge([
            'id_kunjungan_simrs' => $simrsId,
            'no_rm' => sprintf('00%06d', $simrsId % 1000000),
            'nama_pasien' => "Pasien Sintetis {$simrsId}",
            'tgl_registrasi' => '2026-10-15 09:00:00',
            'no_sep' => sprintf('0205R0121026V%06d', $simrsId % 1000000),
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'import_batch_id' => $batchId,
            'status_klaim_id' => null,
            'version' => 1,
        ], $attrs));
    }

    public function test_pic_biasa_cannot_access_dampak_or_delete(): void
    {
        $batch = ImportBatch::create([
            'nama_file' => 'test_file.xlsx',
            'jumlah_baru' => 5,
            'jumlah_dilewati' => 0,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        $resDampak = $this->actingAs($this->picUser)->getJson("/api/imports/{$batch->id}/dampak");
        $resDampak->assertStatus(403);

        $resDelete = $this->actingAs($this->picUser)->deleteJson("/api/imports/{$batch->id}", [
            'konfirmasi' => "HAPUS IMPORT #{$batch->id}",
        ]);
        $resDelete->assertStatus(403);
    }

    public function test_dampak_returns_404_if_batch_not_found(): void
    {
        $res = $this->actingAs($this->adminUser)->getJson('/api/imports/99999/dampak');
        $res->assertStatus(404);
    }

    public function test_dampak_calculates_correctly_including_sudah_diisi_and_tergabung(): void
    {
        $batch = ImportBatch::create([
            'nama_file' => 'batch_oktober.xlsx',
            'tanggal_awal' => '2026-10-10',
            'tanggal_akhir' => '2026-10-20',
            'jumlah_baru' => 4,
            'jumlah_dilewati' => 0,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        // Kunjungan 1: Polos
        $k1 = $this->createKunjungan(101, $batch->id, [
            'tgl_registrasi' => '2026-10-10 08:00:00',
        ]);

        // Kunjungan 2: Sudah diisi (ada kendala)
        $k2 = $this->createKunjungan(102, $batch->id, [
            'tgl_registrasi' => '2026-10-12 09:00:00',
            'kendala' => 'Berkas belum lengkap',
        ]);

        // Kunjungan 3 & 4: Tergabung dalam kelompok
        $k3 = $this->createKunjungan(103, $batch->id, [
            'tgl_registrasi' => '2026-10-15 10:00:00',
            'potensi_pending_id' => $this->potensiPreOp->id,
            'peran_gabung' => 'utama',
        ]);
        $k4 = $this->createKunjungan(104, $batch->id, [
            'tgl_registrasi' => '2026-10-20 11:00:00',
            'potensi_pending_id' => $this->potensiPreOp->id,
            'status_klaim_id' => $this->statusDigabung->id,
            'peran_gabung' => 'digabung',
        ]);

        $group = KelompokTagihan::create([
            'potensi_pending_id' => $this->potensiPreOp->id,
            'kunjungan_utama_id' => $k3->id,
            'dibuat_oleh_id' => $this->adminUser->id,
        ]);

        $k3->update(['kelompok_id' => $group->id]);
        $k4->update(['kelompok_id' => $group->id]);

        $res = $this->actingAs($this->adminUser)->getJson("/api/imports/{$batch->id}/dampak");

        $res->assertStatus(200)
            ->assertJson([
                'id' => $batch->id,
                'nama_file' => 'batch_oktober.xlsx',
                'diimport_oleh' => $this->adminUser->name,
                'status' => 'aktif',
                'jumlah_kunjungan' => 4,
                'tanggal_awal' => '2026-10-10',
                'tanggal_akhir' => '2026-10-20',
                'jumlah_sudah_diisi' => 3, // k2 (kendala), k3 (potensi), k4 (potensi & digabung)
                'jumlah_tergabung' => 2,
                'jumlah_kelompok_terdampak' => 1,
            ]);
    }

    public function test_delete_batch_fails_with_invalid_confirmation_phrase(): void
    {
        $batch = ImportBatch::create([
            'nama_file' => 'file_a.xlsx',
            'jumlah_baru' => 2,
            'jumlah_dilewati' => 0,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        $res = $this->actingAs($this->adminUser)->deleteJson("/api/imports/{$batch->id}", [
            'konfirmasi' => 'HAPUS DATA',
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['konfirmasi']);
    }

    public function test_delete_batch_returns_409_if_already_deleted(): void
    {
        $batch = ImportBatch::create([
            'nama_file' => 'file_deleted.xlsx',
            'jumlah_baru' => 2,
            'jumlah_dilewati' => 0,
            'diimport_oleh_id' => $this->adminUser->id,
            'dihapus_pada' => now(),
            'dihapus_oleh_id' => $this->adminUser->id,
            'jumlah_dihapus' => 2,
        ]);

        $res = $this->actingAs($this->adminUser)->deleteJson("/api/imports/{$batch->id}", [
            'konfirmasi' => "HAPUS IMPORT #{$batch->id}",
        ]);

        $res->assertStatus(409)
            ->assertJson([
                'message' => 'Batch import sudah dihapus sebelumnya.',
            ]);
    }

    public function test_delete_batch_fails_when_visits_grouped_and_urai_kelompok_is_false(): void
    {
        $batch = ImportBatch::create([
            'nama_file' => 'grouped_batch.xlsx',
            'jumlah_baru' => 2,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        $k1 = $this->createKunjungan(201, $batch->id);
        $k2 = $this->createKunjungan(202, $batch->id);

        $group = KelompokTagihan::create([
            'potensi_pending_id' => $this->potensiPreOp->id,
            'kunjungan_utama_id' => $k1->id,
            'dibuat_oleh_id' => $this->adminUser->id,
        ]);
        $k1->update(['kelompok_id' => $group->id]);
        $k2->update(['kelompok_id' => $group->id]);

        $res = $this->actingAs($this->adminUser)->deleteJson("/api/imports/{$batch->id}", [
            'konfirmasi' => "HAPUS IMPORT #{$batch->id}",
            'urai_kelompok' => false,
        ]);

        $res->assertStatus(422)
            ->assertJson([
                'jumlah_tergabung' => 2,
            ]);

        // Tidak ada yang terhapus
        $this->assertEquals(2, Kunjungan::where('import_batch_id', $batch->id)->count());
        $this->assertDatabaseHas('kelompok_tagihan', ['id' => $group->id]);
    }

    public function test_delete_batch_with_urai_kelompok_restores_other_batch_members_and_deletes_only_target_batch(): void
    {
        $batchA = ImportBatch::create([
            'nama_file' => 'batch_a.xlsx',
            'tanggal_awal' => '2026-10-01',
            'tanggal_akhir' => '2026-10-05',
            'jumlah_baru' => 2,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        $batchB = ImportBatch::create([
            'nama_file' => 'batch_b.xlsx',
            'tanggal_awal' => '2026-10-06',
            'tanggal_akhir' => '2026-10-10',
            'jumlah_baru' => 2,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        // Kunjungan batch A
        $kA1 = $this->createKunjungan(301, $batchA->id, ['peran_gabung' => 'utama']);
        $kA2 = $this->createKunjungan(302, $batchA->id); // bebas tanpa kelompok

        // Kunjungan batch B
        $kB1 = $this->createKunjungan(303, $batchB->id, [
            'peran_gabung' => 'digabung',
            'status_klaim_id' => $this->statusDigabung->id,
            'status_klaim_sebelum_gabung_id' => $this->statusBelumKlaim->id,
        ]);
        $kB2 = $this->createKunjungan(304, $batchB->id); // batch B bebas

        // Kunjungan tanpa batch
        $kNoBatch = $this->createKunjungan(305, null);

        // Buat kelompok yang menggabungkan kA1 (Batch A) dan kB1 (Batch B)
        $group = KelompokTagihan::create([
            'potensi_pending_id' => $this->potensiPreOp->id,
            'kunjungan_utama_id' => $kA1->id,
            'dibuat_oleh_id' => $this->adminUser->id,
        ]);
        $kA1->update(['kelompok_id' => $group->id]);
        $kB1->update(['kelompok_id' => $group->id]);

        $res = $this->actingAs($this->adminUser)->deleteJson("/api/imports/{$batchA->id}", [
            'konfirmasi' => "HAPUS IMPORT #{$batchA->id}",
            'urai_kelompok' => true,
        ]);

        $res->assertStatus(200)
            ->assertJson([
                'jumlah_dihapus' => 2,
                'jumlah_kelompok_diurai' => 1,
            ]);

        // Kunjungan batch A terhapus
        $this->assertNull(Kunjungan::find($kA1->id));
        $this->assertNull(Kunjungan::find($kA2->id));

        // Kunjungan batch B dipulihkan statusnya dan TIDAK terhapus
        $kB1Fresh = Kunjungan::find($kB1->id);
        $this->assertNotNull($kB1Fresh);
        $this->assertNull($kB1Fresh->kelompok_id);
        $this->assertNull($kB1Fresh->peran_gabung);
        $this->assertEquals($this->statusBelumKlaim->id, $kB1Fresh->status_klaim_id);

        // Kunjungan batch B lain dan tanpa batch tetap aman
        $this->assertNotNull(Kunjungan::find($kB2->id));
        $this->assertNotNull(Kunjungan::find($kNoBatch->id));

        // Kelompok tagihan terhapus (diurai)
        $this->assertNull(KelompokTagihan::find($group->id));

        // Baris import_batches tidak dihapus, hanya diperbarui
        $batchAFresh = ImportBatch::find($batchA->id);
        $this->assertNotNull($batchAFresh);
        $this->assertNotNull($batchAFresh->dihapus_pada);
        $this->assertEquals($this->adminUser->id, $batchAFresh->dihapus_oleh_id);
        $this->assertEquals(2, $batchAFresh->jumlah_dihapus);

        // Audit log tercatat dan tidak memuat nama pasien / no rm / sep
        $log = AuditLog::where('entitas', 'import_batch')
            ->where('entitas_id', $batchA->id)
            ->where('aksi', 'hapus_import')
            ->first();

        $this->assertNotNull($log);
        $this->assertArrayHasKey('nama_file', $log->nilai_lama);
        $this->assertArrayHasKey('jumlah_kunjungan_dihapus', $log->nilai_lama);
        $this->assertArrayHasKey('jumlah_kelompok_diurai', $log->nilai_lama);
        $this->assertArrayNotHasKey('nama_pasien', $log->nilai_lama);
        $this->assertArrayNotHasKey('no_rm', $log->nilai_lama);
        $this->assertArrayNotHasKey('no_sep', $log->nilai_lama);
    }

    public function test_filter_import_batch_id_in_index_and_export(): void
    {
        $batch1 = ImportBatch::create([
            'nama_file' => 'batch_1.xlsx',
            'jumlah_baru' => 2,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        $batch2 = ImportBatch::create([
            'nama_file' => 'batch_2.xlsx',
            'jumlah_baru' => 2,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        $this->createKunjungan(401, $batch1->id);
        $this->createKunjungan(402, $batch1->id);
        $this->createKunjungan(403, $batch2->id);

        // Filter di index kunjungan
        $resIndex = $this->actingAs($this->adminUser)->getJson("/api/kunjungan?import_batch_id={$batch1->id}");
        $resIndex->assertStatus(200);
        $dataIndex = $resIndex->json('data');
        $this->assertCount(2, $dataIndex);
        foreach ($dataIndex as $row) {
            $this->assertContains($row['id_kunjungan_simrs'], [401, 402]);
        }

        // Filter di export kunjungan
        $resExport = $this->actingAs($this->adminUser)->get("/api/export/kunjungan?import_batch_id={$batch1->id}");
        $resExport->assertStatus(200);
        $this->assertTrue(str_contains($resExport->headers->get('content-type'), 'spreadsheetml'));
    }

    public function test_history_includes_new_fields(): void
    {
        $batchActive = ImportBatch::create([
            'nama_file' => 'file_aktif.xlsx',
            'tanggal_awal' => '2026-10-01',
            'tanggal_akhir' => '2026-10-05',
            'jumlah_baru' => 10,
            'jumlah_dilewati' => 2,
            'diimport_oleh_id' => $this->adminUser->id,
        ]);

        $batchDeleted = ImportBatch::create([
            'nama_file' => 'file_terhapus.xlsx',
            'tanggal_awal' => '2026-10-06',
            'tanggal_akhir' => '2026-10-08',
            'jumlah_baru' => 5,
            'jumlah_dilewati' => 0,
            'diimport_oleh_id' => $this->adminUser->id,
            'dihapus_pada' => now(),
            'dihapus_oleh_id' => $this->adminUser->id,
            'jumlah_dihapus' => 5,
        ]);

        $res = $this->actingAs($this->adminUser)->getJson('/api/imports');
        $res->assertStatus(200);

        $items = collect($res->json('data'));

        $itemActive = $items->firstWhere('id', $batchActive->id);
        $this->assertEquals('aktif', $itemActive['status']);
        $this->assertEquals('2026-10-01', $itemActive['tanggal_awal']);
        $this->assertEquals('2026-10-05', $itemActive['tanggal_akhir']);
        $this->assertNull($itemActive['dihapus_pada']);
        $this->assertNull($itemActive['dihapus_oleh']);

        $itemDeleted = $items->firstWhere('id', $batchDeleted->id);
        $this->assertEquals('dihapus', $itemDeleted['status']);
        $this->assertNotNull($itemDeleted['dihapus_pada']);
        $this->assertEquals($this->adminUser->name, $itemDeleted['dihapus_oleh']);
    }

    public function test_reimport_same_file_after_deletion_creates_new_batch(): void
    {
        $previewToken = 'pv_test_reimport_'.uniqid();
        $mockRows = [
            [
                'id_kunjungan_simrs' => 5001,
                'tgl_registrasi' => '2026-10-10 08:30:00',
                'tgl_registrasi_display' => '10-10-2026 08:30',
                'no_rm' => '000000501',
                'nama_pasien' => 'Pasien Reimport 1',
                'jenis_kelamin' => 'L',
                'umur' => '30',
                'dpjp' => 'dr. Bedah',
                'asuransi' => 'BPJS',
                'no_asuransi' => '000123456789',
                'no_sep' => '0205R0121026V005001',
                'sep_jenis' => 'valid',
                'poliklinik' => 'Poli Bedah Umum',
                'catatan' => null,
            ],
        ];

        Cache::put('nuha_import_'.$previewToken, [
            'preview_token' => $previewToken,
            'user_id' => $this->adminUser->id,
            'original_name' => 'simrs_reimport.xlsx',
            'rows' => $mockRows,
            'jenis_layanan_baru' => [],
            'baris_error' => 0,
            'sep' => ['tidak_valid' => 0],
        ], now()->addMinutes(10));

        // 1. Confirm import pertama
        $resConfirm1 = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $previewToken,
        ]);
        $resConfirm1->assertStatus(201);
        $batch1Id = $resConfirm1->json('import_id');
        $this->assertEquals(1, Kunjungan::where('import_batch_id', $batch1Id)->count());

        // 2. Hapus import pertama
        $resDelete = $this->actingAs($this->adminUser)->deleteJson("/api/imports/{$batch1Id}", [
            'konfirmasi' => "HAPUS IMPORT #{$batch1Id}",
        ]);
        $resDelete->assertStatus(200);
        $this->assertEquals(0, Kunjungan::where('import_batch_id', $batch1Id)->count());

        // 3. Import ulang data yang sama persis
        $previewToken2 = 'pv_test_reimport_2_'.uniqid();
        Cache::put('nuha_import_'.$previewToken2, [
            'preview_token' => $previewToken2,
            'user_id' => $this->adminUser->id,
            'original_name' => 'simrs_reimport.xlsx',
            'rows' => $mockRows,
            'jenis_layanan_baru' => [],
            'baris_error' => 0,
            'sep' => ['tidak_valid' => 0],
        ], now()->addMinutes(10));

        $resConfirm2 = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $previewToken2,
        ]);
        $resConfirm2->assertStatus(201);
        $batch2Id = $resConfirm2->json('import_id');

        $this->assertNotEquals($batch1Id, $batch2Id);
        $this->assertEquals(1, Kunjungan::where('import_batch_id', $batch2Id)->count());
        $this->assertNotNull(Kunjungan::where('id_kunjungan_simrs', 5001)->first());
    }
}
