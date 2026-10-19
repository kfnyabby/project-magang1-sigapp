# SIGAPP Web (Frontend)

Aplikasi Web Single Page Application (SPA) **SIGAPP** (Sistem Garap Potensi Pending) untuk RS Semen Gresik.
Aplikasi ini digunakan oleh tim verifikator klaim BPJS rawat jalan untuk memantau kunjungan, mengidentifikasi potensi pending, menggabungkan tagihan (fragmentasi, kunjungan berulang, tindakan), menandai override SEP, mengunggah data export SIMRS (NUHA), serta mengelola data master dan akun verifikator.

---

## 🛠️ Teknologi & Stack

- **Framework**: React 18 + Vite + TypeScript (Strict)
- **Routing**: React Router v6 (Lazy loading & code splitting per rute)
- **State & Server Cache**: TanStack Query (React Query v5)
- **Form Management**: React Hook Form + Zod validation
- **Styling**: Tailwind CSS + Desain Token Konsisten RS Semen Gresik
- **Visualisasi**: Recharts (Dashboard kuantitas kasus & tren bulanan)
- **Pengujian**: Vitest + Testing Library + Mock Service Worker (MSW)
- **Ikonografi & Tipografi**: Lucide React + IBM Plex Sans

---

## 🚀 Cara Menjalankan

### 1. Persyaratan Sistem
- Node.js versi 18.x atau lebih baru
- npm versi 9.x atau lebih baru

### 2. Instalasi Dependensi
```bash
cd sigapp-web
npm install
```

### 3. Konfigurasi Lingkungan (`.env`)
Salin file `.env.example` menjadi `.env`:
```bash
cp .env.example .env
```
Isi variabel `VITE_API_URL` sesuai endpoint API backend Laravel:
```env
VITE_API_URL=http://localhost:8000/api
```

### 4. Menjalankan Server Pengembangan
```bash
npm run dev
```
Aplikasi akan berjalan di `http://localhost:5173`.

### 5. Pengujian (Testing)
Menjalankan seluruh rangkaian tes otomatis:
```bash
npm test
```
Menjalankan tes tertentu:
```bash
npm test src/features/dashboard/__tests__/DashboardPage.test.tsx
npm test src/test/privacy.test.ts
```

### 6. Pengecekan Linting
```bash
npm run lint
```

### 7. Build Produksi
```bash
npm run build
```
Hasil build terkompilasi dalam direktori `dist/` dengan pemisahan chunk kode (*code-splitting*) otomatis untuk performa maksimal.

---

## 📁 Struktur Direktori

```text
sigapp-web/
├── src/
│   ├── api/                 # Klien API, penanganan error, endpoint, dan definisi tipe data
│   │   ├── client.ts        # Fetch wrapper dengan interceptor token dan error 401/403/409/422/429
│   │   ├── endpoints.ts     # Pemetaan fungsi pemanggil endpoint REST API
│   │   └── types.ts         # Kontrak tipe TypeScript lengkap
│   ├── components/          # Komponen UI bersama dan layout
│   │   ├── layout/          # AppLayout, RouteGuards, ErrorBoundary, NetworkStatusBanner
│   │   └── ui/              # Badge varian token, Toast notifikasi
│   ├── context/             # AuthContext (autentikasi Sanctum & sesi profil)
│   ├── features/            # Modul fitur aplikasi
│   │   ├── admin/           # Master Data (5 tab), Akun PIC, dan Audit Log
│   │   ├── auth/            # Halaman Login
│   │   ├── dashboard/       # Dashboard ringkasan (6 kartu angka, grafik batang & tren Recharts)
│   │   ├── fragmentasi/     # Rekomendasi Saran Fragmentasi (Jarak 7 hari & Frekuensi bulanan)
│   │   ├── imports/         # Import export SIMRS NUHA (.xlsx & .csv) dan riwayat import
│   │   ├── kunjungan/       # Tabel Kasus, Drawer Edit, Override SEP, Dialog Gabung Tagihan
│   │   └── misc/            # Halaman 404 (NotFound) dan 403 (Forbidden)
│   ├── lib/                 # Utilitas format (Rupiah, tanggal), token auth, query-keys, accessibility
│   ├── routes/              # Peta routing SPA dengan lazy loading & Suspense
│   └── test/                # Konfigurasi MSW server dan tes kepatuhan privasi data
├── tailwind.config.js       # Definisi token desain (warna ink, teal, sidebar, badge variants)
└── package.json
```

