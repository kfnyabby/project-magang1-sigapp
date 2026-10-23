<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PemberitahuanRencana;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use App\Models\User;
use App\Services\RencanaMatcher;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TahapB13TanggalRencanaAndPemberitahuanTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected User $otherPicUser;

    protected JenisLayanan $layananPoli;

    protected PotensiPending $preKemo;

    protected PotensiPending $preOp;

    protected PotensiPending $fragmentasi;

    protected PotensiPending $berulang;

    protected PotensiPending $maladministrasi;

    protected StatusKlaim $statusTahan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();
        $this->otherPicUser = User::create([
            'username' => 'pic_lain',
            'name' => 'PIC Lain',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'is_active' => true,
        ]);

        $this->layananPoli = JenisLayanan::firstOrCreate(['nama' => 'Poli Penyakit Dalam']);

        $this->preKemo = PotensiPending::where('nama', 'Pre Kemoterapi')->first();
        $this->preOp = PotensiPending::where('nama', 'Pre Operasi')->first();
        $this->fragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $this->berulang = PotensiPending::where('nama', 'Kunjungan Berulang')->first();
        $this->maladministrasi = PotensiPending::where('nama', 'Maladministrasi')->first();

        $this->statusTahan = StatusKlaim::where('nama', 'Tahan')->first();
    }

    /**
     * Helper to create a fake synthetic CSV UploadedFile.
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

    public function test_master_data_potensi_pending_menerima_dan_mengembalikan_tanggal_rencana(): void
    {
        // 1. Verifikasi seed awal
        $this->assertTrue((bool) $this->preKemo->butuh_tanggal_rencana);
        $this->assertEquals('Tanggal rencana kemoterapi', $this->preKemo->label_tanggal_rencana);

        $this->assertTrue((bool) $this->preOp->butuh_tanggal_rencana);
        $this->assertEquals('Tanggal rencana operasi', $this->preOp->label_tanggal_rencana);

        $this->assertTrue((bool) $this->fragmentasi->butuh_tanggal_rencana);
        $this->assertEquals('Tanggal kunjungan terkait', $this->fragmentasi->label_tanggal_rencana);

        $this->assertTrue((bool) $this->berulang->butuh_tanggal_rencana);
        $this->assertEquals('Tanggal kontrol berikutnya', $this->berulang->label_tanggal_rencana);

        $this->assertFalse((bool) $this->maladministrasi->butuh_tanggal_rencana);

        // 2. Admin dapat mengubah kedua kolom via MasterData API
        $resUpdate = $this->actingAs($this->adminUser)->patchJson("/api/master/potensi-pending/{$this->maladministrasi->id}", [
            'butuh_tanggal_rencana' => true,
            'label_tanggal_rencana' => 'Tanggal revisi berkas',
        ]);

        $resUpdate->assertStatus(200)
            ->assertJsonPath('butuh_tanggal_rencana', true)
            ->assertJsonPath('label_tanggal_rencana', 'Tanggal revisi berkas');

        $this->maladministrasi->refresh();
        $this->assertTrue((bool) $this->maladministrasi->butuh_tanggal_rencana);
        $this->assertEquals('Tanggal revisi berkas', $this->maladministrasi->label_tanggal_rencana);

        // Kembalikan ke false untuk pengujian berikutnya
        $this->maladministrasi->update([
            'butuh_tanggal_rencana' => false,
            'label_tanggal_rencana' => null,
        ]);
    }

    public function test_validasi_per_kategori_dan_tanggal_sebelum_registrasi(): void
    {
        $kunjungan = Kunjungan::create([
            'id_kunjungan_simrs' => 881001,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-001',
            'nama_pasien' => 'PASIEN SYNTHETIC 001',
            'jenis_kelamin' => 'L',
            'umur' => '45',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000001',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->maladministrasi->id,
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // 1. Kategori Maladministrasi tidak memakai tanggal rencana -> 422
        $resKategoriInvalid = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjungan->id}", [
            'tanggal_rencana' => '2026-10-25',
            'version' => 1,
        ]);

        $resKategoriInvalid->assertStatus(422)
            ->assertJsonPath('message', 'Kategori ini tidak memakai tanggal rencana');

        // 2. Ubah kategori ke Pre Operasi, tetapi tanggal rencana sebelum tanggal registrasi (2026-10-19 < 2026-10-20) -> 422
        $resTanggalSebelum = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjungan->id}", [
            'potensi_pending_id' => $this->preOp->id,
            'tanggal_rencana' => '2026-10-19',
            'version' => 1,
        ]);

        $resTanggalSebelum->assertStatus(422)
            ->assertJsonPath('message', 'Tanggal rencana tidak boleh sebelum tanggal registrasi.');

        // 3. Tanggal rencana valid (>= tgl_registrasi) dengan kategori yang membutuhkan -> 200
        $resOk = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjungan->id}", [
            'potensi_pending_id' => $this->preOp->id,
            'tanggal_rencana' => '2026-10-25',
            'version' => 1,
        ]);

        $resOk->assertStatus(200)
            ->assertJsonPath('tanggal_rencana', '2026-10-25')
            ->assertJsonPath('pemberitahuan_baru', 0)
            ->assertJsonPath('version', 2);

        $kunjungan->refresh();
        $this->assertEquals('2026-10-25', $kunjungan->tanggal_rencana->format('Y-m-d'));
        $this->assertEquals(2, $kunjungan->version);

        // Audit log tercatat
        $audit = AuditLog::where('entitas', 'kunjungan')
            ->where('entitas_id', $kunjungan->id)
            ->where('aksi', 'update')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertEquals('2026-10-25', $audit->nilai_baru['tanggal_rencana']);
    }

    public function test_pembersihan_tanggal_rencana_saat_kategori_berubah_ke_yang_tidak_memakainya(): void
    {
        $kunjungan = Kunjungan::create([
            'id_kunjungan_simrs' => 881002,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-002',
            'nama_pasien' => 'PASIEN SYNTHETIC 002',
            'jenis_kelamin' => 'P',
            'umur' => '30',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000002',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preKemo->id,
            'tanggal_rencana' => '2026-10-25',
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // Ubah kategori ke Maladministrasi tanpa menyertakan tanggal_rencana di body
        $res = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjungan->id}", [
            'potensi_pending_id' => $this->maladministrasi->id,
            'version' => 1,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('tanggal_rencana', null)
            ->assertJsonPath('version', 2);

        $kunjungan->refresh();
        $this->assertNull($kunjungan->tanggal_rencana);

        // Audit log mencatat tanggal_rencana menjadi null
        $audit = AuditLog::where('entitas', 'kunjungan')
            ->where('entitas_id', $kunjungan->id)
            ->where('aksi', 'update')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertEquals('2026-10-25', $audit->nilai_lama['tanggal_rencana']);
        $this->assertNull($audit->nilai_baru['tanggal_rencana']);
    }

    public function test_alert_langsung_saat_tanggal_diisi_untuk_kunjungan_yang_sudah_ada(): void
    {
        // Kunjungan 1: Sumber rencana (Pre Operasi)
        $kunjungan1 = Kunjungan::create([
            'id_kunjungan_simrs' => 881003,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-003',
            'nama_pasien' => 'PASIEN SYNTHETIC 003',
            'jenis_kelamin' => 'L',
            'umur' => '50',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000003',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preOp->id,
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // Kunjungan 2: Sudah ada di DB dengan RM sama dan tanggal registrasi 2026-10-25
        $kunjungan2 = Kunjungan::create([
            'id_kunjungan_simrs' => 881004,
            'tgl_registrasi' => '2026-10-25 09:30:00',
            'no_rm' => 'RM-B13-003',
            'nama_pasien' => 'PASIEN SYNTHETIC 003',
            'jenis_kelamin' => 'L',
            'umur' => '50',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000004',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // Isi tanggal_rencana pada Kunjungan 1 ke '2026-10-25'
        $res = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjungan1->id}", [
            'tanggal_rencana' => '2026-10-25',
            'version' => 1,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('tanggal_rencana', '2026-10-25')
            ->assertJsonPath('pemberitahuan_baru', 1);

        // Pastikan row tabel pemberitahuan_rencana terbentuk
        $pemberitahuan = PemberitahuanRencana::where('kunjungan_rencana_id', $kunjungan1->id)
            ->where('kunjungan_cocok_id', $kunjungan2->id)
            ->first();

        $this->assertNotNull($pemberitahuan);
        $this->assertEquals('2026-10-25', $pemberitahuan->tanggal->format('Y-m-d'));
        $this->assertEquals('baru', $pemberitahuan->status);
    }

    public function test_tidak_cocok_untuk_no_rm_berbeda_atau_tanggal_berbeda_atau_kelompok_sama(): void
    {
        $kunjunganSumber = Kunjungan::create([
            'id_kunjungan_simrs' => 881005,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-005',
            'nama_pasien' => 'PASIEN SYNTHETIC 005',
            'jenis_kelamin' => 'L',
            'umur' => '50',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000005',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preKemo->id,
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // Kunjungan RM beda (tanggal sama 2026-10-25)
        Kunjungan::create([
            'id_kunjungan_simrs' => 881006,
            'tgl_registrasi' => '2026-10-25 09:00:00',
            'no_rm' => 'RM-B13-DIFF',
            'nama_pasien' => 'PASIEN SYNTHETIC LAIN',
            'jenis_kelamin' => 'L',
            'umur' => '50',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000006',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        // Kunjungan RM sama tetapi tanggal beda (2026-10-26)
        Kunjungan::create([
            'id_kunjungan_simrs' => 881007,
            'tgl_registrasi' => '2026-10-26 09:00:00',
            'no_rm' => 'RM-B13-005',
            'nama_pasien' => 'PASIEN SYNTHETIC 005',
            'jenis_kelamin' => 'L',
            'umur' => '50',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000007',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        // Kunjungan RM sama dan tanggal sama (2026-10-25) TETAPI berada dalam kelompok yang sama
        $kelompok = KelompokTagihan::create([
            'potensi_pending_id' => $this->preKemo->id,
            'kunjungan_utama_id' => $kunjunganSumber->id,
            'dibuat_oleh_id' => $this->picUser->id,
            'alasan_pemilihan_utama' => 'Kunjungan kemo utama',
        ]);
        $kunjunganSumber->update(['kelompok_id' => $kelompok->id, 'peran_gabung' => 'utama']);

        $kunjunganAnggota = Kunjungan::create([
            'id_kunjungan_simrs' => 881008,
            'tgl_registrasi' => '2026-10-25 09:00:00',
            'no_rm' => 'RM-B13-005',
            'nama_pasien' => 'PASIEN SYNTHETIC 005',
            'jenis_kelamin' => 'L',
            'umur' => '50',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000008',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'kelompok_id' => $kelompok->id,
            'peran_gabung' => 'digabung',
            'version' => 1,
        ]);

        // Patch tanggal_rencana
        $res = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjunganSumber->id}", [
            'tanggal_rencana' => '2026-10-25',
            'version' => $kunjunganSumber->version,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('pemberitahuan_baru', 0);

        $this->assertEquals(0, PemberitahuanRencana::where('kunjungan_rencana_id', $kunjunganSumber->id)->count());
    }

    public function test_cocok_setelah_import_dan_pemberitahuan_tidak_ganda_pada_import_ulang(): void
    {
        // 1. Kunjungan yang sudah ada di database dengan tanggal_rencana
        $kunjunganLama = Kunjungan::create([
            'id_kunjungan_simrs' => 881010,
            'tgl_registrasi' => '2026-10-15 08:00:00',
            'no_rm' => 'RM-B13-IMPORT',
            'nama_pasien' => 'PASIEN IMPORT MATCH',
            'jenis_kelamin' => 'P',
            'umur' => '35',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000010',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preKemo->id,
            'tanggal_rencana' => '2026-10-28',
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // 2. Import file baru yang memuat kunjungan dengan No. RM sama dan tanggal registrasi sama (2026-10-28)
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
            [
                '881011',
                '28-10-2026 10:15',
                'RM-B13-IMPORT',
                'Pasien Import Match',
                'P',
                '35',
                'UMUM',
                'dr. Jaga',
                'BPJS - INACBGS',
                '0001',
                '0205R0121026V000011',
                'Catatan 1',
                'KRS',
                'Klaim OK',
                'Dr. Validator',
            ],
        ];

        $csvFile = $this->createCsvFile('export_igd_match.csv', $headers, $rows);

        $resPreview = $this->actingAs($this->adminUser)->postJson('/api/imports/preview', [
            'file' => $csvFile,
        ]);
        $resPreview->assertStatus(200);
        $token = $resPreview->json('preview_token');

        // Confirm import
        $resConfirm = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $token,
        ]);

        $resConfirm->assertStatus(201)
            ->assertJsonPath('pemberitahuan_rencana.jumlah_baru', 1);

        $this->assertEquals(1, PemberitahuanRencana::where('kunjungan_rencana_id', $kunjunganLama->id)->count());

        // 3. Jalankan matcher kembali (misal import ulang atau re-run) -> pemberitahuan tidak ganda
        $matcher = app(RencanaMatcher::class);
        $kunjunganBaru = Kunjungan::where('id_kunjungan_simrs', 881011)->first();
        $this->assertNotNull($kunjunganBaru);

        $secondRun = $matcher->matchVisits(collect([$kunjunganBaru]));
        $this->assertEquals(0, $secondRun);
        $this->assertEquals(1, PemberitahuanRencana::where('kunjungan_rencana_id', $kunjunganLama->id)->count());
    }

    public function test_pembersihan_saat_tanggal_rencana_diubah_atau_dikosongkan(): void
    {
        $kunjunganSumber = Kunjungan::create([
            'id_kunjungan_simrs' => 881020,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-CLEAN',
            'nama_pasien' => 'PASIEN BERSIH',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000020',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preOp->id,
            'tanggal_rencana' => '2026-10-25',
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        $kunjunganCocok = Kunjungan::create([
            'id_kunjungan_simrs' => 881021,
            'tgl_registrasi' => '2026-10-25 08:30:00',
            'no_rm' => 'RM-B13-CLEAN',
            'nama_pasien' => 'PASIEN BERSIH',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000021',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        // Buat satu notifikasi 'baru' dan satu notifikasi 'ditangani'
        $notifBaru = PemberitahuanRencana::create([
            'kunjungan_rencana_id' => $kunjunganSumber->id,
            'kunjungan_cocok_id' => $kunjunganCocok->id,
            'tanggal' => '2026-10-25',
            'status' => 'baru',
        ]);

        $kunjunganCocok2 = Kunjungan::create([
            'id_kunjungan_simrs' => 881022,
            'tgl_registrasi' => '2026-10-25 11:00:00',
            'no_rm' => 'RM-B13-CLEAN',
            'nama_pasien' => 'PASIEN BERSIH',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Dokter Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000022',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        $notifDitangani = PemberitahuanRencana::create([
            'kunjungan_rencana_id' => $kunjunganSumber->id,
            'kunjungan_cocok_id' => $kunjunganCocok2->id,
            'tanggal' => '2026-10-25',
            'status' => 'ditangani',
            'ditangani_oleh_id' => $this->picUser->id,
            'ditangani_pada' => now(),
        ]);

        // 1. Ubah tanggal_rencana ke tanggal lain yang tidak ada kunjungannya (2026-10-29)
        $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjunganSumber->id}", [
            'tanggal_rencana' => '2026-10-29',
            'version' => 1,
        ])->assertStatus(200);

        // Notifikasi 'baru' yang tanggalnya 2026-10-25 terhapus karena tidak cocok lagi
        $this->assertDatabaseMissing('pemberitahuan_rencana', [
            'id' => $notifBaru->id,
        ]);

        // Notifikasi 'ditangani' TETAP tersimpan (tidak terhapus karena status bukan 'baru')
        $this->assertDatabaseHas('pemberitahuan_rencana', [
            'id' => $notifDitangani->id,
            'status' => 'ditangani',
        ]);

        // 2. Kosongkan tanggal_rencana (set null)
        $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$kunjunganSumber->id}", [
            'tanggal_rencana' => null,
            'version' => 2,
        ])->assertStatus(200);

        $kunjunganSumber->refresh();
        $this->assertNull($kunjunganSumber->tanggal_rencana);
    }

    public function test_endpoint_get_pemberitahuan_dan_ringkasan_dan_filter_saya(): void
    {
        $kunjungan1 = Kunjungan::create([
            'id_kunjungan_simrs' => 881031,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-EP1',
            'nama_pasien' => 'PASIEN PIC 1',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Spesialis Satu',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000031',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preOp->id,
            'tanggal_rencana' => '2026-10-25',
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id, // Milik PIC Rima
            'version' => 1,
        ]);

        $kunjungan2 = Kunjungan::create([
            'id_kunjungan_simrs' => 881032,
            'tgl_registrasi' => '2026-10-25 08:30:00',
            'no_rm' => 'RM-B13-EP1',
            'nama_pasien' => 'PASIEN PIC 1',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Spesialis Satu',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000032',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        $kunjungan3 = Kunjungan::create([
            'id_kunjungan_simrs' => 881033,
            'tgl_registrasi' => '2026-10-21 08:00:00',
            'no_rm' => 'RM-B13-EP2',
            'nama_pasien' => 'PASIEN PIC LAIN',
            'jenis_kelamin' => 'P',
            'umur' => '50',
            'dpjp' => 'dr. Spesialis Dua',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000033',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preKemo->id,
            'tanggal_rencana' => '2026-10-26',
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->otherPicUser->id, // Milik PIC Lain
            'version' => 1,
        ]);

        $kunjungan4 = Kunjungan::create([
            'id_kunjungan_simrs' => 881034,
            'tgl_registrasi' => '2026-10-26 09:00:00',
            'no_rm' => 'RM-B13-EP2',
            'nama_pasien' => 'PASIEN PIC LAIN',
            'jenis_kelamin' => 'P',
            'umur' => '50',
            'dpjp' => 'dr. Spesialis Dua',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000034',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        // Buat 3 notifikasi
        // Notif 1: milik picUser, status baru
        $notif1 = PemberitahuanRencana::create([
            'kunjungan_rencana_id' => $kunjungan1->id,
            'kunjungan_cocok_id' => $kunjungan2->id,
            'tanggal' => '2026-10-25',
            'status' => 'baru',
        ]);

        // Notif 2: milik otherPicUser, status baru
        $notif2 = PemberitahuanRencana::create([
            'kunjungan_rencana_id' => $kunjungan3->id,
            'kunjungan_cocok_id' => $kunjungan4->id,
            'tanggal' => '2026-10-26',
            'status' => 'baru',
        ]);

        $kunjungan5 = Kunjungan::create([
            'id_kunjungan_simrs' => 881035,
            'tgl_registrasi' => '2026-10-25 14:00:00',
            'no_rm' => 'RM-B13-EP1',
            'nama_pasien' => 'PASIEN PIC 1',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Spesialis Satu',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000035',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        // Notif 3: milik picUser, status diabaikan
        $notif3 = PemberitahuanRencana::create([
            'kunjungan_rencana_id' => $kunjungan1->id,
            'kunjungan_cocok_id' => $kunjungan5->id,
            'tanggal' => '2026-10-25',
            'status' => 'diabaikan',
            'ditangani_oleh_id' => $this->picUser->id,
            'ditangani_pada' => now(),
        ]);

        // A. GET /api/pemberitahuan/ringkasan (Semua baru = 2)
        $resRingkasanSemua = $this->actingAs($this->picUser)->getJson('/api/pemberitahuan/ringkasan');
        $resRingkasanSemua->assertStatus(200)
            ->assertJsonPath('jumlah_baru', 2);

        // B. GET /api/pemberitahuan/ringkasan?saya=true (Milik rima yang baru = 1)
        $resRingkasanSaya = $this->actingAs($this->picUser)->getJson('/api/pemberitahuan/ringkasan?saya=true');
        $resRingkasanSaya->assertStatus(200)
            ->assertJsonPath('jumlah_baru', 1);

        // C. GET /api/pemberitahuan?status=baru (default) -> 2 item
        $resListBaru = $this->actingAs($this->picUser)->getJson('/api/pemberitahuan');
        $resListBaru->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // D. GET /api/pemberitahuan?status=semua -> 3 item
        $resListSemua = $this->actingAs($this->picUser)->getJson('/api/pemberitahuan?status=semua');
        $resListSemua->assertStatus(200)
            ->assertJsonCount(3, 'data');

        // E. GET /api/pemberitahuan?status=baru&saya=true -> 1 item (milik rima)
        $resListSaya = $this->actingAs($this->picUser)->getJson('/api/pemberitahuan?status=baru&saya=true');
        $resListSaya->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $notif1->id)
            ->assertJsonPath('data.0.status', 'baru')
            ->assertJsonPath('data.0.tanggal', '2026-10-25')
            ->assertJsonPath('data.0.rencana.id', $kunjungan1->id)
            ->assertJsonPath('data.0.rencana.no_rm', 'RM-B13-EP1')
            ->assertJsonPath('data.0.rencana.kategori', 'Pre Operasi')
            ->assertJsonPath('data.0.rencana.label_tanggal', 'Tanggal rencana operasi')
            ->assertJsonPath('data.0.rencana.tanggal_rencana', '2026-10-25')
            ->assertJsonPath('data.0.rencana.pic', $this->picUser->name)
            ->assertJsonPath('data.0.cocok.id', $kunjungan2->id)
            ->assertJsonPath('data.0.cocok.tgl_registrasi', '2026-10-25 08:30')
            ->assertJsonPath('data.0.cocok.sep_efektif', 'valid');
    }

    public function test_patch_status_pemberitahuan_dan_audit(): void
    {
        $kunjungan1 = Kunjungan::create([
            'id_kunjungan_simrs' => 881041,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-PATCH',
            'nama_pasien' => 'PASIEN PATCH',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000041',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preOp->id,
            'tanggal_rencana' => '2026-10-25',
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        $kunjungan2 = Kunjungan::create([
            'id_kunjungan_simrs' => 881042,
            'tgl_registrasi' => '2026-10-25 08:30:00',
            'no_rm' => 'RM-B13-PATCH',
            'nama_pasien' => 'PASIEN PATCH',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000042',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        $notif = PemberitahuanRencana::create([
            'kunjungan_rencana_id' => $kunjungan1->id,
            'kunjungan_cocok_id' => $kunjungan2->id,
            'tanggal' => '2026-10-25',
            'status' => 'baru',
        ]);

        // Status invalid -> 422
        $resInvalid = $this->actingAs($this->picUser)->patchJson("/api/pemberitahuan/{$notif->id}", [
            'status' => 'tidak_valid',
        ]);
        $resInvalid->assertStatus(422);

        // Status valid 'ditangani' -> 200
        $resOk = $this->actingAs($this->picUser)->patchJson("/api/pemberitahuan/{$notif->id}", [
            'status' => 'ditangani',
        ]);

        $resOk->assertStatus(200)
            ->assertJsonPath('status', 'ditangani')
            ->assertJsonPath('ditangani_oleh.id', $this->picUser->id);

        $notif->refresh();
        $this->assertEquals('ditangani', $notif->status);
        $this->assertEquals($this->picUser->id, $notif->ditangani_oleh_id);
        $this->assertNotNull($notif->ditangani_pada);

        // Audit log tercatat
        $audit = AuditLog::where('entitas', 'pemberitahuan_rencana')
            ->where('entitas_id', $notif->id)
            ->where('aksi', 'update_status')
            ->first();

        $this->assertNotNull($audit);
        $this->assertEquals('baru', $audit->nilai_lama['status']);
        $this->assertEquals('ditangani', $audit->nilai_baru['status']);
        $this->assertEquals($this->picUser->id, $audit->user_id);
    }

    public function test_cascade_saat_kunjungan_dihapus(): void
    {
        $kunjungan1 = Kunjungan::create([
            'id_kunjungan_simrs' => 881051,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => 'RM-B13-CASCADE',
            'nama_pasien' => 'PASIEN CASCADE',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000051',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'potensi_pending_id' => $this->preOp->id,
            'tanggal_rencana' => '2026-10-25',
            'status_klaim_id' => $this->statusTahan->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        $kunjungan2 = Kunjungan::create([
            'id_kunjungan_simrs' => 881052,
            'tgl_registrasi' => '2026-10-25 08:30:00',
            'no_rm' => 'RM-B13-CASCADE',
            'nama_pasien' => 'PASIEN CASCADE',
            'jenis_kelamin' => 'L',
            'umur' => '40',
            'dpjp' => 'dr. Spesialis',
            'asuransi' => 'BPJS',
            'no_sep' => '0001R0011234V000052',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->layananPoli->id,
            'status_klaim_id' => $this->statusTahan->id,
            'version' => 1,
        ]);

        $notif = PemberitahuanRencana::create([
            'kunjungan_rencana_id' => $kunjungan1->id,
            'kunjungan_cocok_id' => $kunjungan2->id,
            'tanggal' => '2026-10-25',
            'status' => 'baru',
        ]);

        $this->assertDatabaseHas('pemberitahuan_rencana', ['id' => $notif->id]);

        // Hapus kunjungan sumber (rencana) via DELETE /api/kunjungan/{id}
        $resDelete = $this->actingAs($this->adminUser)->deleteJson("/api/kunjungan/{$kunjungan1->id}");
        $resDelete->assertStatus(200);

        // Pastikan notifikasi ikut terhapus
        $this->assertDatabaseMissing('pemberitahuan_rencana', ['id' => $notif->id]);
    }
}
