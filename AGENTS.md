# SIGAPP - Aturan Proyek untuk Agent (backend)

## Gambaran
Backend REST API Laravel (Sanctum) untuk SIGAPP (Sistem Garap Potensi Pending, klaim BPJS
rawat jalan, RS Semen Gresik). Data kunjungan diimport dari file export casemix SIMRS.
Dokumen acuan: docs/PRD_SIGAPP_v2.docx (jika ada). Frontend ada di sigapp-web/ (AGENTS.md sendiri).

## Perintah
- Test SQLite (bawaan): `php artisan test`
- Test PostgreSQL: `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=sigapp_test DB_USERNAME=... DB_PASSWORD=... php artisan test`
- Daftar route: `php artisan route:list`
- Tugas dianggap selesai bila test lulus di SQLite DAN PostgreSQL.

## Aturan kerja
1. Baca kode yang relevan dulu, buat rencana singkat, baru ubah kode.
2. Jangan mengedit migration lama; buat migration baru. Migration dan query harus portabel
   (SQLite test, PostgreSQL/MySQL produksi): jangan pakai fungsi khusus satu DB (substr pada timestamp,
   TO_CHAR, DATE_FORMAT, strftime langsung). Ekspresi tanggal lewat App\Support\DbExpr (sadar driver).
   Pencarian teks tidak peka huruf besar/kecil: LOWER(kolom) LIKE ? dan escape % _ \.
3. Jangan mengubah path/method route yang ada tanpa diminta. Jangan menambah package tanpa bertanya.
4. Jangan menyentuh atau meng-commit .env dan database.sqlite. Jangan menaruh rahasia di kode.
5. Pesan error dan validasi dalam Bahasa Indonesia.
6. Setiap perubahan perilaku punya test. Jangan menghapus atau melemahkan test lama tanpa alasan tertulis.
7. Data uji sintetis. Jangan memakai data pasien asli (nama, No. RM, SEP, No. BPJS) di test, fixture, log, atau contoh.
8. Semua operasi yang mengubah kunjungan menaikkan `version` dan menulis audit_log.
   Audit untuk operasi massal berupa SATU catatan ringkasan tanpa data pasien.
9. `env()` hanya di file config/; kode lain memakai config(). Jangan bergantung pada config:cache.
10. Bila aturan bisnis ambigu, jangan menebak: buat nilai konfigurable di config/sigapp.php dan laporkan.
11. Akhiri tiap tugas dengan ringkasan: file diubah, migration baru, keputusan, hal ambigu.

## Import (sumber: 4 file casemix)
- Empat jenis file: rawat_jalan (kolom poli SPESIALIS), fisioterapi (poliklinik), igd (ada kolom TINDAK LANJUT),
  hemodialisa. Jenis dideteksi dari isi file, bukan nama file, dan disimpan di import_batches.jenis_sumber.
  Format NUHA lama tetap didukung.
- Kolom dikenali tanpa peduli huruf besar/kecil dan spasi. Alias: poli = POLIKLINIK|SPESIALIS|POLI;
  catatan = KETERANGAN|CATATAN; keterangan klaim = KETERANGAN KLAIM|EKLAIM_CATATAN.
- IGD: jenis layanan selalu "IGD" (poli asli "UMUM" disimpan di detail_json.poli_asal). Hanya ASURANSI persis
  "BPJS - INACBGS" (tanpa beda huruf, spasi dirapikan) yang diterima; selain itu status ditolak_asuransi, tidak disimpan.
- Kunci unik: ID KUNJUNGAN (id_kunjungan_simrs). Baris yang sudah ada dilewati dan kolom manual tidak pernah tertimpa.
  NO RM (no_rm) dan NO ASURANSI (no_asuransi) selalu teks (nol di depan dipertahankan).
- Pratinjau menyimpan semua baris berstatus (baru|sudah_ada|duplikat_file|error|ditolak_asuransi|bukan_bpjs),
  hanya dapat dilihat dan dikonfirmasi pemiliknya, kedaluwarsa 60 menit. Beberapa file dikonfirmasi lewat
  POST /imports/batch dalam satu transaksi, satu import_batch per file.
- detail_json menyimpan keterangan (atau catatan), tindak_lanjut_igd, keterangan_klaim, flag eklaim (boolean),
  dan poli_asal (khusus IGD). Jangan menyimpan nama/username validator.
- PIC data import: default = user yang mengunggah. Admin PIC dapat memilih PIC per file (pic_id dan pic_per_token pada
  POST /imports/batch; pic_id pada POST /imports). Hanya user aktif; PIC biasa selalu dirinya (backend menolak selainnya, 403).
  diinput_oleh_id tetap pengunggah. Baris yang dilewati (sudah ada) tidak berubah PIC-nya.
  PIC tersimpan di kunjungan.pic_id dan import_batches.pic_id. Respons confirm, batch, dan riwayat memuat pic {id, name}.
  Audit log import mencatat pic_id terpilih.