---

## 🗺️ Peta Halaman & Hak Akses

| URL Rute | Halaman / Fitur | Hak Akses | Keterangan |
|---|---|---|---|
| `/login` | Login | Publik | Autentikasi akun PIC menggunakan username & password |
| `/` atau `/kasus` | Tabel Kasus Kunjungan | PIC & Admin PIC | Filter periode/kategori/SEP, pencarian debounced, drawer edit kasus, override SEP, export Excel |
| `/import` | Import NUHA | PIC & Admin PIC | Upload file export SIMRS (.xlsx / .csv), validasi header, metrik pratinjau, konfirmasi simpan |
| `/saran-fragmentasi`| Saran Fragmentasi | PIC & Admin PIC | Deteksi jarak ≤ 7 hari dan frekuensi bulanan, pembuatan kelompok tagihan langsung |
| `/dashboard` | Dashboard Kuantitas | PIC & Admin PIC | 6 kartu metrik, bar chart kategori/sub-kategori/klaim/PIC, tren 6 bulan (tanpa nilai rupiah) |
| `/admin/master-data`| Master Data | **Khusus Admin PIC** | 5 tab (Jenis Layanan, Potensi Pending, Sub-kategori, Status Kendala, Status Klaim); item sistem terkunci |
| `/admin/users` | Akun PIC | **Khusus Admin PIC** | Tambah akun, ubah role, reset password, aktivasi/deaktivasi (pencegahan aksi akun sendiri) |
| `/admin/audit-log` | Audit Log | **Khusus Admin PIC** | Riwayat kronologis aktivitas sistem dengan expandable diff viewer nilai lama vs nilai baru |

---

## 🌐 Catatan Deploy Statis

Frontend SIGAPP dibangun sebagai Static Single Page Application (SPA). Saat di-deploy ke web server (Nginx, Apache, Caddy, atau S3/CloudFront), pastikan konfigurasi berikut diterapkan:

### 1. Fallback URL ke `index.html` (HTML5 History API)
Karena React Router menggunakan browser routing, semua rute yang diakses langsung atau di-refresh harus diarahkan kembali ke `index.html`.

**Contoh Konfigurasi Nginx:**
```nginx
server {
    listen 80;
    server_name sigapp.rs-semengresik.co.id;
    root /var/www/sigapp-web/dist;
    index index.html;

    location / {
        try_files $uri $uri/ /index.html;
    }

    # Cache file aset statis dengan hash
    location ~* \.(?:css|js|woff2?|svg|png|jpg)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
}
```

**Contoh Konfigurasi Apache (`.htaccess`):**
```apache
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteBase /
  RewriteRule ^index\.html$ - [L]
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteCond %{REQUEST_FILENAME} !-d
  RewriteRule . /index.html [L]
</IfModule>
```

### 2. Pengaturan `VITE_API_URL`
Pastikan variabel `VITE_API_URL` telah diatur sebelum menjalankan `npm run build`:
```bash
export VITE_API_URL=https://sigapp-api.rs-semengresik.co.id/api
npm run build
```

### 3. Konfigurasi CORS pada Backend Laravel
Agar frontend dapat berkomunikasi dengan backend, pastikan domain frontend didaftarkan pada konfigurasi backend Laravel:
1. File `.env` backend:
   ```env
   FRONTEND_URL=http://localhost:5173,https://sigapp.rs-semengresik.co.id
   ```
2. File `config/cors.php`:
   ```php
   'paths' => ['api/*', 'sanctum/csrf-cookie'],
   'allowed_origins' => explode(',', env('FRONTEND_URL', 'http://localhost:5173')),
   'supports_credentials' => true,
   ```

