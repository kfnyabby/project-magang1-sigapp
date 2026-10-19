<?php

namespace Tests\Feature;

use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKendala;
use App\Models\StatusKlaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TahapB0Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $picUser;
    protected User $inactiveUser;
    protected JenisLayanan $jenisLayanan;
    protected PotensiPending $potensi;
    protected StatusKendala $statusKendala;
    protected StatusKlaim $statusKlaim;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->adminUser = User::where('role', 'admin_pic')->first();

        $this->picUser = User::create([
            'name' => 'Rima PIC',
            'username' => 'rima_pic',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'is_active' => true,
        ]);

        $this->inactiveUser = User::create([
            'name' => 'User Nonaktif',
            'username' => 'user_nonaktif',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'is_active' => false,
        ]);

        $this->jenisLayanan = JenisLayanan::firstOrCreate(
            ['nama' => 'Poli Penyakit Dalam'],
            ['is_active' => true, 'exclude_fragmentasi' => false, 'is_kemo' => false]
        );

        $this->potensi = PotensiPending::where('nama', 'Kunjungan Berulang')->first()
            ?? PotensiPending::first();

        $this->statusKendala = StatusKendala::first();
        $this->statusKlaim = StatusKlaim::where('kode', '!=', 'digabung')->first()
            ?? StatusKlaim::first();
    }

    /**
     * 1. GET /api/users/options: hanya user aktif, bisa diakses PIC biasa,
     * response {"data":[{"id":...,"name":"..."}]}, tidak bentrok dengan users/{id}.
     */
    public function test_user_options_only_active_and_accessible_by_regular_pic(): void
    {
        // Akses oleh PIC biasa (bukan admin) -> harus 200
        $response = $this->actingAs($this->picUser)->getJson('/api/users/options');
        $response->assertStatus(200);

        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'name'],
            ],
        ]);

        $data = $response->json('data');
        $this->assertNotEmpty($data);

        // Hanya kolom id dan name
        $first = $data[0];
        $this->assertArrayHasKey('id', $first);
        $this->assertArrayHasKey('name', $first);
        $this->assertArrayNotHasKey('password', $first);
        $this->assertArrayNotHasKey('username', $first);
        $this->assertArrayNotHasKey('role', $first);

        // User aktif ada di daftar
        $ids = collect($data)->pluck('id')->all();
        $this->assertContains($this->adminUser->id, $ids);
        $this->assertContains($this->picUser->id, $ids);

        // User nonaktif TIDAK boleh ada di daftar
        $this->assertNotContains($this->inactiveUser->id, $ids);
    }

    public function test_user_options_unauthenticated_or_inactive(): void
    {
        // Guest tanpa auth -> 401
        $guestResp = $this->getJson('/api/users/options');
        $guestResp->assertStatus(401);

        // User nonaktif login -> 403
        $inactiveResp = $this->actingAs($this->inactiveUser)->getJson('/api/users/options');
        $inactiveResp->assertStatus(403);
    }

    /**
     * 2. Filter peran_gabung (utama|digabung) dan kelompok_id pada GET /api/kunjungan dan export.
     */
    public function test_filter_peran_gabung_dan_kelompok_id(): void
    {
        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();

        // Buat kelompok tagihan dengan 2 kunjungan (utama dan digabung)
        $kUtama = Kunjungan::create([
            'id_kunjungan_simrs' => 8001,
            'tgl_registrasi' => now()->subDays(2),
            'no_rm' => '000000088',
            'nama_pasien' => 'Pasien Gabung A',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'status_kendala_id' => $this->statusKendala->id,
            'status_klaim_id' => $this->statusKlaim->id,
            'pic_id' => $this->picUser->id,
            'no_sep' => '0205R0121026V000801',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'peran_gabung' => 'utama',
            'version' => 1,
        ]);

        $kDigabung = Kunjungan::create([
            'id_kunjungan_simrs' => 8002,
            'tgl_registrasi' => now()->subDays(1),
            'no_rm' => '000000088',
            'nama_pasien' => 'Pasien Gabung A',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'status_kendala_id' => $this->statusKendala->id,
            'status_klaim_id' => $statusDigabung->id,
            'pic_id' => $this->picUser->id,
            'no_sep' => '0205R0121026V000802',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'peran_gabung' => 'digabung',
            'version' => 1,
        ]);

        $kelompok = KelompokTagihan::create([
            'potensi_pending_id' => $this->potensi->id,
            'kunjungan_utama_id' => $kUtama->id,
            'alasan_pemilihan_utama' => 'Kunjungan pertama berobat',
            'catatan' => 'Kelompok uji peran',
            'dibuat_oleh_id' => $this->picUser->id,
        ]);

        $kUtama->update(['kelompok_id' => $kelompok->id]);
        $kDigabung->update(['kelompok_id' => $kelompok->id]);

        // Buat kunjungan terpisah tanpa kelompok
        $kLepas = Kunjungan::create([
            'id_kunjungan_simrs' => 8003,
            'tgl_registrasi' => now(),
            'no_rm' => '000000099',
            'nama_pasien' => 'Pasien Mandiri',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'status_kendala_id' => $this->statusKendala->id,
            'status_klaim_id' => $this->statusKlaim->id,
            'pic_id' => $this->picUser->id,
            'no_sep' => '0205R0121026V000803',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'peran_gabung' => null,
            'kelompok_id' => null,
            'version' => 1,
        ]);

        // Filter peran_gabung = utama
        $respUtama = $this->actingAs($this->picUser)->getJson('/api/kunjungan?peran_gabung=utama');
        $respUtama->assertStatus(200);
        $idsUtama = collect($respUtama->json('data'))->pluck('id')->all();
        $this->assertContains($kUtama->id, $idsUtama);
        $this->assertNotContains($kDigabung->id, $idsUtama);
        $this->assertNotContains($kLepas->id, $idsUtama);

        // Filter peran_gabung = digabung
        $respDigabung = $this->actingAs($this->picUser)->getJson('/api/kunjungan?peran_gabung=digabung');
        $respDigabung->assertStatus(200);
        $idsDigabung = collect($respDigabung->json('data'))->pluck('id')->all();
        $this->assertContains($kDigabung->id, $idsDigabung);
        $this->assertNotContains($kUtama->id, $idsDigabung);
        $this->assertNotContains($kLepas->id, $idsDigabung);

        // Filter kelompok_id
        $respKelompok = $this->actingAs($this->picUser)->getJson("/api/kunjungan?kelompok_id={$kelompok->id}");
        $respKelompok->assertStatus(200);
        $idsKelompok = collect($respKelompok->json('data'))->pluck('id')->all();
        $this->assertContains($kUtama->id, $idsKelompok);
        $this->assertContains($kDigabung->id, $idsKelompok);
        $this->assertNotContains($kLepas->id, $idsKelompok);

        // Verifikasi bahwa Export juga menerima filter peran_gabung dan kelompok_id tanpa error
        $exportResp = $this->actingAs($this->picUser)->getJson("/api/export/kunjungan?kelompok_id={$kelompok->id}&peran_gabung=digabung");
        $exportResp->assertStatus(200);
    }

    /**
     * 3. KunjunganResource untuk detail (GET /api/kunjungan/{id}) menyertakan ringkasan kelompok
     * bila kelompok_id terisi, dan null bila tidak tergabung.
     */
    public function test_detail_memuat_ringkasan_kelompok(): void
    {
        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();

        // Kunjungan dalam kelompok
        $kUtama = Kunjungan::create([
            'id_kunjungan_simrs' => 8101,
            'tgl_registrasi' => now()->subDays(1),
            'no_rm' => '000000077',
            'nama_pasien' => 'Pasien Detail Kelompok',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'status_kendala_id' => $this->statusKendala->id,
            'status_klaim_id' => $this->statusKlaim->id,
            'pic_id' => $this->picUser->id,
            'no_sep' => '0205R0121026V000811',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'peran_gabung' => 'utama',
            'version' => 1,
        ]);

        $kelompok = KelompokTagihan::create([
            'potensi_pending_id' => $this->potensi->id,
            'kunjungan_utama_id' => $kUtama->id,
            'alasan_pemilihan_utama' => 'Tarif tertinggi sesuai kriteria',
            'catatan' => 'Uji ringkasan kelompok',
            'dibuat_oleh_id' => $this->picUser->id,
        ]);

        $kUtama->update(['kelompok_id' => $kelompok->id]);

        // Kunjungan lepas tanpa kelompok
        $kLepas = Kunjungan::create([
            'id_kunjungan_simrs' => 8102,
            'tgl_registrasi' => now(),
            'no_rm' => '000000078',
            'nama_pasien' => 'Pasien Tanpa Kelompok',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'status_kendala_id' => $this->statusKendala->id,
            'status_klaim_id' => $this->statusKlaim->id,
            'pic_id' => $this->picUser->id,
            'no_sep' => '0205R0121026V000812',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'peran_gabung' => null,
            'kelompok_id' => null,
            'version' => 1,
        ]);

        // Detail kunjungan tergabung
        $respDetailTergabung = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$kUtama->id}");
        $respDetailTergabung->assertStatus(200);

        $kelompokData = $respDetailTergabung->json('kelompok');
        $this->assertNotNull($kelompokData);
        $this->assertSame($kelompok->id, $kelompokData['id']);
        $this->assertSame($this->potensi->id, $kelompokData['potensi_pending']['id']);
        $this->assertSame($this->potensi->nama, $kelompokData['potensi_pending']['nama']);
        $this->assertSame($this->potensi->strategi_gabung, $kelompokData['strategi_gabung']);
        $this->assertSame($kUtama->id, $kelompokData['kunjungan_utama_id']);
        $this->assertSame('Tarif tertinggi sesuai kriteria', $kelompokData['alasan_pemilihan_utama']);

        // Detail kunjungan lepas -> kelompok harus null
        $respDetailLepas = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$kLepas->id}");
        $respDetailLepas->assertStatus(200);
        $this->assertNull($respDetailLepas->json('kelompok'));
    }

    /**
     * 4. Tanpa N+1 pada index: index boleh tidak memuat ringkasan kelompok dan jumlah kueri konstan.
     */
    public function test_no_n_plus_one_on_index_with_groups(): void
    {
        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();

        // Buat 10 kunjungan, 6 di antaranya tergabung dalam 3 kelompok berbeda
        for ($g = 1; $g <= 3; $g++) {
            $u = Kunjungan::create([
                'id_kunjungan_simrs' => 8200 + ($g * 2),
                'tgl_registrasi' => now()->subDays($g),
                'no_rm' => sprintf('0000000%02d', 30 + $g),
                'nama_pasien' => "Pasien N1 Group {$g} Utama",
                'jenis_layanan_id' => $this->jenisLayanan->id,
                'potensi_pending_id' => $this->potensi->id,
                'status_kendala_id' => $this->statusKendala->id,
                'status_klaim_id' => $this->statusKlaim->id,
                'pic_id' => $this->picUser->id,
                'no_sep' => sprintf('0205R0121026V000%03d', 820 + $g),
                'sep_jenis' => 'valid',
                'sep_valid' => true,
                'peran_gabung' => 'utama',
                'version' => 1,
            ]);

            $d = Kunjungan::create([
                'id_kunjungan_simrs' => 8200 + ($g * 2) + 1,
                'tgl_registrasi' => now()->subDays($g),
                'no_rm' => sprintf('0000000%02d', 30 + $g),
                'nama_pasien' => "Pasien N1 Group {$g} Digabung",
                'jenis_layanan_id' => $this->jenisLayanan->id,
                'potensi_pending_id' => $this->potensi->id,
                'status_kendala_id' => $this->statusKendala->id,
                'status_klaim_id' => $statusDigabung->id,
                'pic_id' => $this->picUser->id,
                'no_sep' => sprintf('0205R0121026V000%03d', 830 + $g),
                'sep_jenis' => 'valid',
                'sep_valid' => true,
                'peran_gabung' => 'digabung',
                'version' => 1,
            ]);

            $grp = KelompokTagihan::create([
                'potensi_pending_id' => $this->potensi->id,
                'kunjungan_utama_id' => $u->id,
                'alasan_pemilihan_utama' => "Alasan kelompok {$g}",
                'catatan' => 'Uji N+1',
                'dibuat_oleh_id' => $this->picUser->id,
            ]);

            $u->update(['kelompok_id' => $grp->id]);
            $d->update(['kelompok_id' => $grp->id]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->picUser)->getJson('/api/kunjungan?per_page=15');
        $response->assertStatus(200);

        $queries = DB::getQueryLog();
        $queryCount = count($queries);

        // Kueri harus tetap konstan (<= 10 kueri) meskipun banyak kunjungan memiliki kelompok_id
        $this->assertLessThanOrEqual(10, $queryCount, "Query count {$queryCount} mengindikasikan kemungkinan masalah N+1 pada index.");

        // Item pada index tidak perlu memuat ringkasan kelompok
        $firstItem = $response->json('data.0');
        $this->assertNotNull($firstItem);
        $this->assertArrayNotHasKey('kelompok', $firstItem);
    }
}
