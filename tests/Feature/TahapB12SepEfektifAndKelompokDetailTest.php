<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TahapB12SepEfektifAndKelompokDetailTest extends TestCase
{
    use RefreshDatabase;

    protected User $picUser;

    protected User $auditorUser;

    protected JenisLayanan $layananPoli;

    protected PotensiPending $fragmentasi;

    protected PotensiPending $berulang;

    protected StatusKlaim $statusTahan;

    protected StatusKlaim $statusDigabung;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->picUser = User::where('username', 'rima')->first();
        $this->auditorUser = User::firstOrCreate(
            ['username' => 'auditor_b12'],
            [
                'name' => 'Auditor B12',
                'password' => bcrypt('password'),
                'role' => 'auditor',
                'is_active' => true,
            ]
        );
        $this->auditorUser->update(['is_active' => true]);

        $this->layananPoli = JenisLayanan::firstOrCreate(['nama' => 'Poli Penyakit Dalam']);

        $this->fragmentasi = PotensiPending::where('kode', 'fragmentasi')->first()
            ?? PotensiPending::where('nama', 'Fragmentasi')->first();
        $this->berulang = PotensiPending::where('nama', 'Kunjungan Berulang')->first();

        $this->statusTahan = StatusKlaim::where('nama', 'Tahan')->first();
        $this->statusDigabung = StatusKlaim::where('kode', 'digabung')->first();
    }

    private function buatKunjungan(array $overrides = []): Kunjungan
    {
        static $counter = 1000;
        $counter++;

        return Kunjungan::create(array_merge([
            'id_kunjungan_simrs' => $counter,
            'tgl_registrasi' => now()->subDays(2),
            'no_rm' => sprintf('RM%06d', $counter),
            'nama_pasien' => 'Pasien Sintetis '.$counter,
            'jenis_kelamin' => 'L',
            'umur' => 40,
            'dpjp' => 'dr. Sintetis Sp.PD',
            'jenis_layanan_id' => $this->layananPoli->id,
            'asuransi' => 'BPJS Kesehatan',
            'no_asuransi' => '0001234567890',
            'no_sep' => '0123R0012345V000001',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'potensi_pending_id' => $this->berulang->id,
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'tarif' => 150000,
            'version' => 1,
        ], $overrides));
    }

    /**
     * 1. KunjunganResource: sep_efektif dan sep_ditandai untuk berbagai kombinasi override.
     */
    public function test_sep_efektif_dan_sep_ditandai_pada_resource_dan_model_untuk_berbagai_kombinasi_override(): void
    {
        // a. Rawat inap sistem tanpa override
        $k1 = $this->buatKunjungan([
            'no_sep' => 'PASIENRAWATINAP123',
            'sep_valid' => false,
            'sep_jenis' => 'rawat_inap',
            'sep_override_status' => null,
        ]);
        $this->assertEquals('rawat_inap', $k1->sep_efektif);
        $this->assertFalse($k1->sep_ditandai);

        $res1 = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$k1->id}");
        $res1->assertOk();
        $res1->assertJsonPath('sep_efektif', 'rawat_inap');
        $res1->assertJsonPath('sep_ditandai', false);
        $res1->assertJsonPath('sep_jenis', 'rawat_inap');

        // b. Override rawat_inap_dikecualikan
        $k2 = $this->buatKunjungan([
            'no_sep' => 'PASIENRAWATINAP456',
            'sep_valid' => false,
            'sep_jenis' => 'rawat_inap',
            'sep_override_status' => 'rawat_inap_dikecualikan',
        ]);
        $this->assertEquals('rawat_inap', $k2->sep_efektif);
        $this->assertTrue($k2->sep_ditandai);

        $res2 = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$k2->id}");
        $res2->assertOk();
        $res2->assertJsonPath('sep_efektif', 'rawat_inap');
        $res2->assertJsonPath('sep_ditandai', true);

        // c. Override valid_manual pada SEP tidak valid
        $k3 = $this->buatKunjungan([
            'no_sep' => 'SEP-MANUAL-111',
            'sep_valid' => false,
            'sep_jenis' => 'tidak_valid',
            'sep_override_status' => 'valid_manual',
        ]);
        $this->assertEquals('valid', $k3->sep_efektif);
        $this->assertTrue($k3->sep_ditandai);

        $res3 = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$k3->id}");
        $res3->assertOk();
        $res3->assertJsonPath('sep_efektif', 'valid');
        $res3->assertJsonPath('sep_ditandai', true);
        $res3->assertJsonPath('sep_jenis', 'tidak_valid'); // Nilai sistem tetap dipertahankan

        // d. Tidak valid tanpa override
        $k4 = $this->buatKunjungan([
            'no_sep' => 'SEP-SALAH-222',
            'sep_valid' => false,
            'sep_jenis' => 'tidak_valid',
            'sep_override_status' => null,
        ]);
        $this->assertEquals('tidak_valid', $k4->sep_efektif);
        $this->assertFalse($k4->sep_ditandai);

        $res4 = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$k4->id}");
        $res4->assertOk();
        $res4->assertJsonPath('sep_efektif', 'tidak_valid');
        $res4->assertJsonPath('sep_ditandai', false);
    }

    /**
     * 2. Respons endpoint POST dan DELETE sep-override memuat sep_efektif, sep_ditandai, dan version terbaru.
     */
    public function test_endpoint_sep_override_post_dan_delete_memuat_sep_efektif_sep_ditandai_dan_version(): void
    {
        $kunjungan = $this->buatKunjungan([
            'no_sep' => 'SEP-MANUAL-999',
            'sep_valid' => false,
            'sep_jenis' => 'tidak_valid',
            'version' => 1,
        ]);

        // POST /api/kunjungan/{id}/sep-override
        $postRes = $this->actingAs($this->picUser)->postJson("/api/kunjungan/{$kunjungan->id}/sep-override", [
            'status' => 'valid_manual',
            'alasan' => 'Dikonfirmasi bukti fisik SEP telah diterbitkan BPJS',
            'version' => 1,
        ]);

        $postRes->assertOk();
        $postRes->assertJson([
            'id' => $kunjungan->id,
            'sep_jenis' => 'tidak_valid',
            'sep_efektif' => 'valid',
            'sep_ditandai' => true,
            'version' => 2,
        ]);
        $this->assertNotNull($postRes->json('sep_override.status'));
        $this->assertEquals('valid_manual', $postRes->json('sep_override.status'));

        // DELETE /api/kunjungan/{id}/sep-override
        $delRes = $this->actingAs($this->picUser)->deleteJson("/api/kunjungan/{$kunjungan->id}/sep-override", [
            'version' => 2,
        ]);

        $delRes->assertOk();
        $delRes->assertJson([
            'id' => $kunjungan->id,
            'sep_jenis' => 'tidak_valid',
            'sep_efektif' => 'tidak_valid',
            'sep_ditandai' => false,
            'sep_override' => null,
            'version' => 3,
        ]);
    }

    /**
     * 3. Filter sep_jenis dan dashboard ringkasan memakai sep_efektif.
     */
    public function test_filter_sep_jenis_dan_dashboard_mengikuti_sep_efektif(): void
    {
        // Buat kunjungan yang aslinya 'tidak_valid' tapi di-override jadi 'valid_manual'
        $kunjunganManual = $this->buatKunjungan([
            'no_rm' => 'RM999001',
            'no_sep' => 'SEP-MANUAL-777',
            'sep_valid' => false,
            'sep_jenis' => 'tidak_valid',
            'sep_override_status' => 'valid_manual',
            'tgl_registrasi' => now()->startOfMonth()->addDays(2),
        ]);

        // Buat kunjungan yang tetap 'tidak_valid'
        $kunjunganAsliTidakValid = $this->buatKunjungan([
            'no_rm' => 'RM999002',
            'no_sep' => 'SEP-SALAH-888',
            'sep_valid' => false,
            'sep_jenis' => 'tidak_valid',
            'sep_override_status' => null,
            'tgl_registrasi' => now()->startOfMonth()->addDays(3),
        ]);

        // Filter sep_jenis=valid harus memuat kunjunganManual (karena sep_efektif = valid)
        $resFilterValid = $this->actingAs($this->picUser)->getJson('/api/kunjungan?sep_jenis=valid');
        $resFilterValid->assertOk();
        $validIds = collect($resFilterValid->json('data'))->pluck('id')->all();
        $this->assertContains($kunjunganManual->id, $validIds);
        $this->assertNotContains($kunjunganAsliTidakValid->id, $validIds);

        // Filter sep_jenis=tidak_valid TIDAK boleh memuat kunjunganManual
        $resFilterInvalid = $this->actingAs($this->picUser)->getJson('/api/kunjungan?sep_jenis=tidak_valid');
        $resFilterInvalid->assertOk();
        $invalidIds = collect($resFilterInvalid->json('data'))->pluck('id')->all();
        $this->assertNotContains($kunjunganManual->id, $invalidIds);
        $this->assertContains($kunjunganAsliTidakValid->id, $invalidIds);

        // Dashboard ringkasan sep breakdown harus menghitung kunjunganManual sebagai 'valid'
        $bulanSekarang = now()->format('Y-m');
        $resDashboard = $this->actingAs($this->picUser)->getJson("/api/dashboard/ringkasan?bulan={$bulanSekarang}");
        $resDashboard->assertOk();
        $sepSummary = $resDashboard->json('sep');
        $this->assertGreaterThanOrEqual(1, $sepSummary['valid']);
    }

    /**
     * 4. Validasi penggabungan kelompok tagihan menolak kunjungan dengan sep_efektif rawat inap.
     */
    public function test_validasi_kelompok_menolak_sep_efektif_rawat_inap(): void
    {
        $k1 = $this->buatKunjungan([
            'no_rm' => 'RM888001',
            'no_sep' => 'PASIENRAWATINAP999',
            'sep_jenis' => 'rawat_inap',
            'sep_override_status' => null,
        ]);
        $k2 = $this->buatKunjungan([
            'no_rm' => 'RM888001',
            'no_sep' => '0123R0012345V000099',
            'sep_jenis' => 'valid',
        ]);

        $res = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->berulang->id,
            'kunjungan_utama_id' => $k2->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);

        $res->assertStatus(422);
        $res->assertJsonFragment([
            'message' => "Kunjungan {$k1->id} berstatus SEP rawat inap dan tidak dapat digabung.",
        ]);
    }

    /**
     * 5. GET /api/kelompok-tagihan/{id} (semua user) diperkaya:
     *    kelompok{...}, anggota[{...}], riwayat[{...}].
     *    riwayat TANPA nilai_lama/nilai_baru dan TANPA data pasien.
     */
    public function test_detail_kelompok_tagihan_diperkaya_untuk_semua_user(): void
    {
        $noRm = 'RM777001';
        $tgl1 = now()->subDays(4);
        $tgl2 = now()->subDays(2);

        $k1 = $this->buatKunjungan([
            'no_rm' => $noRm,
            'nama_pasien' => 'Siti Sintetis',
            'tgl_registrasi' => $tgl1,
            'tarif' => 300000,
            'no_sep' => '0123R0012345V000101',
        ]);
        $k2 = $this->buatKunjungan([
            'no_rm' => $noRm,
            'nama_pasien' => 'Siti Sintetis',
            'tgl_registrasi' => $tgl2,
            'tarif' => 150000,
            'no_sep' => '0123R0012345V000102',
        ]);

        // Buat kelompok oleh PIC
        $resCreate = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->berulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Kunjungan pertama dengan tarif tertinggi',
            'catatan' => 'Catatan uji kelompok B12',
        ]);
        $resCreate->assertStatus(201);
        $groupId = $resCreate->json('id');

        // Tambah aksi update kelompok agar audit log memiliki beberapa riwayat
        $this->actingAs($this->picUser)->patchJson("/api/kelompok-tagihan/{$groupId}", [
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Diperbarui tetap kunjungan pertama',
            'catatan' => 'Catatan revisi',
        ])->assertOk();

        // Akses detail oleh Auditor (semua user authenticated)
        $resShow = $this->actingAs($this->auditorUser)->getJson("/api/kelompok-tagihan/{$groupId}");
        $resShow->assertOk();

        // 1. Verifikasi obyek kelompok
        $resShow->assertJsonStructure([
            'kelompok' => [
                'id',
                'potensi_pending' => ['id', 'nama', 'prioritas'],
                'strategi_gabung',
                'penjelasan_strategi',
                'kunjungan_utama_id',
                'alasan_pemilihan_utama',
                'catatan',
                'dibuat_oleh',
                'created_at',
                'updated_at',
                'jumlah_anggota',
                'tanggal_awal',
                'tanggal_akhir',
            ],
            'anggota',
            'riwayat',
        ]);

        $kelompok = $resShow->json('kelompok');
        $this->assertEquals($groupId, $kelompok['id']);
        $this->assertEquals($this->berulang->id, $kelompok['potensi_pending']['id']);
        $this->assertEquals($this->berulang->nama, $kelompok['potensi_pending']['nama']);
        $this->assertEquals($this->berulang->prioritas, $kelompok['potensi_pending']['prioritas']);
        $this->assertEquals('first_or_highest_tarif', $kelompok['strategi_gabung']);
        $this->assertNotEmpty($kelompok['penjelasan_strategi']);
        $this->assertEquals($this->picUser->name, $kelompok['dibuat_oleh']);
        $this->assertEquals(2, $kelompok['jumlah_anggota']);
        $this->assertEquals($tgl1->format('Y-m-d'), $kelompok['tanggal_awal']);
        $this->assertEquals($tgl2->format('Y-m-d'), $kelompok['tanggal_akhir']);

        // 2. Verifikasi anggota[]
        $anggotaList = $resShow->json('anggota');
        $this->assertCount(2, $anggotaList);

        $a1 = collect($anggotaList)->firstWhere('id', $k1->id);
        $this->assertNotNull($a1);
        $this->assertEquals('utama', $a1['peran_gabung']);
        $this->assertEquals($noRm, $a1['no_rm']);
        $this->assertEquals('Siti Sintetis', $a1['nama_pasien']);
        $this->assertEquals($this->layananPoli->nama, $a1['jenis_layanan']);
        $this->assertEquals('valid', $a1['sep_efektif']);
        $this->assertEquals(300000, $a1['tarif']);
        $this->assertArrayHasKey('status_klaim', $a1);
        $this->assertArrayHasKey('status_klaim_sebelum', $a1);
        $this->assertArrayHasKey('potensi_pending_sebelum', $a1);
        $this->assertEquals($this->picUser->id, $a1['pic']['id']);
        $this->assertEquals($this->picUser->name, $a1['pic']['name']);

        $a2 = collect($anggotaList)->firstWhere('id', $k2->id);
        $this->assertNotNull($a2);
        $this->assertEquals('digabung', $a2['peran_gabung']);

        // 3. Verifikasi riwayat[]: aksi, user, waktu; TANPA nilai lama/baru dan tanpa data pasien
        $riwayatList = $resShow->json('riwayat');
        $this->assertNotEmpty($riwayatList);

        foreach ($riwayatList as $item) {
            $this->assertArrayHasKey('aksi', $item);
            $this->assertArrayHasKey('user', $item);
            $this->assertArrayHasKey('waktu', $item);

            // TIDAK boleh memuat nilai_lama atau nilai_baru
            $this->assertArrayNotHasKey('nilai_lama', $item);
            $this->assertArrayNotHasKey('nilai_baru', $item);

            // TIDAK boleh memuat data pasien
            $this->assertArrayNotHasKey('nama_pasien', $item);
            $this->assertArrayNotHasKey('no_rm', $item);
            $this->assertArrayNotHasKey('no_sep', $item);
        }
    }

    /**
     * 6. Detail kelompok tagihan menggunakan eager load tanpa N+1 query.
     */
    public function test_detail_kelompok_eager_load_tanpa_n_plus_one_query(): void
    {
        $noRm = 'RM666001';

        // Kelompok 1: 2 anggota
        $k1 = $this->buatKunjungan(['no_rm' => $noRm, 'no_sep' => '0123R0012345V000201']);
        $k2 = $this->buatKunjungan(['no_rm' => $noRm, 'no_sep' => '0123R0012345V000202']);
        $res1 = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->berulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);
        $g1Id = $res1->json('id');

        // Kelompok 2: 4 anggota
        $noRm2 = 'RM666002';
        $k3 = $this->buatKunjungan(['no_rm' => $noRm2, 'no_sep' => '0123R0012345V000203']);
        $k4 = $this->buatKunjungan(['no_rm' => $noRm2, 'no_sep' => '0123R0012345V000204']);
        $k5 = $this->buatKunjungan(['no_rm' => $noRm2, 'no_sep' => '0123R0012345V000205']);
        $k6 = $this->buatKunjungan(['no_rm' => $noRm2, 'no_sep' => '0123R0012345V000206']);
        $res2 = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->berulang->id,
            'kunjungan_utama_id' => $k3->id,
            'kunjungan_ids' => [$k3->id, $k4->id, $k5->id, $k6->id],
        ]);
        $g2Id = $res2->json('id');

        $queryLog = [];
        DB::listen(function ($query) use (&$queryLog) {
            $queryLog[] = $query->sql;
        });

        // Warm up auth / session cache
        $this->actingAs($this->picUser)->getJson("/api/kelompok-tagihan/{$g1Id}")->assertOk();

        // Hitung query untuk kelompok 1 (2 anggota)
        $startG1 = count($queryLog);
        $this->actingAs($this->picUser)->getJson("/api/kelompok-tagihan/{$g1Id}")->assertOk();
        $queriesG1 = count($queryLog) - $startG1;

        // Hitung query untuk kelompok 2 (4 anggota)
        $startG2 = count($queryLog);
        $this->actingAs($this->picUser)->getJson("/api/kelompok-tagihan/{$g2Id}")->assertOk();
        $queriesG2 = count($queryLog) - $startG2;

        // Jumlah query harus sama, membuktikan tidak ada query per-anggota (tanpa N+1)
        $this->assertEquals($queriesG1, $queriesG2, "Jumlah query untuk 2 anggota ({$queriesG1}) berbeda dengan 4 anggota ({$queriesG2}), terjadi N+1!");
        $this->assertLessThanOrEqual(15, $queriesG1, 'Jumlah query seharusnya tidak berlebihan.');
    }
}
