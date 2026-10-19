<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TahapB8Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $picUser;
    protected User $picUser2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::create([
            'name' => 'Admin PIC',
            'username' => 'admin_test',
            'password' => bcrypt('password123'),
            'role' => 'admin_pic',
            'no_whatsapp' => '628111222333',
            'is_active' => true,
        ]);

        $this->picUser = User::create([
            'name' => 'Rima PIC',
            'username' => 'rima_test',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'no_whatsapp' => '6281234567890',
            'is_active' => true,
        ]);

        $this->picUser2 = User::create([
            'name' => 'Budi PIC',
            'username' => 'budi_test',
            'password' => bcrypt('password123'),
            'role' => 'pic',
            'no_whatsapp' => null,
            'is_active' => true,
        ]);
    }

    /**
     * 1. Test unit normalisasi & validasi PhoneNormalizer.
     */
    public function test_phone_normalizer_methods(): void
    {
        // Valid inputs
        $this->assertTrue(PhoneNormalizer::isValid('081234567890'));
        $this->assertEquals('6281234567890', PhoneNormalizer::normalizeMobileId('081234567890'));

        $this->assertTrue(PhoneNormalizer::isValid('+62 812-3456-7890'));
        $this->assertEquals('6281234567890', PhoneNormalizer::normalizeMobileId('+62 812-3456-7890'));

        $this->assertTrue(PhoneNormalizer::isValid('6281234567890'));
        $this->assertEquals('6281234567890', PhoneNormalizer::normalizeMobileId('6281234567890'));

        $this->assertTrue(PhoneNormalizer::isValid('0812 3456 7890'));
        $this->assertEquals('6281234567890', PhoneNormalizer::normalizeMobileId('0812 3456 7890'));

        // Invalid inputs
        $this->assertFalse(PhoneNormalizer::isValid('abc'));
        $this->assertFalse(PhoneNormalizer::isValid('02112345678'));
        $this->assertFalse(PhoneNormalizer::isValid('0812'));

        // Kosong menjadi null
        $this->assertNull(PhoneNormalizer::normalizeMobileId(''));
        $this->assertNull(PhoneNormalizer::normalizeMobileId('   '));
        $this->assertNull(PhoneNormalizer::normalizeMobileId(null));

        // Masking
        $this->assertEquals('****7890', PhoneNormalizer::mask('6281234567890'));
        $this->assertNull(PhoneNormalizer::mask(null));
        $this->assertNull(PhoneNormalizer::mask(''));
    }

    /**
     * 2. PIC biasa tidak dapat mengubah atau menambah user (403).
     */
    public function test_regular_pic_cannot_modify_users(): void
    {
        $respStore = $this->actingAs($this->picUser)->postJson('/api/users', [
            'name' => 'User Baru',
            'username' => 'user_baru',
            'password' => 'secret123',
            'role' => 'pic',
            'no_whatsapp' => '081234567890',
        ]);
        $respStore->assertStatus(403);

        $respPatch = $this->actingAs($this->picUser)->patchJson("/api/users/{$this->picUser2->id}", [
            'no_whatsapp' => '081999888777',
        ]);
        $respPatch->assertStatus(403);
    }

    /**
     * 3. Validasi 422 saat nomor WhatsApp tidak valid.
     */
    public function test_validation_422_when_phone_number_invalid(): void
    {
        // Store with invalid phone
        $respStore = $this->actingAs($this->adminUser)->postJson('/api/users', [
            'name' => 'Invalid Phone User',
            'username' => 'invalid_phone',
            'password' => 'secret123',
            'role' => 'pic',
            'no_whatsapp' => '02112345678',
        ]);
        $respStore->assertStatus(422)
            ->assertJsonValidationErrors(['no_whatsapp']);
        $this->assertEquals(
            'Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890',
            $respStore->json('errors.no_whatsapp.0')
        );

        // Store with non-numeric string
        $respStoreAbc = $this->actingAs($this->adminUser)->postJson('/api/users', [
            'name' => 'Invalid Phone User',
            'username' => 'invalid_phone2',
            'password' => 'secret123',
            'role' => 'pic',
            'no_whatsapp' => 'abc',
        ]);
        $respStoreAbc->assertStatus(422)
            ->assertJsonValidationErrors(['no_whatsapp']);

        // Update with short invalid number
        $respUpdate = $this->actingAs($this->adminUser)->patchJson("/api/users/{$this->picUser->id}", [
            'no_whatsapp' => '0812',
        ]);
        $respUpdate->assertStatus(422)
            ->assertJsonValidationErrors(['no_whatsapp']);
        $this->assertEquals(
            'Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890',
            $respUpdate->json('errors.no_whatsapp.0')
        );
    }

    /**
     * 4. Admin PIC dapat membuat dan mengupdate user dengan nomor WA normal, dan kosong menjadi null.
     */
    public function test_admin_can_store_and_update_with_phone_normalization(): void
    {
        // Store user with human format phone
        $respStore = $this->actingAs($this->adminUser)->postJson('/api/users', [
            'name' => 'Dimas PIC',
            'username' => 'dimas_test',
            'password' => 'secret123',
            'role' => 'pic',
            'no_whatsapp' => '+62 812-9988-7766',
        ]);
        $respStore->assertStatus(201)
            ->assertJson([
                'name' => 'Dimas PIC',
                'username' => 'dimas_test',
                'role' => 'pic',
                'no_whatsapp' => '6281299887766',
            ]);

        $createdId = $respStore->json('id');
        $this->assertDatabaseHas('users', [
            'id' => $createdId,
            'no_whatsapp' => '6281299887766',
        ]);

        // Update to null via empty string
        $respUpdate = $this->actingAs($this->adminUser)->patchJson("/api/users/{$createdId}", [
            'no_whatsapp' => '',
        ]);
        $respUpdate->assertStatus(200)
            ->assertJson([
                'id' => $createdId,
                'no_whatsapp' => null,
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $createdId,
            'no_whatsapp' => null,
        ]);
    }

    /**
     * 5. GET /api/users/options memuat no_whatsapp pada setiap item.
     */
    public function test_users_options_includes_no_whatsapp(): void
    {
        $response = $this->actingAs($this->picUser)->getJson('/api/users/options');
        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertNotEmpty($data);

        // Cari item Rima PIC
        $rima = collect($data)->firstWhere('id', $this->picUser->id);
        $this->assertNotNull($rima);
        $this->assertEquals('Rima PIC', $rima['name']);
        $this->assertEquals('6281234567890', $rima['no_whatsapp']);

        // Cari item Budi PIC (null)
        $budi = collect($data)->firstWhere('id', $this->picUser2->id);
        $this->assertNotNull($budi);
        $this->assertNull($budi['no_whatsapp']);
    }

    /**
     * 6. KunjunganResource memuat {id, name, no_whatsapp} pada objek pic.
     */
    public function test_kunjungan_pic_object_has_id_name_no_whatsapp(): void
    {
        $layanan = JenisLayanan::create(['nama' => 'Poli Penyakit Dalam']);

        $kunjungan = Kunjungan::create([
            'id_kunjungan_simrs' => 101,
            'tgl_registrasi' => now(),
            'no_rm' => 'RM101',
            'nama_pasien' => 'Pasien Uji',
            'jenis_layanan_id' => $layanan->id,
            'no_sep' => '2026R001001V000001',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        // GET /api/kunjungan/{id}
        $respShow = $this->actingAs($this->picUser)->getJson("/api/kunjungan/{$kunjungan->id}");
        $respShow->assertStatus(200);
        $respShow->assertJson([
            'pic' => [
                'id' => $this->picUser->id,
                'name' => 'Rima PIC',
                'no_whatsapp' => '6281234567890',
            ],
        ]);

        // GET /api/kunjungan
        $respIndex = $this->actingAs($this->picUser)->getJson('/api/kunjungan');
        $respIndex->assertStatus(200);
        $firstItem = collect($respIndex->json('data'))->firstWhere('id', $kunjungan->id);
        $this->assertNotNull($firstItem);
        $this->assertEquals([
            'id' => $this->picUser->id,
            'name' => 'Rima PIC',
            'no_whatsapp' => '6281234567890',
        ], $firstItem['pic']);
    }

    /**
     * 7. Audit log menyimpan nilai no_whatsapp dalam format masked (****7890).
     */
    public function test_audit_log_stores_masked_phone_number(): void
    {
        // 1. Create user
        $resp = $this->actingAs($this->adminUser)->postJson('/api/users', [
            'name' => 'Audit Test User',
            'username' => 'audit_test_user',
            'password' => 'secret123',
            'role' => 'pic',
            'no_whatsapp' => '0857-1234-5678',
        ]);
        $resp->assertStatus(201);
        $userId = $resp->json('id');

        $createLog = AuditLog::where('entitas', 'users')
            ->where('entitas_id', $userId)
            ->where('aksi', 'create')
            ->first();

        $this->assertNotNull($createLog);
        $this->assertEquals('****5678', $createLog->nilai_baru['no_whatsapp']);
        $this->assertStringNotContainsString('6285712345678', json_encode($createLog->nilai_baru));

        // 2. Update user
        $this->actingAs($this->adminUser)->patchJson("/api/users/{$userId}", [
            'no_whatsapp' => '0812-9876-4321',
        ])->assertStatus(200);

        $updateLog = AuditLog::where('entitas', 'users')
            ->where('entitas_id', $userId)
            ->where('aksi', 'update')
            ->latest('id')
            ->first();

        $this->assertNotNull($updateLog);
        $this->assertEquals('****5678', $updateLog->nilai_lama['no_whatsapp']);
        $this->assertEquals('****4321', $updateLog->nilai_baru['no_whatsapp']);
        $this->assertStringNotContainsString('6281298764321', json_encode($updateLog->nilai_baru));
    }

    /**
     * 8. Export Excel tidak memuat nomor WhatsApp.
     */
    public function test_export_does_not_contain_whatsapp_number(): void
    {
        $layanan = JenisLayanan::create(['nama' => 'Poli Saraf']);

        Kunjungan::create([
            'id_kunjungan_simrs' => 102,
            'tgl_registrasi' => now(),
            'no_rm' => 'RM102',
            'nama_pasien' => 'Pasien Export',
            'jenis_layanan_id' => $layanan->id,
            'no_sep' => '2026R001001V000002',
            'sep_valid' => true,
            'sep_jenis' => 'valid',
            'pic_id' => $this->picUser->id,
            'version' => 1,
        ]);

        $exportResp = $this->actingAs($this->picUser)->get('/api/export/kunjungan');
        $exportResp->assertStatus(200);

        // Header attachment xlsx
        $this->assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $exportResp->headers->get('Content-Type'));

        // Baca stream XLSX
        $tempFile = tempnam(sys_get_temp_dir(), 'export_test');
        file_put_contents($tempFile, $exportResp->getContent());

        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tempFile);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray();
        unlink($tempFile);

        // Header check
        $headers = $rows[0];
        $this->assertNotContains('No. WhatsApp', $headers);
        $this->assertNotContains('no_whatsapp', $headers);
        $this->assertNotContains('WhatsApp', $headers);

        // Data row check: no string with 6281234567890
        $allCells = '';
        foreach ($rows as $r) {
            $allCells .= implode(' ', array_filter($r)) . ' ';
        }
        $this->assertStringNotContainsString('6281234567890', $allCells);
    }

    /**
     * 9. Tidak ada N+1 query pada GET /api/kunjungan.
     */
    public function test_no_n_plus_one_on_kunjungan_index(): void
    {
        $layanan = JenisLayanan::create(['nama' => 'Poli Penyakit Dalam']);

        for ($i = 1; $i <= 10; $i++) {
            Kunjungan::create([
                'id_kunjungan_simrs' => 200 + $i,
                'tgl_registrasi' => now()->subDays($i),
                'no_rm' => "RM20{$i}",
                'nama_pasien' => "Pasien {$i}",
                'jenis_layanan_id' => $layanan->id,
                'no_sep' => "2026R001001V00002{$i}",
                'sep_valid' => true,
                'sep_jenis' => 'valid',
                'pic_id' => $i % 2 === 0 ? $this->picUser->id : $this->adminUser->id,
                'version' => 1,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->picUser)->getJson('/api/kunjungan?per_page=10');
        $response->assertStatus(200);

        $queries = DB::getQueryLog();
        $queryCount = count($queries);

        // Kueri harus tetap konstan (<= 10 kueri) dan tidak bertambah sebanding dengan 10 kunjungan
        $this->assertLessThanOrEqual(10, $queryCount, "Query count {$queryCount} menunjukkan potensi N+1 pada kunjungan index.");
    }
}
