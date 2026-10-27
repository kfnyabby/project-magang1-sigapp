# SIGAPP Web - Aturan Proyek untuk Agent

## Gambaran
SPA React untuk SIGAPP (Sistem Garap Potensi Pending, klaim BPJS rawat jalan, RS Semen Gresik).
Memanggil REST API Laravel (Sanctum, token Bearer). Pengguna: 5 PIC, salah satunya Admin PIC
(role: pic | admin_pic), diakses dari jaringan internal RS. Bahasa UI: Indonesia.
Acuan tampilan: docs/mockup/ (1 Tabel Kasus, 2 Dialog Gabung Tagihan, 3 Drawer Edit,
4 Import, 5 Saran Fragmentasi). Dashboard dan Master Data tidak punya mockup: ikuti token dan pola yang sama.

## Stack (jangan ganti atau menambah library tanpa bertanya)
React 18 + Vite + TypeScript (strict), React Router, TanStack Query, TanStack Table,
React Hook Form + Zod, Tailwind CSS + shadcn/ui, Recharts, Vitest + Testing Library + MSW.

## Perintah
npm run dev | npm run build | npm run lint | npm run test (semua wajib lulus sebelum tugas selesai)

## Struktur
src/api (client, endpoints, tipe), src/features/<fitur>, src/components (ui, layout),
src/lib (format, auth, query-keys), src/routes. Satu fitur = satu folder berisi halaman, komponen, hook, test.

## Desain (wajib konsisten dengan mockup)
- Font: IBM Plex Sans (400/500/600), ukuran dasar 13px. Sudut: 6px (kontrol), 8px (kartu).
- Warna: ink #14202B, teal (aksi utama) #0F766E, sidebar #0E2A2B, latar #F4F6F5, garis #D5DDDB / #B9C4C2,
  header tabel #EEF2F1, teks sekunder #4A5B66.
- Lencana (latar/teks): ok #DCF3E8/#0B5A3A (Valid, Selesai, Layak); inap #E8E3F8/#4B2E9A (Rawat inap);
  bad #FBE0DC/#9B1C12 (Tidak valid); gray #E3E8E7/#3F4E58 (Digabung, Tahan, Batal); amb #FCEBC8/#7A4A04 (Belum selesai, peringatan);
  blue #DCEBFA/#0B4F8A (Utama, SEP bersama).
- Token ini didefinisikan SATU kali di konfigurasi Tailwind (badge.ok, badge.inap, badge.bad, badge.gray, badge.amb, badge.blue)
  dan dipakai lewat varian komponen Badge (<Badge variant="ok|inap|bad|gray|amb|blue">); jangan menulis hex di komponen.
- Jangan memakai emoji sebagai ikon; pakai ikon lucide-react bila perlu. Kontras teks minimal AA.

## Aturan kode
1. TypeScript strict, tanpa `any`. Tipe response API ada di src/api/types.ts dan dipakai di seluruh aplikasi.
2. Semua panggilan API lewat satu klien (src/api/client.ts). Komponen tidak memanggil fetch langsung.
3. Server state memakai TanStack Query dengan query key terpusat; form memakai React Hook Form + Zod.
4. Teks UI dan pesan error dalam Bahasa Indonesia.
5. Setiap fitur baru punya test (Vitest + Testing Library; panggilan API di-mock dengan MSW).
6. Aksesibilitas dasar: label pada input, fokus terlihat, dialog dapat ditutup dengan Esc, tabel punya header semantik.
7. Akhiri tiap tugas dengan ringkasan: file diubah, keputusan, hal ambigu. Jangan menebak aturan bisnis: tanyakan.

## Kontrak API
- Base URL dari env VITE_API_URL. Header: Accept: application/json; Authorization: Bearer {token}.
- Token disimpan di sessionStorage (bukan localStorage). 401 -> hapus token dan ke /login. 403 -> halaman "tidak punya akses".
  429 (login) -> tampilkan pesan tunggu. Menu admin hanya untuk role admin_pic, tetapi backend tetap penegak aturan.
- 422: { message, errors: { field: [pesan] } } -> petakan ke field form. 409: { message } -> konflik versi atau data tergabung.
  410 -> pratinjau import kedaluwarsa. 403 pada konfirmasi import -> pratinjau milik pengguna lain.
- Tanggal dari API (mis. "2026-10-06 17:35") diperlakukan sebagai waktu lokal RS tanpa konversi zona waktu;
  tampilkan format id-ID ("06 Okt 2026 17:35").