---

## 💬 Fitur Integrasi WhatsApp PIC

Aplikasi menyediakan kemudahan koordinasi antar-verifikator/PIC potensi pending melalui integrasi tautan langsung ke WhatsApp Web / WhatsApp Desktop:

1. **Akses Cepat dari Tabel Kasus & Drawer Edit**:
   - Pada kolom PIC di **Tabel Kasus**, nama PIC yang memiliki nomor WhatsApp terdaftar (dan bukan akun milik sendiri) ditampilkan sebagai tautan berwarna *teal* dengan ikon `MessageCircle`.
   - Mengklik tautan akan membuka WhatsApp di tab baru (`target="_blank" rel="noopener noreferrer"`) tanpa memicu pembukaan drawer edit baris (`e.stopPropagation()`).
   - Pada **Drawer Edit Kasus**, tautan serupa (*"Chat WhatsApp {nama}"*) ditampilkan tepat di bawah dropdown pilihan PIC.
   - Bila nomor WhatsApp belum diisi, nama ditampilkan sebagai teks biasa dengan tooltip bantu *"Nomor WhatsApp belum diisi"*.

2. **Format Pesan Standar & Perlindungan Privasi Pasien**:
   - Teks pesan disusun otomatis menggunakan format ramah:
     > *"Halo {namaPic}, saya {namaPengirim} dari SIGAPP. Mohon dibantu tindak lanjut kasus potensi pending yang tercatat atas nama Anda."*
   - **Kepatuhan Privasi Medis**: Fungsi perangkai pesan secara ketat **HANYA** menerima nama PIC dan nama pengirim. Nomor Rekam Medis (No. RM), nama pasien, nomor SEP, dan ID kunjungan **TIDAK PERNAH** dimasukkan ke dalam teks pesan WhatsApp maupun URL query string.

3. **Pengelolaan Nomor WhatsApp (Admin PIC)**:
   - Admin PIC dapat mengisi atau memperbarui nomor WhatsApp verifikator melalui menu **Akun PIC** (`/admin/users`).
   - Input nomor mendukung berbagai format lokal (misal `0812-3456-7890` atau `+62812...`) yang secara otomatis dinormalisasi oleh backend menjadi format internasional `628...`.
   - Kolom tabel akun menampilkan nomor WhatsApp secara utuh hanya untuk peran Admin PIC.

4. **⚠️ Catatan Jaringan Rumah Sakit**:
   - Fitur ini menggunakan skema tautan resmi `https://wa.me/{nomor}?text={pesan}`.
   - Agar tautan dapat berfungsi optimal di workstation verifikator, pastikan domain `wa.me`, `web.whatsapp.com`, dan subdomain terkait telah diizinkan (*whitelisted*) pada firewall, gateway proxy, atau filter konten jaringan internal RS Semen Gresik.

---

## 🔒 Privasi dan Keamanan Pasien

Sesuai aturan keamanan dan kepatuhan data medis (PRD v2 & AGENTS.md):
1. **Tidak Ada Data Pasien di URL**: Parameter query string hanya memuat ID kategori/layanan, rentang tanggal, status, dan teks pencarian umum. Nama pasien, No. RM, dan NIK tidak pernah diserialisasi ke dalam URL.
2. **Pesan WhatsApp Tanpa Data Medis Pasien**: Koordinasi via WhatsApp hanya membawa identitas PIC tujuan dan pengirim; tidak ada data klinis maupun identitas pasien.
3. **Tanpa Storage Tidak Aman**: Data pasien tidak pernah disimpan di `localStorage` maupun `IndexedDB`. Sesi browser di `sessionStorage` hanya menyimpan token JWT dan profil akun yang sedang login.
4. **Pembersihan Log Konsol**: Kode sumber produksi bebas dari `console.log`.
5. **Validasi & Sanitasi Formula**: Nilai ekspor dan input formulir disanitasi terhadap potensi injeksi formula Excel (`=`, `+`, `-`, `@`).

