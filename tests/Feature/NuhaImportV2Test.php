<?php

namespace Tests\Feature;

use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Fixtures\NuhaFixture;
use Tests\TestCase;

class NuhaImportV2Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('username', 'admin')->first();
        $this->picUser = User::where('username', 'rima')->first();
    }

    public function test_preview_metrics_on_10_row_xlsx_fixture(): void
    {
        $filePath = NuhaFixture::getXlsxFixturePath();
        $uploadedFile = new UploadedFile(
            $filePath,
            'synthetic_nuha_10_rows.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $uploadedFile,
        ]);

        $response->assertStatus(200);

        $data = $response->json();

        // 1. Exact numbers
        $this->assertSame(10, $data['total_baris']);
        $this->assertSame(8, $data['baris_baru']);
        $this->assertSame(0, $data['baris_sudah_ada']);
        $this->assertSame(0, $data['baris_bukan_bpjs']);
        $this->assertSame(1, $data['duplikat_dalam_file']);
        $this->assertSame(1, $data['baris_error']);

        // 2. SEP breakdown
        $this->assertSame(6, $data['sep']['valid']);
        $this->assertSame(1, $data['sep']['rawat_inap']);
        $this->assertSame(1, $data['sep']['tidak_valid']);

        // 3. SEP bersama (Row 2 and Row 3 share SEP 0205R0121026V000002)
        $this->assertSame(1, $data['sep_bersama']['jumlah_sep']);
        $this->assertSame(2, $data['sep_bersama']['jumlah_kunjungan']);

        // 4. Poliklinik master detection (no duplicate for "  fisioterapi  ")
        $this->assertContains('Hemodialisa', $data['jenis_layanan_baru']);
        $this->assertContains('Fisioterapi', $data['jenis_layanan_baru']);
        $this->assertContains('Terapi Wicara', $data['jenis_layanan_baru']);
        $this->assertContains('Onkologi Obgyn(KEMO)', $data['jenis_layanan_baru']);
        $this->assertNotContains('  fisioterapi  ', $data['jenis_layanan_baru']);

        // 5. Contoh baris (maks 10 baris, memuat 5 kolom yang dipersyaratkan)
        $this->assertCount(8, $data['contoh_baris']);
        $firstRow = $data['contoh_baris'][0];
        $this->assertArrayHasKey('id_kunjungan_simrs', $firstRow);
        $this->assertArrayHasKey('tgl_registrasi', $firstRow);
        $this->assertArrayHasKey('no_rm', $firstRow);
        $this->assertArrayHasKey('jenis_layanan', $firstRow);
        $this->assertArrayHasKey('sep_jenis', $firstRow);
        $this->assertSame('valid', $firstRow['sep_jenis']);
    }

    public function test_confirm_and_reconfirm_manual_columns_not_overwritten_and_pic_importer(): void
    {
        $filePath = NuhaFixture::getXlsxFixturePath();
        $uploadedFile = new UploadedFile(
            $filePath,
            'synthetic_nuha_10_rows.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        // 1. Preview
        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $uploadedFile,
        ]);
        $previewResp->assertStatus(200);
        $token = $previewResp->json('preview_token');

        // 2. First Confirm
        $confirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token,
        ]);

        $confirmResp->assertStatus(201)
            ->assertJson([
                'jumlah_baru' => 8,
                'jumlah_dilewati' => 0,
                'jumlah_error' => 1,
                'jumlah_sep_invalid' => 1,
                'diimport_oleh' => 'Rima',
            ]);

        // 3. Verifikasi pic_id dan diinput_oleh_id terisi dengan user import
        $kunjungan = Kunjungan::where('id_kunjungan_simrs', 400001)->first();
        $this->assertNotNull($kunjungan);
        $this->assertSame($this->picUser->id, $kunjungan->pic_id);
        $this->assertSame($this->picUser->id, $kunjungan->diinput_oleh_id);

        // 4. Verifikasi master jenis layanan exclude_fragmentasi & is_kemo otomatis benar
        $hd = JenisLayanan::where('nama', 'Hemodialisa')->first();
        $this->assertNotNull($hd);
        $this->assertTrue((bool) $hd->exclude_fragmentasi);
        $this->assertFalse((bool) $hd->is_kemo);

        $fisio = JenisLayanan::where('nama', 'Fisioterapi')->first();
        $this->assertNotNull($fisio);
        $this->assertTrue((bool) $fisio->exclude_fragmentasi);
        $this->assertFalse((bool) $fisio->is_kemo);

        $kemo = JenisLayanan::where('nama', 'Onkologi Obgyn(KEMO)')->first();
        $this->assertNotNull($kemo);
        $this->assertFalse((bool) $kemo->exclude_fragmentasi);
        $this->assertTrue((bool) $kemo->is_kemo);

        // Verifikasi tidak ada duplikat master "fisioterapi"
        $countFisio = JenisLayanan::whereRaw('UPPER(TRIM(nama)) = ?', ['FISIOTERAPI'])->count();
        $this->assertSame(1, $countFisio);

        // 5. Edit kolom manual pada satu kunjungan
        $kunjungan->update([
            'kendala' => 'Catatan kendala khusus PIC',
            'tarif' => 750000.00,
        ]);

        // 6. Upload ulang file yang sama dan konfirmasi ulang (0 baru)
        $previewResp2 = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $uploadedFile,
        ]);
        $previewResp2->assertStatus(200)
            ->assertJson([
                'baris_baru' => 0,
                'baris_sudah_ada' => 8,
            ]);

        $confirmResp2 = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $previewResp2->json('preview_token'),
        ]);

        $confirmResp2->assertStatus(201)
            ->assertJson([
                'jumlah_baru' => 0,
                'jumlah_dilewati' => 8,
            ]);

        // 7. Verifikasi isian manual TIDAK TERTIMPA
        $kunjunganAfter = Kunjungan::where('id_kunjungan_simrs', 400001)->first();
        $this->assertSame('Catatan kendala khusus PIC', $kunjunganAfter->kendala);
        $this->assertEquals(750000.00, (float) $kunjunganAfter->tarif);
    }

    public function test_semicolon_csv_preserves_leading_zeros(): void
    {
        $filePath = NuhaFixture::getSemicolonCsvFixturePath();
        $uploadedFile = new UploadedFile(
            $filePath,
            'synthetic_nuha_semicolon.csv',
            'text/csv',
            null,
            true
        );

        $previewResp = $this->actingAs($this->picUser)->postJson('/api/imports/preview', [
            'file' => $uploadedFile,
        ]);

        $previewResp->assertStatus(200)
            ->assertJson([
                'total_baris' => 1,
                'baris_baru' => 1,
                'baris_sudah_ada' => 0,
            ]);

        // Periksa pada contoh_baris bahwa NO RM berawalan 000 tetap utuh
        $this->assertSame('000932255', $previewResp->json('contoh_baris.0.no_rm'));

        $confirmResp = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $previewResp->json('preview_token'),
        ]);

        $confirmResp->assertStatus(201)->assertJson(['jumlah_baru' => 1]);

        $kunjungan = Kunjungan::where('id_kunjungan_simrs', 500001)->first();
        $this->assertNotNull($kunjungan);
        $this->assertSame('000932255', $kunjungan->no_rm);
        $this->assertSame('0001234567890', $kunjungan->no_asuransi);
    }
}
