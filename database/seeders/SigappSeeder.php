<?php

namespace Database\Seeders;

use App\Models\PotensiPending;
use App\Models\StatusKendala;
use App\Models\StatusKlaim;
use App\Models\SubKategori;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SigappSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Initial Users (only in local and testing environments, or from env in other environments)
        if (app()->environment('local', 'testing')) {
            User::updateOrCreate(
                ['username' => 'admin'],
                [
                    'name' => 'Admin PIC',
                    'password' => Hash::make('password123'),
                    'role' => 'admin_pic',
                    'is_active' => true,
                ]
            );

            User::updateOrCreate(
                ['username' => 'rima'],
                [
                    'name' => 'Rima',
                    'password' => Hash::make('password123'),
                    'role' => 'pic',
                    'is_active' => true,
                ]
            );
        } elseif (env('SEED_ADMIN_PASSWORD')) {
            User::updateOrCreate(
                ['username' => 'admin'],
                [
                    'name' => 'Admin PIC',
                    'password' => Hash::make(env('SEED_ADMIN_PASSWORD')),
                    'role' => 'admin_pic',
                    'is_active' => true,
                ]
            );
        }

        // 2. Potensi Pending Seeders
        $potensiList = [
            ['nama' => 'Pre Operasi', 'kode' => null, 'prioritas' => 1, 'ada_gabung' => true, 'strategi_gabung' => 'latest_tindakan', 'butuh_tanggal_rencana' => true, 'label_tanggal_rencana' => 'Tanggal rencana operasi'],
            ['nama' => 'Pre Kemoterapi', 'kode' => null, 'prioritas' => 1, 'ada_gabung' => true, 'strategi_gabung' => 'latest_tindakan', 'butuh_tanggal_rencana' => true, 'label_tanggal_rencana' => 'Tanggal rencana kemoterapi'],
            ['nama' => 'Laporan Tindakan', 'kode' => null, 'prioritas' => 2, 'ada_gabung' => false, 'strategi_gabung' => null, 'butuh_tanggal_rencana' => false, 'label_tanggal_rencana' => null],
            ['nama' => 'Fragmentasi', 'kode' => 'fragmentasi', 'prioritas' => 3, 'ada_gabung' => true, 'strategi_gabung' => 'highest_tarif', 'butuh_tanggal_rencana' => true, 'label_tanggal_rencana' => 'Tanggal kunjungan terkait'],
            ['nama' => 'Kunjungan Berulang', 'kode' => null, 'prioritas' => 4, 'ada_gabung' => true, 'strategi_gabung' => 'first_or_highest_tarif', 'butuh_tanggal_rencana' => true, 'label_tanggal_rencana' => 'Tanggal kontrol berikutnya'],
            ['nama' => 'Penunjang Tidak Lengkap', 'kode' => null, 'prioritas' => 5, 'ada_gabung' => false, 'strategi_gabung' => null, 'butuh_tanggal_rencana' => false, 'label_tanggal_rencana' => null],
            ['nama' => 'Maladministrasi', 'kode' => null, 'prioritas' => 6, 'ada_gabung' => false, 'strategi_gabung' => null, 'butuh_tanggal_rencana' => false, 'label_tanggal_rencana' => null],
        ];

        foreach ($potensiList as $item) {
            PotensiPending::updateOrCreate(
                ['nama' => $item['nama']],
                [
                    'kode' => $item['kode'],
                    'prioritas' => $item['prioritas'],
                    'ada_gabung' => $item['ada_gabung'],
                    'strategi_gabung' => $item['strategi_gabung'],
                    'butuh_tanggal_rencana' => $item['butuh_tanggal_rencana'],
                    'label_tanggal_rencana' => $item['label_tanggal_rencana'],
                    'is_active' => true,
                ]
            );
        }

        // 3. Sub Kategori Seeders (under Fragmentasi)
        $fragmentasi = PotensiPending::where('nama', 'Fragmentasi')->first();
        if ($fragmentasi) {
            $subKategoriList = [
                ['nama' => 'Jarak kunjungan <= 7 hari', 'kode' => 'fragmentasi_jarak'],
                ['nama' => 'Penyakit akut (kunjungan ke-3 dalam sebulan)', 'kode' => 'fragmentasi_akut'],
            ];

            foreach ($subKategoriList as $subItem) {
                SubKategori::updateOrCreate(
                    [
                        'potensi_pending_id' => $fragmentasi->id,
                        'nama' => $subItem['nama'],
                    ],
                    [
                        'kode' => $subItem['kode'],
                        'is_active' => true,
                    ]
                );
            }
        }

        // 3. Status Kendala Seeders
        $kendalaList = [
            ['nama' => 'Belum Selesai', 'warna' => 'yellow'],
            ['nama' => 'Selesai', 'warna' => 'green'],
        ];

        foreach ($kendalaList as $item) {
            StatusKendala::updateOrCreate(
                ['nama' => $item['nama']],
                ['warna' => $item['warna'], 'is_active' => true]
            );
        }

        // 4. Status Klaim Seeders (kode='digabung', is_system=true for Digabung)
        $klaimList = [
            ['nama' => 'Tahan', 'warna' => 'orange', 'kode' => null, 'is_system' => false],
            ['nama' => 'Digabung', 'warna' => 'gray', 'kode' => 'digabung', 'is_system' => true],
            ['nama' => 'Layak', 'warna' => 'green', 'kode' => null, 'is_system' => false],
            ['nama' => 'Tidak Layak', 'warna' => 'red', 'kode' => null, 'is_system' => false],
        ];

        foreach ($klaimList as $item) {
            StatusKlaim::updateOrCreate(
                ['nama' => $item['nama']],
                [
                    'warna' => $item['warna'],
                    'kode' => $item['kode'],
                    'is_system' => $item['is_system'],
                    'is_active' => true,
                ]
            );
        }

        // Note: Jenis Layanan is NOT seeded because NUHA import creates them automatically.
    }
}
