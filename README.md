# SIGAPP - Backend REST API (Sistem Garap Potensi Pending)

Backend REST API Laravel (Sanctum) untuk **SIGAPP** (Sistem Garap Potensi Pending, klaim BPJS rawat jalan, RS Semen Gresik) sesuai spesifikasi dokumen acuan **PRD SIGAPP v2**.

Data kunjungan diimport dari file export SIMRS (NUHA) untuk memantau, mengelompokkan potensi klaim pending, mengidentifikasi fragmentasi pelayanan, dan memfasilitasi penggabungan tagihan (*bill merging*).

---

## Prasyarat Sistem
* PHP 8.2 atau lebih baru (dengan ekstensi `pdo`, `mbstring`, `openssl`, `zip`, `gd`/`imagick`, `sqlite3` bila menggunakan SQLite)
* Composer 2.x
* Database: SQLite (default lokal/testing) atau MySQL / PostgreSQL (produksi)

---

## Cara Install & Menjalankan

1. **Clone repository & Install dependencies:**
   ```bash
   git clone <repo-url> sigapp
   cd sigapp
   composer install
   ```

2. **Setup Environment:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Pastikan pengaturan database di `.env` sesuai dengan lingkungan Anda. Secara default, koneksi menggunakan SQLite (`database/database.sqlite`).

3. **Migrasi Database:**
   ```bash
   php artisan migrate
   ```

4. **Seeding Data Awal:**
   ```bash
   php artisan db:seed --class=SigappSeeder
   ```
   > **PERINGATAN SEEDER**:
   > Akun bawaan (`admin` dan `rima` dengan kata sandi `password123`) **hanya dibuat pada environment `local` dan `testing`**.
   > Di luar environment tersebut (`production`/`staging`), seeder tidak membuat akun default tanpa variabel lingkungan `SEED_ADMIN_PASSWORD` demi keamanan.

5. **Menjalankan Server Lokal:**
   ```bash
   php artisan serve
   ```

---

## Menjalankan Test Otomatis

Setiap perubahan fitur diuji dengan data sintetis (tanpa menggunakan data pasien asli).

### 1. Menjalankan Test di SQLite (Default)
```bash
php artisan test
```

### 2. Menjalankan Test di PostgreSQL
Pastikan database uji (misalnya `sigapp_test`) telah tersedia pada server PostgreSQL lokal atau Supabase.

**Linux / macOS / Bash:**
```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=sigapp_test DB_USERNAME=postgres DB_PASSWORD=your_password php artisan test
```

**Windows (PowerShell):**
```powershell
$env:DB_CONNECTION="pgsql"; $env:DB_HOST="127.0.0.1"; $env:DB_PORT="5432"; $env:DB_DATABASE="sigapp_test"; $env:DB_USERNAME="postgres"; $env:DB_PASSWORD="your_password"; php artisan test
```

### 3. Catatan Penggunaan Supabase
Bila menghubungkan SIGAPP ke layanan PostgreSQL terkelola Supabase:
1. **Session Pooler (Port 5432)**:
   Gunakan connection string Session Pooler atau direct connection saat menjalankan migrasi database (`php artisan migrate`), karena DDL migration memerlukan state sesi persisten.
2. **Transaction Pooler (Port 6543)**:
   Bila aplikasi production menggunakan Transaction Mode PgBouncer (port 6543), set variabel lingkungan berikut di `.env`:
   ```env
   DB_EMULATE_PREPARES=true
   ```
   Pengaturan ini mengaktifkan `PDO::ATTR_EMULATE_PREPARES` pada koneksi `pgsql`, menghindari error `prepared statement does not exist` saat PgBouncer mengalokasikan koneksi bergantian.
3. **Keamanan & Row Level Security (RLS)**:
   Aktifkan fitur Row Level Security (RLS) pada tabel-tabel data di dashboard Supabase guna membatasi akses langsung dari luar API backend.

---

## Ringkasan Endpoint API

Semua endpoint dilindungi oleh `auth:sanctum` dan middleware `EnsureUserIsActive`, kecuali endpoint login. Semua respon kegagalan validasi menggunakan format JSON standar berbahasa Indonesia.

