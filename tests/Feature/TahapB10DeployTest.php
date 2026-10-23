<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapB10DeployTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::factory()->create([
            'username' => 'admin_test_b10',
            'role' => 'admin_pic',
            'is_active' => true,
        ]);
    }

    public function test_login_gagal_records_client_ip_from_x_forwarded_for_behind_proxy(): void
    {
        $proxyClientIp = '203.0.113.195';

        $res = $this->withHeaders([
            'X-Forwarded-For' => $proxyClientIp,
        ])->postJson('/api/auth/login', [
            'username' => 'user_tidak_ada',
            'password' => 'password_salah',
        ]);

        $res->assertStatus(422);

        $log = AuditLog::where('aksi', 'login_gagal')->latest('id')->first();
        $this->assertNotNull($log, 'Audit log login_gagal harus tercatat.');
        $this->assertEquals($proxyClientIp, $log->nilai_baru['ip'] ?? null);
    }

    public function test_delete_all_returns_403_when_allow_delete_all_is_false(): void
    {
        config(['sigapp.allow_delete_all' => false]);

        $res = $this->actingAs($this->adminUser)->deleteJson('/api/kunjungan/semua', [
            'konfirmasi' => 'HAPUS SEMUA DATA',
        ]);

        $res->assertStatus(403)
            ->assertJson([
                'message' => 'Fitur hapus semua dinonaktifkan di lingkungan ini.',
            ]);
    }

    public function test_delete_all_succeeds_when_allow_delete_all_is_true(): void
    {
        config(['sigapp.allow_delete_all' => true]);

        $jenisLayanan = JenisLayanan::create([
            'nama' => 'Poli Penyakit Dalam',
            'is_active' => true,
        ]);

        Kunjungan::create([
            'id_kunjungan_simrs' => 888123,
            'no_rm' => '000000088',
            'nama_pasien' => 'Pasien B10 Test',
            'tgl_registrasi' => now(),
            'jenis_layanan_id' => $jenisLayanan->id,
            'no_sep' => '0205R0121026V000888',
            'sep_jenis' => 'valid',
            'sep_valid' => true,
            'version' => 1,
        ]);

        $res = $this->actingAs($this->adminUser)->deleteJson('/api/kunjungan/semua', [
            'konfirmasi' => 'HAPUS SEMUA DATA',
        ]);

        $res->assertStatus(200);
        $this->assertEquals(0, Kunjungan::count());
    }

    public function test_health_check_up_endpoint_returns_ok(): void
    {
        $response = $this->get('/up');

        $response->assertStatus(200);
    }
}
