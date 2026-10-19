<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKendala;
use App\Models\StatusKlaim;
use App\Models\SubKategori;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KunjunganV2Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected JenisLayanan $jenisLayanan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();

        $this->jenisLayanan = JenisLayanan::firstOrCreate(
            ['nama' => 'Poli Penyakit Dalam'],
            ['exclude_fragmentasi' => false, 'is_active' => true]
        );
    }

    public function test_filter_sep_jenis_respects_override(): void
    {
        // 1. Rawat Inap normal (no override) -> sep_efektif: rawat_inap
        $k1 = Kunjungan::create([
            'id_kunjungan_simrs' => 1001,
            'tgl_registrasi' => now(),
            'no_rm' => '000000001',
            'nama_pasien' => 'Pasien 1',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => 'PASIENRAWATINAPRPS',
            'sep_jenis' => 'rawat_inap',
            'sep_valid' => false,
            'version' => 1,
        ]);

        // 2. Rawat Inap with override 'valid_manual' -> sep_efektif: valid
        $k2 = Kunjungan::create([
            'id_kunjungan_simrs' => 1002,
            'tgl_registrasi' => now(),
            'no_rm' => '000000002',
            'nama_pasien' => 'Pasien 2',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => 'PASIENRAWATINAPPAV1',
            'sep_jenis' => 'rawat_inap',
            'sep_valid' => false,
            'sep_override_status' => 'valid_manual',
            'sep_override_alasan' => 'Sudah diverifikasi berkas rawat jalan',
            'sep_override_oleh' => $this->picUser->id,
            'sep_override_pada' => now(),
            'version' => 1,
        ]);

        // 3. Tidak Valid with override 'rawat_inap_dikecualikan' -> sep_efektif: rawat_inap
        $k3 = Kunjungan::create([
            'id_kunjungan_simrs' => 1003,
            'tgl_registrasi' => now(),
            'no_rm' => '000000003',
            'nama_pasien' => 'Pasien 3',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => 'kemoRBA2',
            'sep_jenis' => 'tidak_valid',
            'sep_valid' => false,
            'sep_override_status' => 'rawat_inap_dikecualikan',
            'sep_override_alasan' => 'Pasien rawat inap tertulis kemo',
            'sep_override_oleh' => $this->picUser->id,
            'sep_override_pada' => now(),
            'version' => 1,
        ]);

        // 4. Valid normal -> sep_efektif: valid
        $k4 = Kunjungan::create([
            'id_kunjungan_simrs' => 1004,
            'tgl_registrasi' => now(),
            'no_rm' => '000000004',
            'nama_pasien' => 'Pasien 4',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => '0205R0121026V000001',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        // Filter sep_jenis = valid -> harus mengembalikan K4 dan K2 (override)
        $respValid = $this->actingAs($this->picUser)->getJson('/api/kunjungan?sep_jenis=valid');
        $respValid->assertStatus(200);
        $validSimrsIds = collect($respValid->json('data'))->pluck('id_kunjungan_simrs')->toArray();
        $this->assertContains(1004, $validSimrsIds);
        $this->assertContains(1002, $validSimrsIds);
        $this->assertNotContains(1001, $validSimrsIds);
        $this->assertNotContains(1003, $validSimrsIds);

        // Filter sep_jenis = rawat_inap -> harus mengembalikan K1 dan K3 (override)
        $respRi = $this->actingAs($this->picUser)->getJson('/api/kunjungan?sep_jenis=rawat_inap');
        $respRi->assertStatus(200);
        $riSimrsIds = collect($respRi->json('data'))->pluck('id_kunjungan_simrs')->toArray();
        $this->assertContains(1001, $riSimrsIds);
        $this->assertContains(1003, $riSimrsIds);
        $this->assertNotContains(1002, $riSimrsIds);
        $this->assertNotContains(1004, $riSimrsIds);
    }

    public function test_sep_bersama_calculation_and_ignores_non_valid(): void
    {
        // 2 kunjungan dengan SEP valid yang sama (sep_bersama = 2)
        $a1 = Kunjungan::create([
            'id_kunjungan_simrs' => 2001,
            'tgl_registrasi' => now(),
            'no_rm' => '000000010',
            'nama_pasien' => 'Pasien A',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => '0205R0121026V000099',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);
        $a2 = Kunjungan::create([
            'id_kunjungan_simrs' => 2002,
            'tgl_registrasi' => now(),
            'no_rm' => '000000010',
            'nama_pasien' => 'Pasien A',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => '0205R0121026V000099',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        // 1 kunjungan dengan SEP valid unik (sep_bersama = 1)
        $c1 = Kunjungan::create([
            'id_kunjungan_simrs' => 2003,
            'tgl_registrasi' => now(),
            'no_rm' => '000000011',
            'nama_pasien' => 'Pasien C',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => '0205R0121026V000088',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        // 2 kunjungan dengan SEP non-valid yang sama (sep_bersama HARUS tetap 1, tidak dihitung bersama)
        $b1 = Kunjungan::create([
            'id_kunjungan_simrs' => 2004,
            'tgl_registrasi' => now(),
            'no_rm' => '000000012',
            'nama_pasien' => 'Pasien B',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => 'PASIENRAWATINAPDUPLICATE',
            'sep_jenis' => 'rawat_inap',
            'sep_valid' => false,
            'version' => 1,
        ]);
        $b2 = Kunjungan::create([
            'id_kunjungan_simrs' => 2005,
            'tgl_registrasi' => now(),
            'no_rm' => '000000012',
            'nama_pasien' => 'Pasien B',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => 'PASIENRAWATINAPDUPLICATE',
            'sep_jenis' => 'rawat_inap',
            'sep_valid' => false,
            'version' => 1,
        ]);

        // Verifikasi detail A1: sep_bersama.jumlah_kunjungan = 2
        $respA1 = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$a1->id}");
        $respA1->assertStatus(200);
        $this->assertSame(2, $respA1->json('sep_bersama.jumlah_kunjungan'));

        // Verifikasi detail C1: sep_bersama.jumlah_kunjungan = 1
        $respC1 = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$c1->id}");
        $respC1->assertStatus(200);
        $this->assertSame(1, $respC1->json('sep_bersama.jumlah_kunjungan'));

        // Verifikasi detail B1 (non-valid): sep_bersama.jumlah_kunjungan = 1
        $respB1 = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$b1->id}");
        $respB1->assertStatus(200);
        $this->assertSame(1, $respB1->json('sep_bersama.jumlah_kunjungan'));

        // Filter sep_bersama = true
        $respFilterTrue = $this->actingAs($this->picUser)->getJson('/api/kunjungan?sep_bersama=true');
        $respFilterTrue->assertStatus(200);
        $idsTrue = collect($respFilterTrue->json('data'))->pluck('id_kunjungan_simrs')->toArray();
        $this->assertContains(2001, $idsTrue);
        $this->assertContains(2002, $idsTrue);
        $this->assertNotContains(2003, $idsTrue);
        $this->assertNotContains(2004, $idsTrue);
        $this->assertNotContains(2005, $idsTrue);

        // Filter sep_bersama = false
        $respFilterFalse = $this->actingAs($this->picUser)->getJson('/api/kunjungan?sep_bersama=false');
        $respFilterFalse->assertStatus(200);
        $idsFalse = collect($respFilterFalse->json('data'))->pluck('id_kunjungan_simrs')->toArray();
        $this->assertContains(2003, $idsFalse);
        $this->assertContains(2004, $idsFalse);
        $this->assertContains(2005, $idsFalse);
        $this->assertNotContains(2001, $idsFalse);
        $this->assertNotContains(2002, $idsFalse);
    }

    public function test_patch_sub_kategori_validation_and_category_change_clearing(): void
    {
        $fragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $preOp = PotensiPending::where('nama', 'Pre Operasi')->first();
        $subFrag = SubKategori::where('potensi_pending_id', $fragmentasi->id)->first();

        // 1. Kunjungan dengan kategori Pre Operasi
        $k = Kunjungan::create([
            'id_kunjungan_simrs' => 3001,
            'tgl_registrasi' => now(),
            'no_rm' => '000000020',
            'nama_pasien' => 'Pasien SubTest',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'potensi_pending_id' => $preOp->id,
            'version' => 1,
        ]);

        // Coba pasang sub-kategori milik Fragmentasi ke Pre Operasi -> 422
        $respMismatch = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$k->id}", [
            'sub_kategori_id' => $subFrag->id,
            'version' => 1,
        ]);
        $respMismatch->assertStatus(422)
            ->assertJson([
                'errors' => [
                    'sub_kategori_id' => ['Sub-kategori bukan milik kategori yang dipilih.'],
                ],
            ]);

        // Update kategori ke Fragmentasi bersama sub_kategori_id miliknya -> 200
        $respOk = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$k->id}", [
            'potensi_pending_id' => $fragmentasi->id,
            'sub_kategori_id' => $subFrag->id,
            'version' => 1,
        ]);
        $respOk->assertStatus(200);
        $this->assertSame($subFrag->id, $respOk->json('sub_kategori.id'));
        $this->assertSame(2, $respOk->json('version'));

        // Ubah potensi_pending ke Pre Operasi TANPA mengirim sub_kategori_id -> sub_kategori dikosongkan
        $respClear = $this->actingAs($this->picUser)->patchJson("/api/kunjungan/{$k->id}", [
            'potensi_pending_id' => $preOp->id,
            'version' => 2,
        ]);
        $respClear->assertStatus(200);
        $this->assertNull($respClear->json('sub_kategori'));

        $k->refresh();
        $this->assertNull($k->sub_kategori_id);
        $this->assertSame($preOp->id, $k->potensi_pending_id);
    }

    public function test_sep_override_validations_locking_and_audit(): void
    {
        // 1. Kunjungan dengan SEP valid -> tidak boleh di-override (422)
        $kValid = Kunjungan::create([
            'id_kunjungan_simrs' => 4001,
            'tgl_registrasi' => now(),
            'no_rm' => '000000030',
            'nama_pasien' => 'Pasien Valid',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => '0205R0121026V000001',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        $respValidOverride = $this->actingAs($this->picUser)->postJson("/api/kunjungan/{$kValid->id}/sep-override", [
            'status' => 'valid_manual',
            'alasan' => 'Mencoba override SEP valid',
            'version' => 1,
        ]);
        $respValidOverride->assertStatus(422)
            ->assertJsonValidationErrors(['sep_jenis']);

        // 2. Kunjungan dengan SEP tidak valid
        $kInvalid = Kunjungan::create([
            'id_kunjungan_simrs' => 4002,
            'tgl_registrasi' => now(),
            'no_rm' => '000000031',
            'nama_pasien' => 'Pasien Invalid',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'no_sep' => 'kemoRBA2',
            'sep_jenis' => 'tidak_valid',
            'sep_valid' => false,
            'version' => 1,
        ]);

        // Alasan kosong atau < 5 karakter -> 422
        $respShortAlasan = $this->actingAs($this->picUser)->postJson("/api/kunjungan/{$kInvalid->id}/sep-override", [
            'status' => 'valid_manual',
            'alasan' => 'oke',
            'version' => 1,
        ]);
        $respShortAlasan->assertStatus(422)->assertJsonValidationErrors(['alasan']);

        // Version salah -> 409
        $respConflict = $this->actingAs($this->picUser)->postJson("/api/kunjungan/{$kInvalid->id}/sep-override", [
            'status' => 'valid_manual',
            'alasan' => 'Dikonfirmasi melalui sistem V-Claim secara manual',
            'version' => 999,
        ]);
        $respConflict->assertStatus(409);

        // Override sukses -> 200
        $respOk = $this->actingAs($this->picUser)->postJson("/api/kunjungan/{$kInvalid->id}/sep-override", [
            'status' => 'valid_manual',
            'alasan' => 'Dikonfirmasi melalui sistem V-Claim secara manual',
            'version' => 1,
        ]);
        $respOk->assertStatus(200)
            ->assertJson([
                'id' => $kInvalid->id,
                'sep_jenis' => 'tidak_valid',
                'sep_override' => [
                    'status' => 'valid_manual',
                    'alasan' => 'Dikonfirmasi melalui sistem V-Claim secara manual',
                    'oleh' => 'Rima',
                ],
                'version' => 2,
            ]);

        // Verifikasi nilai sistem sep_jenis dan sep_valid TIDAK diubah
        $kInvalid->refresh();
        $this->assertSame('tidak_valid', $kInvalid->sep_jenis);
        $this->assertFalse((bool) $kInvalid->sep_valid);
        $this->assertSame('valid', $kInvalid->sep_efektif);
        $this->assertSame(2, $kInvalid->version);

        // Verifikasi audit_log
        $auditOverride = AuditLog::where('entitas', 'kunjungan')
            ->where('entitas_id', $kInvalid->id)
            ->where('aksi', 'sep_override')
            ->latest('id')
            ->first();
        $this->assertNotNull($auditOverride);
        $this->assertSame('valid_manual', $auditOverride->nilai_baru['sep_override_status']);

        // 3. Batalkan override (DELETE)
        $respDelete = $this->actingAs($this->picUser)->deleteJson("/api/kunjungan/{$kInvalid->id}/sep-override", [
            'version' => 2,
        ]);
        $respDelete->assertStatus(200)
            ->assertJson([
                'id' => $kInvalid->id,
                'sep_override' => null,
            ]);

        $kInvalid->refresh();
        $this->assertNull($kInvalid->sep_override_status);
        $this->assertSame(3, $kInvalid->version);
    }

    public function test_no_n_plus_one_on_index(): void
    {
        $statusKendala = StatusKendala::first();
        $statusKlaim = StatusKlaim::first();
        $potensi = PotensiPending::where('nama', 'Fragmentasi')->first();
        $sub = SubKategori::where('potensi_pending_id', $potensi->id)->first();

        // Buat 15 kunjungan sintetis
        for ($i = 1; $i <= 15; $i++) {
            Kunjungan::create([
                'id_kunjungan_simrs' => 5000 + $i,
                'tgl_registrasi' => now()->subDays($i),
                'no_rm' => sprintf('0000000%02d', $i),
                'nama_pasien' => "Pasien N1 #{$i}",
                'jenis_layanan_id' => $this->jenisLayanan->id,
                'potensi_pending_id' => $potensi->id,
                'sub_kategori_id' => $sub->id,
                'status_kendala_id' => $statusKendala->id,
                'status_klaim_id' => $statusKlaim->id,
                'pic_id' => $this->picUser->id,
                'no_sep' => $i % 2 === 0 ? '0205R0121026V000777' : sprintf('0205R0121026V000%03d', $i),
                'sep_jenis' => 'valid',
                'sep_valid' => true,
                'version' => 1,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->picUser)->getJson('/api/kunjungan?per_page=15');
        $response->assertStatus(200);

        $queries = DB::getQueryLog();
        $queryCount = count($queries);

        // Harus konstan (count pagination + data with subquery + eager loading relations: jenisLayanan, potensi, subKategori, statusKendala, statusKlaim, pic, sepOverrideOleh)
        // Maksimal sekitar 9-10 query untuk 15 record (BUKAN 15+ query).
        $this->assertLessThanOrEqual(10, $queryCount, "Query count {$queryCount} mengindikasikan kemungkinan masalah N+1.");
    }
}
