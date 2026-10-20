<?php

namespace Tests\Feature;

use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\User;
use App\Support\DbExpr;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapB9PostgresTest extends TestCase
{
    use RefreshDatabase;

    protected User $picUser;
    protected JenisLayanan $jenisLayanan;
    protected PotensiPending $potensi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->picUser = User::where('role', 'pic')->first();
        $this->jenisLayanan = JenisLayanan::firstOrCreate(
            ['nama' => 'Poli Penyakit Dalam'],
            ['exclude_fragmentasi' => false, 'is_active' => true]
        );
        $this->potensi = PotensiPending::where('nama', 'Fragmentasi')->first();
    }

    public function test_db_expr_helper_outputs_correct_sql_per_driver(): void
    {
        $this->assertSame(
            "to_char(kunjungan.tgl_registrasi, 'YYYY-MM')",
            DbExpr::yearMonth('kunjungan.tgl_registrasi', 'pgsql')
        );

        $this->assertSame(
            "DATE_FORMAT(kunjungan.tgl_registrasi, '%Y-%m')",
            DbExpr::yearMonth('kunjungan.tgl_registrasi', 'mysql')
        );

        $this->assertSame(
            "DATE_FORMAT(kunjungan.tgl_registrasi, '%Y-%m')",
            DbExpr::yearMonth('kunjungan.tgl_registrasi', 'mariadb')
        );

        $this->assertSame(
            "strftime('%Y-%m', kunjungan.tgl_registrasi)",
            DbExpr::yearMonth('kunjungan.tgl_registrasi', 'sqlite')
        );
    }

    public function test_tren_dashboard_returns_200_and_expected_structure(): void
    {
        Kunjungan::create([
            'id_kunjungan_simrs' => 77101,
            'tgl_registrasi' => '2026-05-10 08:30:00',
            'no_rm' => '00000001',
            'nama_pasien' => 'Pasien Bulan Mei',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        Kunjungan::create([
            'id_kunjungan_simrs' => 77102,
            'tgl_registrasi' => '2026-06-15 09:00:00',
            'no_rm' => '00000002',
            'nama_pasien' => 'Pasien Bulan Juni 1',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        Kunjungan::create([
            'id_kunjungan_simrs' => 77103,
            'tgl_registrasi' => '2026-06-20 10:15:00',
            'no_rm' => '00000003',
            'nama_pasien' => 'Pasien Bulan Juni 2',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $this->potensi->id,
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        $response = $this->actingAs($this->picUser)->getJson('/api/dashboard/tren?dari=2026-05&sampai=2026-06');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'bulan',
                        'potensi_pending',
                        'jumlah',
                    ],
                ],
            ]);

        $data = $response->json('data');
        $this->assertNotEmpty($data);

        foreach ($data as $item) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}$/', $item['bulan']);
            $this->assertIsString($item['potensi_pending']);
            $this->assertIsInt($item['jumlah']);
        }

        // Pastikan ada record bulan 2026-05 (jumlah 1) dan 2026-06 (jumlah 2)
        $mei = collect($data)->firstWhere('bulan', '2026-05');
        $this->assertNotNull($mei);
        $this->assertEquals(1, $mei['jumlah']);

        $juni = collect($data)->firstWhere('bulan', '2026-06');
        $this->assertNotNull($juni);
        $this->assertEquals(2, $juni['jumlah']);
    }

    public function test_pencarian_q_case_insensitive_and_escapes_wildcards(): void
    {
        Kunjungan::create([
            'id_kunjungan_simrs' => 77201,
            'tgl_registrasi' => now(),
            'no_rm' => 'RM-A01',
            'nama_pasien' => 'AHMAD SULAIMAN',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        Kunjungan::create([
            'id_kunjungan_simrs' => 77202,
            'tgl_registrasi' => now(),
            'no_rm' => 'RM-B02',
            'nama_pasien' => 'Budi 100% Sehat',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        Kunjungan::create([
            'id_kunjungan_simrs' => 77203,
            'tgl_registrasi' => now(),
            'no_rm' => 'RM-C03',
            'nama_pasien' => 'Citra Dewi',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        // 1. Pencarian huruf kecil mencocokkan nama huruf besar di DB
        $res1 = $this->actingAs($this->picUser)->getJson('/api/kunjungan?q=ahmad');
        $res1->assertStatus(200);
        $this->assertCount(1, $res1->json('data'));
        $this->assertEquals('AHMAD SULAIMAN', $res1->json('data.0.nama_pasien'));

        // 2. Pencarian no_rm huruf kecil
        $res2 = $this->actingAs($this->picUser)->getJson('/api/kunjungan?q=rm-a01');
        $res2->assertStatus(200);
        $this->assertCount(1, $res2->json('data'));
        $this->assertEquals('AHMAD SULAIMAN', $res2->json('data.0.nama_pasien'));

        // 3. Pencarian karakter wildcard % tidak mencocokkan semua baris (hanya yang memuat literal %)
        $res3 = $this->actingAs($this->picUser)->getJson('/api/kunjungan?q=%');
        $res3->assertStatus(200);
        $this->assertCount(1, $res3->json('data'));
        $this->assertEquals('Budi 100% Sehat', $res3->json('data.0.nama_pasien'));

        // 4. Pencarian teks dengan tanda %
        $res4 = $this->actingAs($this->picUser)->getJson('/api/kunjungan?q=100%');
        $res4->assertStatus(200);
        $this->assertCount(1, $res4->json('data'));
        $this->assertEquals('Budi 100% Sehat', $res4->json('data.0.nama_pasien'));

        // 5. Pencarian karakter wildcard _ tidak mencocokkan sembarang satu karakter
        $res5 = $this->actingAs($this->picUser)->getJson('/api/kunjungan?q=_');
        $res5->assertStatus(200);
        $this->assertCount(0, $res5->json('data'));
    }
}
