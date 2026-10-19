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
- Lencana (latar/teks): ok #DCF3E8/#0B5A3A (Valid, Selesai, Layak); rawat inap #E8E3F8/#4B2E9A;
  tidak valid #FBE0DC/#9B1C12; abu #E3E8E7/#3F4E58 (Digabung, Tahan); kuning #FCEBC8/#7A4A04 (Belum selesai, peringatan);
  biru #DCEBFA/#0B4F8A (Utama, SEP bersama).
- Token ini didefinisikan SATU kali di konfigurasi Tailwind dan dipakai lewat kelas; jangan menulis hex di komponen.
- Jangan memakai emoji sebagai ikon; pakai ikon lucide-react bila perlu. Kontras teks minimal AA.

## Aturan kode
1. TypeScript strict, tanpa `any`. Tipe response API ada di src/api/types.ts dan dipakai di seluruh aplikasi.
2. Semua panggilan API lewat satu klien (src/api/client.ts). Komponen tidak memanggil fetch langsung.
3. Server state memakai TanStack Query dengan query key terpusat; form memakai React Hook Form + Zod.
4. Teks UI dan pesan error dalam Bahasa Indonesia, tersimpan di satu tempat (src/lib/text.ts) bila dipakai berulang.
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
- GET /kunjungan: per_page maksimal 100; filter sinkron dengan URL (query string); semua filter di bawah ada di API:
  tanggal_dari, tanggal_sampai, jenis_layanan_id, potensi_pending_id, sub_kategori_id, status_kendala_id,
  status_klaim_id, pic_id, sep_jenis, sep_bersama, belum_diisi, q, page, per_page.
- PATCH /kunjungan/{id}: kirim HANYA field yang berubah + `version` terakhir yang diterima. Bila 409, muat ulang baris
  tetapi pertahankan isian pengguna di form.
- Export: GET /export/kunjungan dengan filter aktif, unduh sebagai blob (butuh header Authorization), nama file dari Content-Disposition.

## Aturan bisnis yang harus tampak di UI
- Kunjungan berperan_gabung = 'digabung': kategori, sub-kategori, dan status klaim DIKUNCI
  (teks: "Ubah melalui kelompok tagihan"). Kolom lain tetap bisa diedit.
- Berperan 'utama': kategori dan sub-kategori dikunci sesuai kelompok; status klaim boleh diubah.
- Sub-kategori hanya yang milik kategori terpilih; mengganti kategori mengosongkan sub-kategori.
- Jenis SEP (sep_jenis, memperhitungkan override): valid, rawat_inap, tidak_valid. SEP tidak valid menampilkan aksi "Tandai" (override + alasan wajib).
  SEP bersama (jumlah_kunjungan > 1) ditandai.
- Kategori punya strategi gabung: first_or_highest_tarif, highest_tarif, latest_tindakan; kolom alasan pemilihan kunjungan utama wajib sesuai pesan 422 backend.
- Tidak ada nilai rupiah/tagihan selain kolom tarif opsional. Import file Data Tagihan di luar lingkup (Fase 2).

## Privasi dan larangan
- Data pasien (nama, No. RM, SEP) tidak boleh ada di URL (hanya filter), console.log, atau layanan analitik pihak ketiga.
- Data uji, mock MSW, dan story memakai data fiktif ("Pasien Contoh A"); jangan data pasien asli.
- Jangan menyimpan data pasien di localStorage atau IndexedDB.
- Jangan commit .env; sediakan .env.example (VITE_API_URL=http://localhost:8000/api).
