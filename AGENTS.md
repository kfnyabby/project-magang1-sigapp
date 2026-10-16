# SIGAPP - Aturan Proyek untuk Agent

## Gambaran
Backend REST API Laravel (Sanctum) untuk SIGAPP (Sistem Garap Potensi Pending, klaim BPJS
rawat jalan, RS Semen Gresik). Data kunjungan diimport dari file export SIMRS (NUHA).
Dokumen acuan: docs/PRD_SIGAPP_v2.docx (jika ada).

## Perintah
- Test: `php artisan test` (wajib lulus sebelum tugas dianggap selesai)
- Daftar route: `php artisan route:list`
- Migrasi: `php artisan migrate`

## Aturan kerja
1. Baca kode yang relevan dulu, buat rencana singkat, baru ubah kode.
2. Jangan mengedit migration lama; buat migration baru. Migration harus portabel
   (SQLite untuk test, MySQL/PostgreSQL untuk produksi); jangan pakai fungsi khusus satu DB.
3. Jangan mengubah path/method route yang ada tanpa diminta. Jangan menambah package tanpa bertanya.
4. Jangan menyentuh atau meng-commit .env dan database.sqlite. Jangan menaruh rahasia di kode.
5. Pesan error dan validasi dalam Bahasa Indonesia.
6. Setiap perubahan perilaku punya test. Jangan menghapus atau melemahkan test lama tanpa alasan tertulis.
7. Data uji harus sintetis; jangan memakai data pasien asli (nama, No. RM, SEP, No. BPJS).
8. Semua operasi yang mengubah kunjungan menaikkan `version` dan menulis audit_log
   (nilai_lama dan nilai_baru lengkap).
9. Bila aturan bisnis ambigu, jangan menebak: buat nilai konfigurable di config/sigapp.php dan laporkan.
10. Akhiri setiap tugas dengan ringkasan: file diubah, migration baru, keputusan diambil, hal ambigu.

## Aturan bisnis (PRD v2)
- 7 kategori awal: Fragmentasi, Kunjungan Berulang, Laporan Tindakan, Pre Kemoterapi, Pre Operasi,
  Penunjang Tidak Lengkap, Maladministrasi. Admin dapat menambah kategori dan sub-kategori.
- Strategi gabung tagihan: Kunjungan Berulang = first_or_highest_tarif (utama = kunjungan pertama
  ATAU bertarif tertinggi; bila bukan yang pertama, alasan wajib). Fragmentasi = highest_tarif
  (alasan wajib). Pre Kemoterapi dan Pre Operasi = latest_tindakan (utama = kunjungan terakhir).
  Kategori lain tidak menggabung.
- Prioritas kategori (angka kecil = prioritas tinggi): Pre Op 1, Pre Kemo 1, Laporan Tindakan 2,
  Fragmentasi 3; angka 4-6 placeholder belum dikonfirmasi pengusul. Kunjungan berkategori
  berprioritas lebih tinggi tidak boleh digabung ke kelompok berprioritas lebih rendah.
- Klasifikasi SEP: valid = ^\d{4}R\d{7}V\d{6}$; rawat_inap = diawali PASIENRAWATINAP (tanpa beda huruf);
  selain itu tidak_valid. PIC boleh override dengan alasan, disimpan terpisah; nilai sistem tidak diubah.
- SEP valid yang sama = sudah satu tagihan di SIMRS: tidak digabung manual dan tidak masuk saran fragmentasi.
- Jenis layanan exclude_fragmentasi=true dikecualikan dari saran fragmentasi.
- Di luar lingkup (Fase 2): import file Data Tagihan, tabel tagihan, paket tarif, nilai rupiah di dashboard.
  Kolom `tarif` tetap ada sebagai isian manual opsional.

## Asumsi belum dikonfirmasi (simpan di config/sigapp.php)
- "Sebulan" pada fragmentasi akut: bulan kalender atau 30 hari.
- Daftar poli rehab yang dikecualikan (Fisioterapi, Terapi Wicara, Okupasi Terapi, Rehab Medik).
- Urutan prioritas kategori nomor 4-6.