- Filter GET /kunjungan: disinkronkan dengan URL lewat hook useKunjunganFilters (tanggal_dari, tanggal_sampai,
  jenis_layanan_id, potensi_pending_id, sub_kategori_id, status_kendala_id, status_klaim_id, pic_id, sep_jenis,
  sep_bersama, belum_diisi, peran_gabung, kelompok_id, import_batch_id, q, page, per_page maks 100).
  Kontrol di KunjunganFilterBar mencakup: rentang tanggal, jenis layanan, kategori, sub-kategori, status klaim,
  status kendala, PIC, jenis SEP (valid/rawat_inap/tidak_valid/batal), kontrol SEP bersama (semua/ya/tidak), toggle belum diisi,
  lencana import_batch_id (dengan tombol hapus), pemilih per_page (25/50/100), dan pencarian q. Paginasi page ada di footer
  tabel kasus.
- PATCH /kunjungan/{id}: kirim HANYA field yang berubah + `version` terakhir yang diterima. Bila 409, muat ulang baris
  tetapi pertahankan isian pengguna di form.
- Export: GET /export/kunjungan dengan filter aktif, unduh sebagai blob (butuh header Authorization), nama file dari Content-Disposition.

## Import
- Sumber: 4 file casemix (Rawat Jalan, Fisioterapi, IGD, Hemodialisa). Fitur ada di src/features/imports/ (ImportPage).
  Halaman Import menerima beberapa file sekaligus (maks 6), satu tab per file berlabel jenis_sumber, pratinjau LENGKAP dari
  GET /imports/preview/{token}/baris (Tanggal, No. RM, Nama, JK/Umur, Layanan, DPJP, Asuransi, SEP, Keterangan, Status baris,
  Alasan; filter status, cari, halaman).
- Konfirmasi semua file sekaligus lewat POST /imports/batch. Tangani 410 (kedaluwarsa), 403 (pratinjau milik pengguna lain),
  422 (kolom/format tidak sesuai).
- Baris berstatus ditolak_asuransi dan error tampil dengan alasan dan tidak ikut disimpan.
- PIC data import: default = user yang mengunggah. Admin PIC dapat memilih PIC per file (pic_id dan pic_per_token pada
  POST /imports/batch; pic_id pada POST /imports). Hanya user aktif; PIC biasa selalu dirinya (backend menolak selainnya, 403).
  diinput_oleh_id tetap pengunggah. Baris yang dilewati (sudah ada) tidak berubah PIC-nya.

## Aturan bisnis yang harus tampak di UI
- Kunjungan berperan_gabung = 'digabung': kategori, sub-kategori, status klaim DIKUNCI ("Ubah melalui kelompok tagihan").
  'utama': kategori dan sub-kategori dikunci; status klaim boleh diubah. Kirim hanya field yang berubah.
- Label SEP SELALU dari `sep_efektif` lewat komponen tunggal SepBadge (jangan membaca sep_jenis di komponen tampilan).
  Nilai: valid, rawat_inap, batal, tidak_valid. Bila `sep_ditandai`, tambahkan keterangan "ditandai" + tooltip dari sep_override.
  "Tandai" hanya bila sep_efektif = tidak_valid dan belum ada override; bila ada override tampilkan "Ubah/Batalkan".
- Tanggal rencana: input tanggal di bawah Kendala hanya bila kategori terpilih butuh_tanggal_rencana (Pre Kemo, Pre Op,
  Fragmentasi, Kunjungan Berulang). Bila respons PATCH memuat pemberitahuan_baru > 0, tampilkan dialog untuk membuat kelompok.
  Halaman /pemberitahuan dan lencana jumlah baru di sidebar.
- Detail kelompok menampilkan ringkasan kelompok, tabel anggota lengkap, dan riwayat perubahan.
- Tidak ada nilai rupiah/tagihan selain kolom tarif opsional. Import file Data Tagihan di luar lingkup (Fase 2).

## Privasi dan larangan
- Data pasien (nama, No. RM, SEP) tidak boleh ada di URL (hanya filter), console.log, atau layanan analitik pihak ketiga.
- Data uji, mock MSW, dan story memakai data fiktif ("Pasien Contoh A"); jangan data pasien asli.
- Jangan menyimpan data pasien di localStorage atau IndexedDB.
- Jangan commit .env; sediakan .env.example (VITE_API_URL=http://localhost:8000/api).
