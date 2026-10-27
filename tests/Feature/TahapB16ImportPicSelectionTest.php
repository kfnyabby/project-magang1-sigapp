<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\User;
use Database\Seeders\SigappSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TahapB16ImportPicSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $picUser;

    protected User $otherPicUser;

    protected User $inactivePicUser;

    protected JenisLayanan $jenisLayanan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SigappSeeder::class);

        $this->adminUser = User::where('role', 'admin_pic')->first() ?? User::factory()->create([
            'username' => 'admin_pic_test',
            'name' => 'Admin PIC Test',
            'role' => 'admin_pic',
            'is_active' => true,
        ]);

        $this->picUser = User::where('role', 'pic')->where('is_active', true)->first() ?? User::factory()->create([
            'username' => 'pic_test_1',
            'name' => 'PIC Test Satu',
            'role' => 'pic',
            'is_active' => true,
        ]);

        $this->otherPicUser = User::create([
            'username' => 'pic_test_2',
            'name' => 'PIC Test Dua',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'is_active' => true,
        ]);

        $this->inactivePicUser = User::create([
            'username' => 'pic_nonaktif',
            'name' => 'PIC Nonaktif',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'is_active' => false,
        ]);

        $this->jenisLayanan = JenisLayanan::firstOrCreate(
            ['nama' => 'Poli Penyakit Dalam'],
            ['is_kemo' => false, 'exclude_fragmentasi' => false, 'is_active' => true]
        );
    }

    /**
     * Helper to prepare fake preview in cache.
     */
    protected function createFakePreview(User $uploader, array $simrsIds = [10001], string $prefix = 'rawat_jalan'): string
    {
        $token = 'pv_'.Str::random(40);
        $rows = [];
        foreach ($simrsIds as $idx => $id) {
            $rows[] = [
                'id_kunjungan_simrs' => $id,
                'tgl_registrasi' => '2026-10-15 08:30:00',
                'tgl_registrasi_display' => '15-10-2026 08:30',
                'no_rm' => sprintf('00%06d', $id % 1000000),
                'nama_pasien' => "Pasien Sintetis {$id}",
                'jenis_kelamin' => 'L',
                'umur' => 30,
                'poliklinik' => $this->jenisLayanan->nama,
                'dpjp' => 'dr. Sintetis Sp.PD',
                'asuransi' => 'BPJS - INACBGS',
                'no_asuransi' => sprintf('000123456%04d', $idx + 1),
                'no_sep' => sprintf('0205R0121026V%06d', $id % 1000000),
                'sep_jenis' => 'valid',
                'catatan' => 'Catatan tes',
                'keterangan_klaim' => null,
                'eklaim' => null,
            ];
        }

        $previewData = [
            'preview_token' => $token,
            'user_id' => $uploader->id,
            'original_name' => "export_{$prefix}.csv",
            'jenis_sumber' => $prefix,
            'total_baris' => count($rows),
            'baris_baru' => count($rows),
            'baris_sudah_ada' => 0,
            'baris_bukan_bpjs' => 0,
            'baris_ditolak_asuransi' => 0,
            'duplikat_dalam_file' => 0,
            'baris_error' => 0,
            'sep' => ['valid' => count($rows), 'tidak_valid' => 0, 'rawat_inap' => 0, 'batal' => 0],
            'sep_bersama' => ['jumlah_sep' => 0, 'jumlah_kunjungan' => 0],
            'jenis_layanan_baru' => [],
            'contoh_baris' => [],
            'rows' => $rows,
            'all_rows' => [],
        ];

        Cache::put('nuha_import_'.$token, $previewData, now()->addMinutes(60));

        return $token;
    }

    public function test_default_pic_is_uploader_for_single_confirm(): void
    {
        $token = $this->createFakePreview($this->picUser, [10101]);

        $response = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'diimport_oleh' => $this->picUser->name,
                'pic' => [
                    'id' => $this->picUser->id,
                    'name' => $this->picUser->name,
                ],
            ]);

        $batch = ImportBatch::latest('id')->first();
        $this->assertEquals($this->picUser->id, $batch->diimport_oleh_id);
        $this->assertEquals($this->picUser->id, $batch->pic_id);

        $kunjungan = Kunjungan::where('id_kunjungan_simrs', 10101)->first();
        $this->assertEquals($this->picUser->id, $kunjungan->diinput_oleh_id);
        $this->assertEquals($this->picUser->id, $kunjungan->pic_id);

        // Audit log mencatat pic_id
        $audit = AuditLog::where('entitas', 'import_batch')->where('entitas_id', $batch->id)->first();
        $this->assertNotNull($audit);
        $this->assertEquals($this->picUser->id, $audit->nilai_baru['pic_id'] ?? null);
    }

    public function test_default_pic_is_uploader_for_batch_confirm(): void
    {
        $token1 = $this->createFakePreview($this->adminUser, [10201]);
        $token2 = $this->createFakePreview($this->adminUser, [10202]);

        $response = $this->actingAs($this->adminUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token1, $token2],
        ]);

        $response->assertStatus(201)
            ->assertJsonCount(2, 'data');

        foreach ($response->json('data') as $item) {
            $this->assertEquals($this->adminUser->id, $item['pic']['id']);
            $this->assertEquals($this->adminUser->name, $item['pic']['name']);
        }

        $batches = ImportBatch::whereIn('id', array_column($response->json('data'), 'import_id'))->get();
        foreach ($batches as $batch) {
            $this->assertEquals($this->adminUser->id, $batch->pic_id);
            $this->assertEquals($this->adminUser->id, $batch->diimport_oleh_id);
        }
    }

    public function test_admin_chooses_different_pic_and_default_for_another_in_batch(): void
    {
        $token1 = $this->createFakePreview($this->adminUser, [10301]);
        $token2 = $this->createFakePreview($this->adminUser, [10302]);

        // Token1 dipilih ke otherPicUser, token2 tanpa override sehingga ikut default uploader
        $response = $this->actingAs($this->adminUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token1, $token2],
            'pic_per_token' => [
                $token1 => $this->otherPicUser->id,
            ],
        ]);

        $response->assertStatus(201);
        $data = $response->json('data');

        $this->assertEquals($this->otherPicUser->id, $data[0]['pic']['id']);
        $this->assertEquals($this->otherPicUser->name, $data[0]['pic']['name']);

        $this->assertEquals($this->adminUser->id, $data[1]['pic']['id']);
        $this->assertEquals($this->adminUser->name, $data[1]['pic']['name']);

        $k1 = Kunjungan::where('id_kunjungan_simrs', 10301)->first();
        $this->assertEquals($this->otherPicUser->id, $k1->pic_id);
        $this->assertEquals($this->adminUser->id, $k1->diinput_oleh_id);

        $k2 = Kunjungan::where('id_kunjungan_simrs', 10302)->first();
        $this->assertEquals($this->adminUser->id, $k2->pic_id);
        $this->assertEquals($this->adminUser->id, $k2->diinput_oleh_id);
    }

    public function test_pic_per_token_overrides_top_level_pic_id(): void
    {
        $token1 = $this->createFakePreview($this->adminUser, [10401]);
        $token2 = $this->createFakePreview($this->adminUser, [10402]);

        // Default batch adalah picUser, tapi token1 di-override ke otherPicUser
        $response = $this->actingAs($this->adminUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token1, $token2],
            'pic_id' => $this->picUser->id,
            'pic_per_token' => [
                $token1 => $this->otherPicUser->id,
            ],
        ]);

        $response->assertStatus(201);
        $data = $response->json('data');

        $this->assertEquals($this->otherPicUser->id, $data[0]['pic']['id']);
        $this->assertEquals($this->picUser->id, $data[1]['pic']['id']);

        $k1 = Kunjungan::where('id_kunjungan_simrs', 10401)->first();
        $this->assertEquals($this->otherPicUser->id, $k1->pic_id);
        $this->assertEquals($this->adminUser->id, $k1->diinput_oleh_id);

        $k2 = Kunjungan::where('id_kunjungan_simrs', 10402)->first();
        $this->assertEquals($this->picUser->id, $k2->pic_id);
        $this->assertEquals($this->adminUser->id, $k2->diinput_oleh_id);
    }

    public function test_pic_biasa_cannot_choose_other_pic_single_confirm(): void
    {
        $token = $this->createFakePreview($this->picUser, [10501]);

        $response = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token,
            'pic_id' => $this->otherPicUser->id,
        ]);

        $response->assertStatus(403)
            ->assertJson(['message' => 'Hanya Admin PIC yang dapat memilih PIC.']);
    }

    public function test_pic_biasa_cannot_choose_other_pic_batch_confirm(): void
    {
        $token = $this->createFakePreview($this->picUser, [10502]);

        $response = $this->actingAs($this->picUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token],
            'pic_id' => $this->otherPicUser->id,
        ]);

        $response->assertStatus(403)
            ->assertJson(['message' => 'Hanya Admin PIC yang dapat memilih PIC.']);

        // Uji juga via pic_per_token
        $response2 = $this->actingAs($this->picUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token],
            'pic_per_token' => [
                $token => $this->otherPicUser->id,
            ],
        ]);

        $response2->assertStatus(403)
            ->assertJson(['message' => 'Hanya Admin PIC yang dapat memilih PIC.']);
    }

    public function test_pic_biasa_choosing_self_succeeds(): void
    {
        $token1 = $this->createFakePreview($this->picUser, [10601]);

        $response1 = $this->actingAs($this->picUser)->postJson('/api/imports', [
            'preview_token' => $token1,
            'pic_id' => $this->picUser->id,
        ]);

        $response1->assertStatus(201)
            ->assertJson([
                'pic' => [
                    'id' => $this->picUser->id,
                    'name' => $this->picUser->name,
                ],
            ]);

        $token2 = $this->createFakePreview($this->picUser, [10602]);
        $response2 = $this->actingAs($this->picUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token2],
            'pic_id' => $this->picUser->id,
            'pic_per_token' => [
                $token2 => $this->picUser->id,
            ],
        ]);

        $response2->assertStatus(201);
        $this->assertEquals($this->picUser->id, $response2->json('data.0.pic.id'));
    }

    public function test_inactive_or_nonexistent_pic_returns_422(): void
    {
        // Non-existent PIC
        $token1 = $this->createFakePreview($this->adminUser, [10701]);
        $response1 = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $token1,
            'pic_id' => 999999,
        ]);

        $response1->assertStatus(422)
            ->assertJson(['message' => 'PIC tidak ditemukan atau tidak aktif.']);

        // Inactive PIC
        $token2 = $this->createFakePreview($this->adminUser, [10702]);
        $response2 = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $token2,
            'pic_id' => $this->inactivePicUser->id,
        ]);

        $response2->assertStatus(422)
            ->assertJson(['message' => 'PIC tidak ditemukan atau tidak aktif.']);

        // Di batch juga 422
        $token3 = $this->createFakePreview($this->adminUser, [10703]);
        $response3 = $this->actingAs($this->adminUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token3],
            'pic_id' => $this->inactivePicUser->id,
        ]);

        $response3->assertStatus(422)
            ->assertJson(['message' => 'PIC tidak ditemukan atau tidak aktif.']);
    }

    public function test_token_outside_preview_tokens_returns_422(): void
    {
        $token1 = $this->createFakePreview($this->adminUser, [10801]);

        $response = $this->actingAs($this->adminUser)->postJson('/api/imports/batch', [
            'preview_tokens' => [$token1],
            'pic_per_token' => [
                'pv_token_tidak_ada_di_daftar' => $this->otherPicUser->id,
            ],
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Token pada pic_per_token tidak ditemukan dalam daftar preview token.']);
    }

    public function test_skipped_row_does_not_change_existing_pic(): void
    {
        // Kunjungan awal diinput oleh picUser dengan pic picUser
        $kunjunganAwal = Kunjungan::create([
            'id_kunjungan_simrs' => 10901,
            'tgl_registrasi' => '2026-10-15 08:00:00',
            'no_rm' => '009999',
            'nama_pasien' => 'Pasien Lama',
            'jenis_kelamin' => 'L',
            'umur' => 30,
            'dpjp' => 'dr. Sintetis',
            'asuransi' => 'BPJS - INACBGS',
            'no_asuransi' => '0001234567890',
            'no_sep' => '0205R0121026V009999',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'jenis_layanan_id' => $this->jenisLayanan->id,
            'diinput_oleh_id' => $this->picUser->id,
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // Admin import ulang file berisi id_kunjungan_simrs yang sama dengan memilih otherPicUser
        $token = $this->createFakePreview($this->adminUser, [10901]);

        $response = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $token,
            'pic_id' => $this->otherPicUser->id,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'jumlah_baru' => 0,
                'jumlah_dilewati' => 1,
            ]);

        $kunjunganAwal->refresh();
        // PIC dan diinput_oleh tidak boleh tertimpa
        $this->assertEquals($this->picUser->id, $kunjunganAwal->pic_id);
        $this->assertEquals($this->picUser->id, $kunjunganAwal->diinput_oleh_id);
    }

    public function test_diinput_oleh_id_remains_uploader_while_pic_id_is_selected_pic(): void
    {
        $token = $this->createFakePreview($this->adminUser, [11001]);

        $response = $this->actingAs($this->adminUser)->postJson('/api/imports', [
            'preview_token' => $token,
            'pic_id' => $this->otherPicUser->id,
        ]);

        $response->assertStatus(201);

        $k = Kunjungan::where('id_kunjungan_simrs', 11001)->first();
        $this->assertEquals($this->adminUser->id, $k->diinput_oleh_id);
        $this->assertEquals($this->otherPicUser->id, $k->pic_id);

        $batch = ImportBatch::latest('id')->first();
        $this->assertEquals($this->adminUser->id, $batch->diimport_oleh_id);
        $this->assertEquals($this->otherPicUser->id, $batch->pic_id);
    }

    public function test_import_history_includes_pic(): void
    {
        $batch = ImportBatch::create([
            'nama_file' => 'test_history.csv',
            'jenis_sumber' => 'rawat_jalan',
            'jumlah_baru' => 1,
            'jumlah_dilewati' => 0,
            'diimport_oleh_id' => $this->adminUser->id,
            'pic_id' => $this->otherPicUser->id,
        ]);

        $response = $this->actingAs($this->adminUser)->getJson('/api/imports');

        $response->assertStatus(200);
        $batchData = collect($response->json('data'))->firstWhere('id', $batch->id);

        $this->assertNotNull($batchData);
        $this->assertEquals([
            'id' => $this->otherPicUser->id,
            'name' => $this->otherPicUser->name,
        ], $batchData['pic']);
    }

    public function test_existing_batches_backfilled_with_pic_id(): void
    {
        // Batch dengan pic_id null
        $batchId = DB::table('import_batches')->insertGetId([
            'nama_file' => 'batch_lama.csv',
            'jenis_sumber' => 'rawat_jalan',
            'jumlah_baru' => 2,
            'jumlah_dilewati' => 0,
            'jumlah_error' => 0,
            'jumlah_sep_invalid' => 0,
            'diimport_oleh_id' => $this->picUser->id,
            'pic_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulasikan logika backfill migrasi: pic_id = diimport_oleh_id
        DB::table('import_batches')->whereNull('pic_id')->update([
            'pic_id' => DB::raw('diimport_oleh_id'),
        ]);

        $batch = ImportBatch::find($batchId);
        $this->assertEquals($this->picUser->id, $batch->pic_id);
        $this->assertEquals($this->picUser->id, $batch->pic->id);
    }
}
