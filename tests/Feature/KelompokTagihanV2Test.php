<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use App\Models\SubKategori;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class KelompokTagihanV2Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected JenisLayanan $poliPenyakitDalam;

    protected JenisLayanan $poliBedah;

    protected JenisLayanan $poliHemodialisa;

    protected PotensiPending $kategoriBerulang;

    protected PotensiPending $kategoriFragmentasi;

    protected PotensiPending $kategoriPreOp;

    protected PotensiPending $kategoriLaporanTindakan;

    protected StatusKlaim $statusKlaimBelumProses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();

        $this->poliPenyakitDalam = JenisLayanan::firstOrCreate(
            ['nama' => 'Poli Penyakit Dalam'],
            ['exclude_fragmentasi' => false, 'is_active' => true]
        );

        $this->poliBedah = JenisLayanan::firstOrCreate(
            ['nama' => 'Poli Bedah'],
            ['exclude_fragmentasi' => false, 'is_active' => true]
        );

        $this->poliHemodialisa = JenisLayanan::firstOrCreate(
            ['nama' => 'Hemodialisa'],
            ['exclude_fragmentasi' => true, 'is_active' => true]
        );

        $this->kategoriBerulang = PotensiPending::where('nama', 'Kunjungan Berulang')->first();
        $this->kategoriFragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $this->kategoriPreOp = PotensiPending::where('nama', 'Pre Operasi')->first();
        $this->kategoriLaporanTindakan = PotensiPending::where('nama', 'Laporan Tindakan')->first();

        $this->statusKlaimBelumProses = StatusKlaim::firstOrCreate(
            ['kode' => 'belum_proses'],
            ['nama' => 'Belum Proses', 'is_system' => true, 'is_active' => true]
        );
    }

    public function test_strategy_first_or_highest_tarif_earliest_passes_without_reason(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 101,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000001',
            'nama_pasien' => 'Pasien A',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 102,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000001',
            'nama_pasien' => 'Pasien A',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 500000,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'version' => 1,
        ]);

        // Earliest k1 chosen as main without reason: should succeed
        $response = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'kunjungan_utama_id' => $k1->id,
                'potensi_pending' => 'Kunjungan Berulang',
                'strategi_gabung' => 'first_or_highest_tarif',
            ]);
    }

    public function test_strategy_first_or_highest_tarif_later_fails_without_reason(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 103,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000002',
            'nama_pasien' => 'Pasien B',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000,
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 104,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000002',
            'nama_pasien' => 'Pasien B',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 500000,
            'version' => 1,
        ]);

        // Later k2 chosen as main without reason: 422
        $response = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k2->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_pemilihan_utama']);
    }

    public function test_strategy_first_or_highest_tarif_later_with_highest_tarif_passes_with_reason(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 105,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000003',
            'nama_pasien' => 'Pasien C',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000,
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 106,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000003',
            'nama_pasien' => 'Pasien C',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 600000,
            'version' => 1,
        ]);

        // Later k2 has highest tarif (600k vs 300k) and provides valid reason: 201
        $response = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k2->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Tarif tindakan kedua lebih tinggi dan komprehensif',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'kunjungan_utama_id' => $k2->id,
            ]);
    }

    public function test_strategy_first_or_highest_tarif_later_not_highest_tarif_fails_even_with_reason(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 107,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000004',
            'nama_pasien' => 'Pasien D',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 800000, // Earliest has highest tarif
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 108,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000004',
            'nama_pasien' => 'Pasien D',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000, // Later has lower tarif
            'version' => 1,
        ]);

        // Later k2 is not earliest and not highest tarif when all members have tarif: 422
        $response = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k2->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Alasan yang mencoba memilih tarif lebih rendah',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['kunjungan_utama_id']);
    }

    public function test_strategy_highest_tarif_requires_reason_and_highest_tarif(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 109,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000005',
            'nama_pasien' => 'Pasien E',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 700000,
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 110,
            'tgl_registrasi' => '2026-10-02 09:00:00',
            'no_rm' => '000000005',
            'nama_pasien' => 'Pasien E',
            'jenis_layanan_id' => $this->poliBedah->id,
            'tarif' => 400000,
            'version' => 1,
        ]);

        // 1. Without reason: 422
        $resNoReason = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriFragmentasi->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);
        $resNoReason->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_pemilihan_utama']);

        // 2. Short reason (< 5 chars): 422
        $resShortReason = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriFragmentasi->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'abc',
        ]);
        $resShortReason->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_pemilihan_utama']);

        // 3. Lower tarif chosen as main when all have tarif: 422
        $resLowerTarif = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriFragmentasi->id,
            'kunjungan_utama_id' => $k2->id, // tarif 400k < 700k
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Alasan memilih tarif yang lebih kecil',
        ]);
        $resLowerTarif->assertStatus(422)
            ->assertJsonValidationErrors(['kunjungan_utama_id']);

        // 4. Highest tarif chosen with valid reason: 201
        $resSuccess = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriFragmentasi->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Tarif tertinggi sesuai aturan fragmentasi PRD v2',
        ]);
        $resSuccess->assertStatus(201)
            ->assertJson([
                'kunjungan_utama_id' => $k1->id,
                'potensi_pending' => 'Fragmentasi',
            ]);
    }

    public function test_strategy_latest_tindakan_requires_latest_visit(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 111,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000006',
            'nama_pasien' => 'Pasien F',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 112,
            'tgl_registrasi' => '2026-10-05 10:00:00', // Latest
            'no_rm' => '000000006',
            'nama_pasien' => 'Pasien F',
            'jenis_layanan_id' => $this->poliBedah->id,
            'version' => 1,
        ]);

        // Choosing non-latest k1 fails: 422
        $resFail = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriPreOp->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);
        $resFail->assertStatus(422)
            ->assertJsonValidationErrors(['kunjungan_utama_id']);

        // Choosing latest k2 succeeds: 201
        $resSuccess = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriPreOp->id,
            'kunjungan_utama_id' => $k2->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);
        $resSuccess->assertStatus(201)
            ->assertJson([
                'kunjungan_utama_id' => $k2->id,
                'potensi_pending' => 'Pre Operasi',
            ]);
    }

    public function test_cannot_merge_when_ada_gabung_is_false(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 113,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000007',
            'nama_pasien' => 'Pasien G',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 114,
            'tgl_registrasi' => '2026-10-02 08:00:00',
            'no_rm' => '000000007',
            'nama_pasien' => 'Pasien G',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);

        // Laporan Tindakan has ada_gabung = false
        $res = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriLaporanTindakan->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['potensi_pending_id']);
    }

    public function test_priority_conflict_rejects_higher_priority_visit_and_allows_lower_priority(): void
    {
        // Laporan Tindakan prioritas = 2 (higher priority)
        // Fragmentasi prioritas = 3 (lower priority)
        $kHigher = Kunjungan::create([
            'id_kunjungan_simrs' => 115,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000008',
            'nama_pasien' => 'Pasien H',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'potensi_pending_id' => $this->kategoriLaporanTindakan->id, // Prioritas 2
            'tarif' => 900000,
            'version' => 1,
        ]);

        $kMember = Kunjungan::create([
            'id_kunjungan_simrs' => 116,
            'tgl_registrasi' => '2026-10-02 09:00:00',
            'no_rm' => '000000008',
            'nama_pasien' => 'Pasien H',
            'jenis_layanan_id' => $this->poliBedah->id,
            'tarif' => 300000,
            'version' => 1,
        ]);

        // Try merging into Fragmentasi (Prioritas 3) -> should reject with 422
        $res = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriFragmentasi->id,
            'kunjungan_utama_id' => $kHigher->id,
            'kunjungan_ids' => [$kHigher->id, $kMember->id],
            'alasan_pemilihan_utama' => 'Tarif tertinggi untuk uji prioritas',
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['potensi_pending_id']);

        $errorMsg = $res->json('errors.potensi_pending_id.0');
        $this->assertStringContainsString("Kunjungan {$kHigher->id} berkategori Laporan Tindakan (prioritas lebih tinggi). Lengkapi dan ajukan sendiri.", $errorMsg);
    }

    public function test_validations_reject_mismatched_rm_duplicate_valid_sep_and_rawat_inap(): void
    {
        // 1. Mismatched No. RM
        $kRm1 = Kunjungan::create([
            'id_kunjungan_simrs' => 117,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000010',
            'nama_pasien' => 'Pasien RM1',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        $kRm2 = Kunjungan::create([
            'id_kunjungan_simrs' => 118,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000011', // Different RM
            'nama_pasien' => 'Pasien RM2',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);

        $resDiffRm = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $kRm1->id,
            'kunjungan_ids' => [$kRm1->id, $kRm2->id],
        ]);
        $resDiffRm->assertStatus(422)
            ->assertJsonValidationErrors(['kunjungan_ids']);

        // 2. Duplicate valid SEP in the same group
        $kSep1 = Kunjungan::create([
            'id_kunjungan_simrs' => 119,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000012',
            'nama_pasien' => 'Pasien SEP',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'no_sep' => '0001R0010001V000001',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'version' => 1,
        ]);
        $kSep2 = Kunjungan::create([
            'id_kunjungan_simrs' => 120,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000012',
            'nama_pasien' => 'Pasien SEP',
            'jenis_layanan_id' => $this->poliBedah->id,
            'no_sep' => '0001R0010001V000001', // Same valid SEP!
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'version' => 1,
        ]);

        $resDupSep = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $kSep1->id,
            'kunjungan_ids' => [$kSep1->id, $kSep2->id],
        ]);
        $resDupSep->assertStatus(422)
            ->assertJsonValidationErrors(['kunjungan_ids']);
        $this->assertStringContainsString("Kunjungan {$kSep1->id} dan {$kSep2->id} memiliki nomor SEP yang sama", $resDupSep->json('errors.kunjungan_ids.0'));

        // 3. Rawat inap SEP
        $kRanap = Kunjungan::create([
            'id_kunjungan_simrs' => 121,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000012',
            'nama_pasien' => 'Pasien SEP',
            'jenis_layanan_id' => $this->poliBedah->id,
            'no_sep' => 'PASIENRAWATINAP123',
            'sep_valid' => false,
            'sep_jenis' => 'rawat_inap',
            'version' => 1,
        ]);

        $resRanap = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $kSep1->id,
            'kunjungan_ids' => [$kSep1->id, $kRanap->id],
        ]);
        $resRanap->assertStatus(422)
            ->assertJsonValidationErrors(['kunjungan_ids']);
        $this->assertStringContainsString("berstatus SEP rawat inap dan tidak dapat digabung", $resRanap->json('errors.kunjungan_ids.0'));
    }

    public function test_store_rejects_visit_already_in_another_group_409(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 122,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000015',
            'nama_pasien' => 'Pasien Kelompok',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 500000,
            'version' => 1,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 123,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000015',
            'nama_pasien' => 'Pasien Kelompok',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000,
            'version' => 1,
        ]);

        // First group created successfully
        $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ])->assertStatus(201);

        $k3 = Kunjungan::create([
            'id_kunjungan_simrs' => 124,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000015',
            'nama_pasien' => 'Pasien Kelompok',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 200000,
            'version' => 1,
        ]);

        // Trying to group k2 (already in group 1) with k3: returns 409
        $resConflict = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k2->id,
            'kunjungan_ids' => [$k2->id, $k3->id],
        ]);

        $resConflict->assertStatus(409);
        $this->assertStringContainsString("Kunjungan {$k2->id} sudah tergabung di kelompok lain.", $resConflict->json('message'));
    }

    public function test_store_increments_version_saves_premerge_data_and_sets_status_digabung(): void
    {
        $subAwal = SubKategori::where('potensi_pending_id', $this->kategoriFragmentasi->id)->first();

        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 125,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000016',
            'nama_pasien' => 'Pasien Merge Detail',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'potensi_pending_id' => $this->kategoriFragmentasi->id,
            'sub_kategori_id' => $subAwal?->id,
            'tarif' => 800000,
            'version' => 2,
        ]);

        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 126,
            'tgl_registrasi' => '2026-10-02 09:00:00',
            'no_rm' => '000000016',
            'nama_pasien' => 'Pasien Merge Detail',
            'jenis_layanan_id' => $this->poliBedah->id,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'tarif' => 400000,
            'version' => 1,
        ]);

        $res = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriFragmentasi->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Tarif tertinggi sesuai analisis tindakan',
        ]);

        $res->assertStatus(201);
        $res->assertJsonStructure([
            'id',
            'potensi_pending',
            'strategi_gabung',
            'kunjungan_utama_id',
            'alasan_pemilihan_utama',
            'anggota' => [
                '*' => ['id', 'peran_gabung', 'status_klaim'],
            ],
        ]);

        $k1->refresh();
        $k2->refresh();

        // Versions incremented
        $this->assertEquals(3, $k1->version);
        $this->assertEquals(2, $k2->version);

        // Pre-merge columns saved
        $this->assertEquals($this->statusKlaimBelumProses->id, $k2->status_klaim_sebelum_gabung_id);
        $this->assertEquals($subAwal?->id, $k1->sub_kategori_sebelum_gabung_id);

        // Member gets status 'Digabung' (kode: digabung)
        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();
        $this->assertEquals('utama', $k1->peran_gabung);
        $this->assertEquals('digabung', $k2->peran_gabung);
        $this->assertEquals($statusDigabung->id, $k2->status_klaim_id);

        // Audit log created for both visits
        $auditK1 = AuditLog::where('entitas', 'kunjungan')->where('entitas_id', $k1->id)->where('aksi', 'gabung_tagihan')->latest()->first();
        $this->assertNotNull($auditK1);
        $this->assertEquals(2, $auditK1->nilai_lama['version']);
        $this->assertEquals(3, $auditK1->nilai_baru['version']);
    }

    public function test_update_prevents_stealing_member_from_another_group_409(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 127,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000017',
            'nama_pasien' => 'Pasien Update Steal',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 600000,
            'version' => 1,
        ]);
        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 128,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000017',
            'nama_pasien' => 'Pasien Update Steal',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 400000,
            'version' => 1,
        ]);
        $k3 = Kunjungan::create([
            'id_kunjungan_simrs' => 129,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000017',
            'nama_pasien' => 'Pasien Update Steal',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000,
            'version' => 1,
        ]);
        $k4 = Kunjungan::create([
            'id_kunjungan_simrs' => 130,
            'tgl_registrasi' => '2026-10-01 11:00:00',
            'no_rm' => '000000017',
            'nama_pasien' => 'Pasien Update Steal',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 200000,
            'version' => 1,
        ]);

        // Group 1: k1 & k2
        $resG1 = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ])->assertStatus(201);
        $g1Id = $resG1->json('id');

        // Group 2: k3 & k4
        $resG2 = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k3->id,
            'kunjungan_ids' => [$k3->id, $k4->id],
        ])->assertStatus(201);
        $g2Id = $resG2->json('id');

        // Attempt to update Group 2 by including k2 (from Group 1): returns 409
        $resSteal = $this->actingAs($this->picUser)->patchJson("/api/kelompok-tagihan/{$g2Id}", [
            'kunjungan_utama_id' => $k3->id,
            'kunjungan_ids' => [$k3->id, $k4->id, $k2->id],
        ]);

        $resSteal->assertStatus(409);
        $this->assertStringContainsString("Kunjungan {$k2->id} sudah tergabung di kelompok lain.", $resSteal->json('message'));
    }

    public function test_update_restores_removed_visit_and_captures_pre_update_audit(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 131,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000018',
            'nama_pasien' => 'Pasien Update Restore',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'tarif' => 700000,
            'version' => 1,
        ]);
        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 132,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000018',
            'nama_pasien' => 'Pasien Update Restore',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'tarif' => 500000,
            'version' => 1,
        ]);
        $k3 = Kunjungan::create([
            'id_kunjungan_simrs' => 133,
            'tgl_registrasi' => '2026-10-01 10:00:00',
            'no_rm' => '000000018',
            'nama_pasien' => 'Pasien Update Restore',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'tarif' => 300000,
            'version' => 1,
        ]);

        // Form group with k1, k2, k3
        $resStore = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id, $k3->id],
            'alasan_pemilihan_utama' => 'Kunjungan pertama paling lengkap',
            'catatan' => 'Catatan awal',
        ])->assertStatus(201);
        $gId = $resStore->json('id');

        $k3->refresh();
        $this->assertEquals(2, $k3->version);
        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();
        $this->assertEquals($statusDigabung->id, $k3->status_klaim_id);

        // Update group by removing k3
        $resUpdate = $this->actingAs($this->picUser)->patchJson("/api/kelompok-tagihan/{$gId}", [
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
            'alasan_pemilihan_utama' => 'Kunjungan pertama diperbarui',
            'catatan' => 'Catatan setelah k3 dilepas',
        ]);
        $resUpdate->assertStatus(200);

        // k3 restored to original status klaim and kelompok_id is null
        $k3->refresh();
        $this->assertNull($k3->kelompok_id);
        $this->assertNull($k3->peran_gabung);
        $this->assertEquals($this->statusKlaimBelumProses->id, $k3->status_klaim_id);
        $this->assertEquals(3, $k3->version); // version incremented upon release

        // Verify audit log for kelompok_tagihan has nilai_lama taken BEFORE update
        $groupAudit = AuditLog::where('entitas', 'kelompok_tagihan')
            ->where('entitas_id', $gId)
            ->where('aksi', 'update')
            ->latest()
            ->first();

        $this->assertNotNull($groupAudit);
        $this->assertEquals('Kunjungan pertama paling lengkap', $groupAudit->nilai_lama['alasan_pemilihan_utama']);
        $this->assertEquals('Catatan awal', $groupAudit->nilai_lama['catatan']);
        $this->assertEquals('Kunjungan pertama diperbarui', $groupAudit->nilai_baru['alasan_pemilihan_utama']);
        $this->assertEquals('Catatan setelah k3 dilepas', $groupAudit->nilai_baru['catatan']);
    }

    public function test_destroy_dissolves_group_restores_all_members_and_audits_member_ids(): void
    {
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 134,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000019',
            'nama_pasien' => 'Pasien Destroy Test',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'tarif' => 600000,
            'version' => 1,
        ]);
        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 135,
            'tgl_registrasi' => '2026-10-01 09:00:00',
            'no_rm' => '000000019',
            'nama_pasien' => 'Pasien Destroy Test',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'status_klaim_id' => $this->statusKlaimBelumProses->id,
            'tarif' => 400000,
            'version' => 1,
        ]);

        $resStore = $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $k1->id,
            'kunjungan_ids' => [$k1->id, $k2->id],
        ])->assertStatus(201);
        $gId = $resStore->json('id');

        // Delete / dissolve group
        $resDelete = $this->actingAs($this->picUser)->deleteJson("/api/kelompok-tagihan/{$gId}");
        $resDelete->assertStatus(200)
            ->assertJson(['message' => 'Kelompok tagihan diurai.']);

        $this->assertDatabaseMissing('kelompok_tagihan', ['id' => $gId]);

        $k1->refresh();
        $k2->refresh();

        $this->assertNull($k1->kelompok_id);
        $this->assertNull($k2->kelompok_id);
        $this->assertEquals($this->statusKlaimBelumProses->id, $k2->status_klaim_id);
        $this->assertEquals(3, $k1->version); // 1 -> 2 (merge) -> 3 (destroy)
        $this->assertEquals(3, $k2->version);

        // Audit dissolve contains anggota_ids
        $auditDissolve = AuditLog::where('entitas', 'kelompok_tagihan')
            ->where('entitas_id', $gId)
            ->where('aksi', 'dissolve')
            ->first();

        $this->assertNotNull($auditDissolve);
        $this->assertEquals([$k1->id, $k2->id], $auditDissolve->nilai_lama['anggota_ids']);
    }

    public function test_saran_fragmentasi_requires_date_range_and_max_366_days(): void
    {
        // 1. Missing dates -> 422 "Rentang tanggal wajib diisi."
        $resMissing = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi');
        $resMissing->assertStatus(422)
            ->assertJson(['message' => 'Rentang tanggal wajib diisi.'])
            ->assertJsonValidationErrors(['tanggal_dari']);

        // 2. Range > max days (config sigapp.fragmentasi_max_hari, default 92) -> 422
        $maxHari = config('sigapp.fragmentasi_max_hari', 92);
        $resTooLong = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2025-01-01&tanggal_sampai=2026-02-01');
        $resTooLong->assertStatus(422)
            ->assertJson(['message' => "Rentang tanggal maksimal {$maxHari} hari."])
            ->assertJsonValidationErrors(['tanggal_sampai']);
    }

    public function test_saran_fragmentasi_distance_clustering_calendar_days_7_vs_8_and_multi_poli(): void
    {
        // Patient 1: Visit 1 on Oct 1 17:00 (Penyakit Dalam), Visit 2 on Oct 8 09:00 (Bedah)
        // Calendar day diff: startOfDay(Oct 8) - startOfDay(Oct 1) = 7 days -> SHOULD BE SUGGESTED
        $p1k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 201,
            'tgl_registrasi' => '2026-10-01 17:00:00',
            'no_rm' => '000000030',
            'nama_pasien' => 'Pasien 7 Hari Lolos',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 350000,
            'version' => 1,
        ]);
        $p1k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 202,
            'tgl_registrasi' => '2026-10-08 09:00:00',
            'no_rm' => '000000030',
            'nama_pasien' => 'Pasien 7 Hari Lolos',
            'jenis_layanan_id' => $this->poliBedah->id,
            'tarif' => 450000,
            'version' => 1,
        ]);

        // Patient 2: Visit 1 on Oct 1 17:00 (Penyakit Dalam), Visit 2 on Oct 9 09:00 (Bedah)
        // Calendar day diff: 8 days -> SHOULD NOT BE SUGGESTED
        $p2k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 203,
            'tgl_registrasi' => '2026-10-01 17:00:00',
            'no_rm' => '000000031',
            'nama_pasien' => 'Pasien 8 Hari Gagal',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 350000,
            'version' => 1,
        ]);
        $p2k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 204,
            'tgl_registrasi' => '2026-10-09 09:00:00',
            'no_rm' => '000000031',
            'nama_pasien' => 'Pasien 8 Hari Gagal',
            'jenis_layanan_id' => $this->poliBedah->id,
            'tarif' => 450000,
            'version' => 1,
        ]);

        // Patient 3: 2 visits within 3 days, but BOTH in same poli (Penyakit Dalam) -> SHOULD NOT BE SUGGESTED
        $p3k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 205,
            'tgl_registrasi' => '2026-10-02 10:00:00',
            'no_rm' => '000000032',
            'nama_pasien' => 'Pasien 1 Poli',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        $p3k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 206,
            'tgl_registrasi' => '2026-10-04 10:00:00',
            'no_rm' => '000000032',
            'nama_pasien' => 'Pasien 1 Poli',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);

        $res = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-01&tanggal_sampai=2026-10-15&mode=jarak');

        $res->assertStatus(200);
        $data = $res->json('data');

        $rms = collect($data)->pluck('no_rm')->toArray();
        $this->assertContains('000000030', $rms, 'Pasien 7 hari selisih kalender harus masuk saran');
        $this->assertNotContains('000000031', $rms, 'Pasien 8 hari selisih kalender tidak boleh masuk');
        $this->assertNotContains('000000032', $rms, 'Pasien dengan 1 poli saja tidak boleh masuk');

        $cluster = collect($data)->firstWhere('no_rm', '000000030');
        $this->assertEquals('jarak_7_hari', $cluster['jenis']);
        $this->assertCount(2, $cluster['kunjungan']);
        $this->assertNotNull($cluster['sub_kategori_saran']);
        $this->assertStringContainsString('Jarak', $cluster['sub_kategori_saran']['nama']);
    }

    public function test_saran_fragmentasi_exclusions_counted_correctly(): void
    {
        // 1. Visit with exclude_fragmentasi = true (Hemodialisa)
        $kExLayanan = Kunjungan::create([
            'id_kunjungan_simrs' => 301,
            'tgl_registrasi' => '2026-10-03 08:00:00',
            'no_rm' => '000000040',
            'nama_pasien' => 'Pasien Exclude',
            'jenis_layanan_id' => $this->poliHemodialisa->id, // exclude_fragmentasi = true
            'version' => 1,
        ]);

        // 2. Visit with sep_efektif = rawat_inap
        $kExRanap = Kunjungan::create([
            'id_kunjungan_simrs' => 302,
            'tgl_registrasi' => '2026-10-03 09:00:00',
            'no_rm' => '000000041',
            'nama_pasien' => 'Pasien Ranap',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'no_sep' => 'PASIENRAWATINAP888',
            'sep_jenis' => 'rawat_inap',
            'version' => 1,
        ]);

        // 3. Visit already grouped (kelompok_id != null)
        $kExGrouped1 = Kunjungan::create([
            'id_kunjungan_simrs' => 303,
            'tgl_registrasi' => '2026-10-03 10:00:00',
            'no_rm' => '000000042',
            'nama_pasien' => 'Pasien Grouped',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 500000,
            'version' => 1,
        ]);
        $kExGrouped2 = Kunjungan::create([
            'id_kunjungan_simrs' => 304,
            'tgl_registrasi' => '2026-10-03 11:00:00',
            'no_rm' => '000000042',
            'nama_pasien' => 'Pasien Grouped',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'tarif' => 300000,
            'version' => 1,
        ]);
        $this->actingAs($this->picUser)->postJson('/api/kelompok-tagihan', [
            'potensi_pending_id' => $this->kategoriBerulang->id,
            'kunjungan_utama_id' => $kExGrouped1->id,
            'kunjungan_ids' => [$kExGrouped1->id, $kExGrouped2->id],
        ])->assertStatus(201);

        // 4. Two visits sharing the same valid SEP -> merged to 1 unit, 1 counted in sep_sama
        $kSepSame1 = Kunjungan::create([
            'id_kunjungan_simrs' => 305,
            'tgl_registrasi' => '2026-10-04 08:00:00',
            'no_rm' => '000000043',
            'nama_pasien' => 'Pasien Same SEP',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'no_sep' => '0001R0010001V111111',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);
        $kSepSame2 = Kunjungan::create([
            'id_kunjungan_simrs' => 306,
            'tgl_registrasi' => '2026-10-04 09:00:00',
            'no_rm' => '000000043',
            'nama_pasien' => 'Pasien Same SEP',
            'jenis_layanan_id' => $this->poliBedah->id,
            'no_sep' => '0001R0010001V111111', // Same valid SEP!
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        $res = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-01&tanggal_sampai=2026-10-10');

        $res->assertStatus(200);
        $dikecualikan = $res->json('dikecualikan');

        $this->assertGreaterThanOrEqual(1, $dikecualikan['jenis_layanan']);
        $this->assertGreaterThanOrEqual(1, $dikecualikan['rawat_inap']);
        $this->assertGreaterThanOrEqual(2, $dikecualikan['sudah_tergabung']);
        $this->assertGreaterThanOrEqual(1, $dikecualikan['sep_sama']);
    }

    public function test_saran_fragmentasi_frequency_calendar_vs_rolling_30_and_kunjungan_ke_3_dst(): void
    {
        // Patient has 3 visits in calendar month October 2026
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 401,
            'tgl_registrasi' => '2026-10-02 08:00:00',
            'no_rm' => '000000050',
            'nama_pasien' => 'Pasien Frekuensi Bulanan',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 402,
            'tgl_registrasi' => '2026-10-10 09:00:00',
            'no_rm' => '000000050',
            'nama_pasien' => 'Pasien Frekuensi Bulanan',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        $k3 = Kunjungan::create([
            'id_kunjungan_simrs' => 403,
            'tgl_registrasi' => '2026-10-25 10:00:00',
            'no_rm' => '000000050',
            'nama_pasien' => 'Pasien Frekuensi Bulanan',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);

        // Config mode: 'kalender'
        Config::set('sigapp.fragmentasi_bulan_mode', 'kalender');
        $resKalender = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-01&tanggal_sampai=2026-10-31&mode=frekuensi');
        $resKalender->assertStatus(200);

        $dataK = $resKalender->json('data');
        $cluster = collect($dataK)->firstWhere('no_rm', '000000050');
        $this->assertNotNull($cluster);
        $this->assertEquals('frekuensi_bulanan', $cluster['jenis']);
        $this->assertCount(3, $cluster['kunjungan']);
        // Penanda kunjungan ke-3 dan seterusnya
        $this->assertEquals([$k3->id], $cluster['kunjungan_ke_3_dst']);

        // Test rolling_30 mode with dates spanning over two calendar months but <= 30 days
        Config::set('sigapp.fragmentasi_bulan_mode', 'rolling_30');
        $kCross1 = Kunjungan::create([
            'id_kunjungan_simrs' => 404,
            'tgl_registrasi' => '2026-10-20 08:00:00',
            'no_rm' => '000000051',
            'nama_pasien' => 'Pasien Rolling 30',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        $kCross2 = Kunjungan::create([
            'id_kunjungan_simrs' => 405,
            'tgl_registrasi' => '2026-11-02 08:00:00',
            'no_rm' => '000000051',
            'nama_pasien' => 'Pasien Rolling 30',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        $kCross3 = Kunjungan::create([
            'id_kunjungan_simrs' => 406,
            'tgl_registrasi' => '2026-11-15 08:00:00',
            'no_rm' => '000000051',
            'nama_pasien' => 'Pasien Rolling 30',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);

        $resRolling = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-15&tanggal_sampai=2026-11-20&mode=frekuensi');
        $resRolling->assertStatus(200);

        $clusterRolling = collect($resRolling->json('data'))->firstWhere('no_rm', '000000051');
        $this->assertNotNull($clusterRolling, 'Rolling 30 days should cluster visits spanning across months');
        $this->assertEquals([$kCross3->id], $clusterRolling['kunjungan_ke_3_dst']);
    }

    public function test_saran_fragmentasi_is_read_only_and_writes_nothing(): void
    {
        Kunjungan::create([
            'id_kunjungan_simrs' => 501,
            'tgl_registrasi' => '2026-10-01 08:00:00',
            'no_rm' => '000000060',
            'nama_pasien' => 'Pasien Read Only',
            'jenis_layanan_id' => $this->poliPenyakitDalam->id,
            'version' => 1,
        ]);
        Kunjungan::create([
            'id_kunjungan_simrs' => 502,
            'tgl_registrasi' => '2026-10-02 08:00:00',
            'no_rm' => '000000060',
            'nama_pasien' => 'Pasien Read Only',
            'jenis_layanan_id' => $this->poliBedah->id,
            'version' => 1,
        ]);

        $auditCountBefore = AuditLog::count();
        $groupCountBefore = KelompokTagihan::count();

        $res = $this->actingAs($this->picUser)->getJson('/api/saran-fragmentasi?tanggal_dari=2026-10-01&tanggal_sampai=2026-10-10');
        $res->assertStatus(200);

        $this->assertEquals($auditCountBefore, AuditLog::count());
        $this->assertEquals($groupCountBefore, KelompokTagihan::count());
    }
}