| Method | Path | Hak Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| **POST** | `/api/auth/login` | Publik | Otentikasi dan penerbitan API Token (Sanctum) |
| **GET** | `/api/auth/me` | Login (Aktif) | Profil pengguna yang sedang login |
| **POST** | `/api/auth/logout` | Login (Aktif) | Mencabut token otentikasi saat ini |
| **GET** | `/api/master/{resource}` | Login (Aktif) | Daftar data master (`jenis-layanan`, `potensi-pending`, `status-kendala`, `status-klaim`, `sub-kategori`) |
| **POST** | `/api/master/{resource}` | Admin PIC | Tambah data master baru |
| **PATCH** | `/api/master/{resource}/{id}` | Admin PIC | Perbarui data master (item sistem dilindungi dari perubahan nama/nonaktif) |
| **POST** | `/api/imports/preview` | Login (Aktif) | Unggah file XLSX/CSV NUHA untuk pratinjau metriks dan anomali |
| **POST** | `/api/imports` | Login (Aktif) | Konfirmasi penyimpanan data kunjungan hasil pratinjau |
| **GET** | `/api/imports` | Login (Aktif) | Riwayat batch import berkas SIMRS |
| **GET** | `/api/kunjungan` | Login (Aktif) | Daftar kunjungan dengan filter lengkap, optimasi Eager Loading, dan pagination |
| **GET** | `/api/kunjungan/{id}` | Login (Aktif) | Detail kunjungan pasien (termasuk status SEP efektif dan riwayat) |
| **PATCH** | `/api/kunjungan/{id}` | Login (Aktif) | Update kolom operasional kunjungan (kendala, PIC, status, dll.) dengan *optimistic locking* (`version`) |
| **GET** | `/api/kunjungan/{id}/riwayat-pasien` | Login (Aktif) | Riwayat kunjungan pasien berdasarkan Nomor RM |
| **POST** | `/api/kunjungan/{id}/sep-override` | Login (Aktif) | Override klasifikasi nomor SEP (`valid_manual` / `rawat_inap_dikecualikan`) disertai alasan |
| **DELETE** | `/api/kunjungan/{id}/sep-override` | Login (Aktif) | Menghapus status override SEP pada kunjungan |
| **POST** | `/api/kelompok-tagihan` | Login (Aktif) | Penggabungan tagihan (*bill merge*) sesuai strategi kategori dan prioritas PRD v2 |
| **GET** | `/api/kelompok-tagihan/{id}` | Login (Aktif) | Detail kelompok tagihan beserta daftar anggota |
| **PATCH** | `/api/kelompok-tagihan/{id}` | Login (Aktif) | Perbarui anggota/kunjungan utama kelompok (memulihkan anggota yang dilepas) |
| **DELETE** | `/api/kelompok-tagihan/{id}` | Login (Aktif) | Urai (*dissolve*) kelompok tagihan dan pulihkan status seluruh anggota |
| **GET** | `/api/saran-fragmentasi` | Login (Aktif) | Deteksi potensi fragmentasi rawat jalan (jarak antar poli $\le 7$ hari kalender atau frekuensi bulanan $\ge 3$) |
| **GET** | `/api/dashboard/ringkasan` | Login (Aktif) | Agregasi dashboard berbasis SQL GROUP BY portabel (tanpa nilai rupiah) |
| **GET** | `/api/dashboard/tren` | Login (Aktif) | Tren bulanan kasus potensi pending |
| **GET** | `/api/export/kunjungan` | Login (Aktif) | Export data kunjungan ke Excel XLSX dengan proteksi *formula injection* |
| **GET** | `/api/users/options` | Login (Aktif) | Daftar pengguna aktif untuk dropdown PIC (memuat `id`, `name`, `no_whatsapp`) |
| **GET** | `/api/users` | Admin PIC | Daftar pengguna sistem (memuat `id`, `name`, `username`, `role`, `no_whatsapp`, `is_active`) |
| **POST** | `/api/users` | Admin PIC | Tambah pengguna baru (menerima `name`, `username`, `password`, `role`, `no_whatsapp`) |
| **PATCH** | `/api/users/{id}` | Admin PIC | Ubah data pengguna (nama, role, password, `no_whatsapp`) |
| **PATCH** | `/api/users/{id}/status` | Admin PIC | Aktifkan / Nonaktifkan status akun pengguna |
| **GET** | `/api/audit-log` | Admin PIC | Daftar jejak audit aktivitas sistem dengan filter entitas, aksi, dan rentang tanggal (nomor WhatsApp tersimpan masked) |