## Aturan bisnis (PRD v2)
- 7 kategori awal: Fragmentasi, Kunjungan Berulang, Laporan Tindakan, Pre Kemoterapi, Pre Operasi,
  Penunjang Tidak Lengkap, Maladministrasi. Admin dapat menambah kategori dan sub-kategori.
- Strategi gabung tagihan: Kunjungan Berulang = first_or_highest_tarif (alasan wajib bila utama bukan yang pertama);
  Fragmentasi = highest_tarif (alasan wajib); Pre Kemoterapi dan Pre Operasi = latest_tindakan; kategori lain tidak menggabung.
- Prioritas kategori (angka kecil = tinggi): Pre Op 1, Pre Kemo 1, Laporan Tindakan 2, Fragmentasi 3; angka 4-6
  placeholder belum dikonfirmasi pengusul. Kunjungan berkategori berprioritas lebih tinggi tidak boleh digabung ke
  kelompok berprioritas lebih rendah.
- Jenis SEP (sep_jenis, nilai sistem): valid = ^\d{4}R\d{7}V\d{6}$; rawat_inap = diawali PASIENRAWATINAP;
  batal = SEP atau keterangan "BATAL"; selain itu tidak_valid.
  PIC dapat override dengan alasan (disimpan terpisah, sep_jenis tidak diubah). Semua logika (filter, dashboard, saran
  fragmentasi, validasi kelompok, tampilan) memakai `sep_efektif`, BUKAN sep_jenis.
- SEP valid yang sama = sudah satu tagihan di SIMRS: tidak digabung manual, tidak masuk saran fragmentasi.
- Jenis layanan exclude_fragmentasi=true dikecualikan dari saran fragmentasi. Kunjungan batal dan rawat inap juga.
- Tanggal rencana: kategori dengan butuh_tanggal_rencana (Pre Kemo, Pre Op, Fragmentasi, Kunjungan Berulang) boleh
  mengisi kunjungan.tanggal_rencana (tidak sebelum tanggal registrasi kunjungan itu). Kunjungan lain dengan No. RM yang sama
  pada tanggal itu (saat import atau saat tanggal diisi) menghasilkan pemberitahuan_rencana (status baru|ditangani|diabaikan).
- Kunjungan berperan 'digabung': kategori dan status klaim tidak boleh diubah lewat PATCH biasa (hanya bila nilainya berbeda).
  Kunjungan 'utama': kategori mengikuti kelompok.
- Di luar lingkup (Fase 2): import file Data Tagihan, tabel tagihan, paket tarif, nilai rupiah di dashboard.
  Kolom `tarif` tetap isian manual opsional.

## Privasi dan keamanan
- Respons, log, dan audit tidak memuat data pasien kecuali endpoint yang memang menampilkannya. Export aman dari formula
  injection dan tercatat di audit. Error API selalu JSON.
- Produksi: APP_DEBUG=false, password seeder tidak dibuat selain lewat SEED_ADMIN_PASSWORD, CORS dari FRONTEND_URL.
- Fitur "hapus semua" hanya bila config('sigapp.allow_delete_all') aktif.

## Deploy (demo)
Backend Docker (FrankenPHP) di Railway, PostgreSQL (Supabase session pooler atau Railway), frontend Vercel.
Port dari variabel PORT, health check /up, LOG_CHANNEL=stderr, tanpa folder tulis permanen.
Variabel penting: APP_KEY (base64 valid), FRONTEND_URL (alamat Vercel persis, dipisah koma, tanpa garis miring akhir),
DB_*, DB_SSLMODE, CACHE_STORE (file untuk demo), BCRYPT_ROUNDS.

## Asumsi belum dikonfirmasi (simpan di config/sigapp.php)
- "Sebulan" pada fragmentasi akut: bulan kalender atau 30 hari (diatur di config('sigapp.fragmentasi_bulan_mode'), default 'kalender').
- Daftar poli rehab yang dikecualikan (config('sigapp.exclude_fragmentasi_default')); urutan prioritas kategori 4-6 (config('sigapp.prioritas_placeholder')).
- [Belum diterapkan di config/kode] IGD dengan tindak lanjut rawat_inap diperlakukan sebagai rawat inap atau tidak (saat ini tindak_lanjut_igd hanya disimpan di detail_json tanpa logika perlakuan khusus).
- [Belum diterapkan di config/kode] Kunjungan batal diimpor dengan label (default) atau dilewati (saat ini kunjungan dengan SEP/catatan 'BATAL' selalu diimpor dengan label sep_jenis = 'batal' tanpa opsi dilewati).