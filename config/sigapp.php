<?php

return [
    'export_max_rows' => (int) env('SIGAPP_EXPORT_MAX_ROWS', 20000),
    'import_max_rows' => (int) env('SIGAPP_IMPORT_MAX_ROWS', 5000),
    'igd_layanan_nama' => env('SIGAPP_IGD_LAYANAN_NAMA', 'IGD'),
    'asuransi_diterima' => [
        'igd' => ['BPJS - INACBGS'],
    ],

    // Jenis layanan yang default-nya dikecualikan dari saran fragmentasi saat dibuat otomatis oleh import
    'exclude_fragmentasi_default' => [
        'Hemodialisa',
        'Fisioterapi',
        'Terapi Wicara',
        'Okupasi Terapi',
        'Rehab Medik',
    ],

    // Konfigurasi deteksi saran fragmentasi
    'fragmentasi_batas_hari' => 7,
    'fragmentasi_min_kunjungan' => 3,
    'fragmentasi_bulan_mode' => 'kalender', // 'kalender' atau 'rolling_30' (aturan "sebulan" belum dikonfirmasi pengusul)
    'fragmentasi_max_hari' => 92, // Rentang maksimal pencarian saran fragmentasi (hari)

    // Placeholder prioritas kategori yang belum dikonfirmasi
    'prioritas_placeholder' => [
        'Kunjungan Berulang' => 4,
        'Penunjang Tidak Lengkap' => 5,
        'Maladministrasi' => 6,
    ],

    // Penjelasan strategi gabung tagihan (PRD v2)
    'penjelasan_strategi' => [
        'first_or_highest_tarif' => 'Kunjungan utama adalah kunjungan pertama atau bertarif tertinggi; bila bukan yang pertama, alasan wajib diisi.',
        'highest_tarif' => 'Kunjungan utama adalah kunjungan bertarif tertinggi; alasan pemilihan wajib diisi.',
        'latest_tindakan' => 'Kunjungan utama adalah kunjungan terakhir (tindakan).',
    ],

    // Bendera fitur: izinkan hapus semua kunjungan (default true di local/testing, false di lingkungan lain)
    'allow_delete_all' => env('SIGAPP_ALLOW_DELETE_ALL') !== null
        ? filter_var(env('SIGAPP_ALLOW_DELETE_ALL'), FILTER_VALIDATE_BOOLEAN)
        : in_array(env('APP_ENV', 'local'), ['local', 'testing']),
];