---

## Konfigurasi Sistem (`config/sigapp.php`)

| Kunci Konfigurasi | Nilai Bawaan | Deskripsi |
| :--- | :--- | :--- |
| `export_max_rows` | `20000` | Batas maksimum baris data yang diexport ke format XLSX |
| `exclude_fragmentasi_default` | `['Hemodialisa', 'Fisioterapi', 'Terapi Wicara', 'Okupasi Terapi', 'Rehab Medik']` | Daftar nama jenis layanan yang secara otomatis diset `exclude_fragmentasi = true` saat dibuat oleh import |
| `fragmentasi_batas_hari` | `7` | Ambang batas selisih hari kalender untuk deteksi klaster fragmentasi antar poliklinik |
| `fragmentasi_min_kunjungan` | `3` | Ambang batas frekuensi kunjungan pasien dalam sebulan |
| `fragmentasi_bulan_mode` | `'kalender'` | Mode penentuan periode sebulan untuk deteksi frekuensi: `'kalender'` (bulan kalender) atau `'rolling_30'` (30 hari bergerak) |
| `fragmentasi_max_hari` | `92` | Rentang maksimal pencarian saran fragmentasi dalam hari |
| `prioritas_placeholder` | `['Kunjungan Berulang' => 4, 'Penunjang Tidak Lengkap' => 5, 'Maladministrasi' => 6]` | Konfigurasi angka urutan prioritas kategori yang belum dikonfirmasi |

> **Catatan Algoritma Saran Fragmentasi Jarak**:
> Pembentukan klaster jarak fragmentasi bersifat beruntun (*consecutive*), di mana setiap kunjungan berurutan pada pasien yang sama dengan selisih tanggal kalender (`startOfDay`) $\le$ `batas_hari` akan dirangkai ke dalam satu klaster beruntun. Klaster hanya disarankan jika melibatkan minimal 2 poliklinik/jenis layanan yang berbeda.

---

## Asumsi Bisnis yang Belum Dikonfirmasi Pengusul (PRD v2)

Hal-hal berikut diatur secara fleksibel melalui konfigurasi [`config/sigapp.php`](file:///f:/KULI-AHH/MAGANG/sigapp/config/sigapp.php) dan memerlukan konfirmasi pengusul untuk tahap operasional rumah sakit:
1. **Definisi "Sebulan" pada Fragmentasi Penyakit Akut**:
   * Diatur pada `sigapp.fragmentasi_bulan_mode`.
   * Pilihan: bulan kalender (`'kalender'`) atau jendela 30 hari berjalan (`'rolling_30'`). Default sistem saat ini adalah `'kalender'`.
2. **Daftar Poli Terapi / Rehabilitasi yang Dikecualikan dari Fragmentasi**:
   * Diatur pada `sigapp.exclude_fragmentasi_default`.
   * Layanan default: *Hemodialisa*, *Fisioterapi*, *Terapi Wicara*, *Okupasi Terapi*, dan *Rehab Medik*. Admin PIC dapat mengubah status `exclude_fragmentasi` per jenis layanan melalui API Master Data.
3. **Urutan Prioritas Kategori 4–6**:
   * Prioritas 1–3 telah dikonfirmasi (1: Pre Operasi & Pre Kemoterapi, 2: Laporan Tindakan, 3: Fragmentasi).
   * Prioritas 4–6 saat ini menggunakan asumsi placeholder: Kunjungan Berulang (4), Penunjang Tidak Lengkap (5), dan Maladministrasi (6).
