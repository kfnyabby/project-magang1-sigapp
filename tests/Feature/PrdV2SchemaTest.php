<?php

namespace Tests\Feature;

use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\SubKategori;
use App\Models\User;
use App\Support\SepClassifier;
use Database\Seeders\SigappSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrdV2SchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);
    }

    public function test_seeder_produces_correct_prioritas_and_sub_kategori(): void
    {
        $expected = [
            'Pre Operasi' => ['prioritas' => 1, 'ada_gabung' => true, 'strategi' => 'latest_tindakan'],
            'Pre Kemoterapi' => ['prioritas' => 1, 'ada_gabung' => true, 'strategi' => 'latest_tindakan'],
            'Laporan Tindakan' => ['prioritas' => 2, 'ada_gabung' => false, 'strategi' => null],
            'Fragmentasi' => ['prioritas' => 3, 'ada_gabung' => true, 'strategi' => 'highest_tarif'],
            'Kunjungan Berulang' => ['prioritas' => 4, 'ada_gabung' => true, 'strategi' => 'first_or_highest_tarif'],
            'Penunjang Tidak Lengkap' => ['prioritas' => 5, 'ada_gabung' => false, 'strategi' => null],
            'Maladministrasi' => ['prioritas' => 6, 'ada_gabung' => false, 'strategi' => null],
        ];

        foreach ($expected as $nama => $data) {
            $potensi = PotensiPending::where('nama', $nama)->first();
            $this->assertNotNull($potensi, "Potensi pending '{$nama}' harus ada");
            $this->assertSame($data['prioritas'], $potensi->prioritas);
            $this->assertSame($data['ada_gabung'], (bool) $potensi->ada_gabung);
            $this->assertSame($data['strategi'], $potensi->strategi_gabung);
        }

        $fragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $subs = $fragmentasi->subKategori()->pluck('nama')->toArray();
        $this->assertContains('Jarak kunjungan <= 7 hari', $subs);
        $this->assertContains('Penyakit akut (kunjungan ke-3 dalam sebulan)', $subs);
    }

    public function test_sub_kategori_unique_constraint(): void
    {
        $fragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();

        $this->expectException(QueryException::class);
        SubKategori::create([
            'potensi_pending_id' => $fragmentasi->id,
            'nama' => 'Jarak kunjungan <= 7 hari', // already seeded
            'is_active' => true,
        ]);
    }

    public function test_kunjungan_sub_kategori_relationship(): void
    {
        $jenisLayanan = JenisLayanan::create(['nama' => 'Poli Penyakit Dalam', 'exclude_fragmentasi' => false, 'is_active' => true]);
        $fragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $sub = $fragmentasi->subKategori()->first();

        $kunjungan = Kunjungan::create([
            'id_kunjungan_simrs' => 'KUNJ-SUB-01',
            'tgl_registrasi' => now(),
            'no_rm' => 'RM-001',
            'nama_pasien' => 'Pasien Uji',
            'jenis_layanan_id' => $jenisLayanan->id,
            'potensi_pending_id' => $fragmentasi->id,
            'sub_kategori_id' => $sub->id,
            'sep_jenis' => SepClassifier::JENIS_VALID,
            'sep_valid' => true,
            'version' => 1,
        ]);

        $this->assertInstanceOf(SubKategori::class, $kunjungan->subKategori);
        $this->assertSame($sub->id, $kunjungan->subKategori->id);
    }

    public function test_sep_override_dan_sep_efektif_accessor_dan_scope(): void
    {
        $jenisLayanan = JenisLayanan::create(['nama' => 'Poli Umum', 'exclude_fragmentasi' => false, 'is_active' => true]);
        $pic = User::where('username', 'rima')->first();

        // 1. Tanpa override (sep_jenis = tidak_valid)
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 'TEST-001',
            'tgl_registrasi' => now(),
            'no_rm' => 'RM001',
            'nama_pasien' => 'Pasien 1',
            'jenis_layanan_id' => $jenisLayanan->id,
            'sep_jenis' => SepClassifier::JENIS_TIDAK_VALID,
            'sep_valid' => false,
            'version' => 1,
        ]);
        $this->assertSame('tidak_valid', $k1->sep_efektif);

        // 2. Override valid_manual
        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 'TEST-002',
            'tgl_registrasi' => now(),
            'no_rm' => 'RM002',
            'nama_pasien' => 'Pasien 2',
            'jenis_layanan_id' => $jenisLayanan->id,
            'sep_jenis' => SepClassifier::JENIS_TIDAK_VALID,
            'sep_valid' => false,
            'sep_override_status' => 'valid_manual',
            'sep_override_alasan' => 'Dikonfirmasi BPJS manual via VClaim',
            'sep_override_oleh' => $pic->id,
            'sep_override_pada' => now(),
            'version' => 1,
        ]);
        $this->assertSame('valid', $k2->sep_efektif);
        $this->assertSame($pic->id, $k2->sepOverrideOleh->id);

        // 3. Override rawat_inap_dikecualikan
        $k3 = Kunjungan::create([
            'id_kunjungan_simrs' => 'TEST-003',
            'tgl_registrasi' => now(),
            'no_rm' => 'RM003',
            'nama_pasien' => 'Pasien 3',
            'jenis_layanan_id' => $jenisLayanan->id,
            'sep_jenis' => SepClassifier::JENIS_TIDAK_VALID,
            'sep_valid' => false,
            'sep_override_status' => 'rawat_inap_dikecualikan',
            'sep_override_alasan' => 'Pasien rawat inap tercatat salah ruangan',
            'sep_override_oleh' => $pic->id,
            'sep_override_pada' => now(),
            'version' => 1,
        ]);
        $this->assertSame('rawat_inap', $k3->sep_efektif);

        // Query scope testing
        $validList = Kunjungan::whereSepEfektif('valid')->pluck('id_kunjungan_simrs')->toArray();
        $this->assertContains('TEST-002', $validList);
        $this->assertNotContains('TEST-001', $validList);
        $this->assertNotContains('TEST-003', $validList);

        $rawatInapList = Kunjungan::whereSepEfektif('rawat_inap')->pluck('id_kunjungan_simrs')->toArray();
        $this->assertContains('TEST-003', $rawatInapList);

        $tidakValidList = Kunjungan::whereSepEfektif('tidak_valid')->pluck('id_kunjungan_simrs')->toArray();
        $this->assertContains('TEST-001', $tidakValidList);
    }

    public function test_kelompok_tagihan_alasan_pemilihan_utama(): void
    {
        $potensi = PotensiPending::where('nama', 'Fragmentasi')->first();

        $kelompok = KelompokTagihan::create([
            'potensi_pending_id' => $potensi->id,
            'alasan_pemilihan_utama' => 'Dipilih karena tarif klaim tertinggi sesuai aturan fragmentasi',
        ]);

        $this->assertSame('Dipilih karena tarif klaim tertinggi sesuai aturan fragmentasi', $kelompok->alasan_pemilihan_utama);
    }

    public function test_migration_backfill_classifier_accuracy(): void
    {
        $samples = [
            '0205R0121026V000561' => ['expected_jenis' => 'valid', 'expected_valid' => true],
            'PASIENRAWATINAPRPS' => ['expected_jenis' => 'rawat_inap', 'expected_valid' => false],
            'pasienrawatinappav1' => ['expected_jenis' => 'rawat_inap', 'expected_valid' => false],
            'kemoRBA2' => ['expected_jenis' => 'tidak_valid', 'expected_valid' => false],
            null => ['expected_jenis' => 'tidak_valid', 'expected_valid' => false],
        ];

        foreach ($samples as $noSep => $exp) {
            $jenis = SepClassifier::classify($noSep);
            $isValid = ($jenis === SepClassifier::JENIS_VALID);
            $this->assertSame($exp['expected_jenis'], $jenis);
            $this->assertSame($exp['expected_valid'], $isValid);
        }
    }
}
