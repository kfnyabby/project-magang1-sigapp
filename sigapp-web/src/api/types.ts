export type UserRole = 'pic' | 'admin_pic';

export interface User {
  id: number;
  name: string;
  username?: string;
  role: UserRole;
  is_active?: boolean;
}

export interface AuthLoginResponse {
  token: string;
  user: User;
}

export type AuthMeResponse = User & { user?: User };

export interface ApiValidationErrorPayload {
  message: string;
  errors: Record<string, string[]>;
}

export interface ApiErrorPayload {
  message: string;
  errors?: Record<string, string[]>;
  kolom_hilang?: string[];
}

export interface UserOption {
  id: number;
  name: string;
  no_whatsapp?: string | null;
}

export interface UserOptionsResponse {
  data: UserOption[];
}

export interface MasterItem {
  id: number;
  nama: string;
  is_active?: boolean;
  aktif?: boolean;
  is_system?: boolean;
  kode?: string | null;
  potensi_pending_id?: number;
  potensi_pending?: { id: number; nama: string } | null;
  prioritas?: number;
  ada_gabung?: boolean;
  strategi_gabung?: string | null;
  exclude_fragmentasi?: boolean;
  is_kemo?: boolean;
  warna?: string | null;
}

export interface MasterListResponse {
  data: MasterItem[];
}

export interface Kunjungan {
  id: number;
  id_kunjungan_simrs: number;
  tgl_registrasi: string | null;
  no_rm: string;
  nama_pasien: string;
  jenis_layanan: {
    id: number;
    nama: string;
    exclude_fragmentasi: boolean;
  } | null;
  no_sep: string | null;
  sep_valid: boolean;
  sep_jenis: 'valid' | 'rawat_inap' | 'tidak_valid';
  sep_override: {
    status: string;
    alasan: string;
    oleh: string | null;
    pada: string | null;
  } | null;
  sep_bersama: {
    jumlah_kunjungan: number;
  };
  potensi_pending: {
    id: number;
    nama: string;
  } | null;
  sub_kategori: {
    id: number;
    nama: string;
  } | null;
  kendala: string | null;
  tindak_lanjut: string | null;
  status_kendala: {
    id: number;
    nama: string;
  } | null;
  status_klaim: {
    id: number;
    nama: string;
  } | null;
  pic: {
    id: number;
    name: string;
    no_whatsapp?: string | null;
  } | null;
  kelompok_id: number | null;
  peran_gabung: 'utama' | 'digabung' | null;
  kelompok?: {
    id: number;
    potensi_pending: {
      id: number;
      nama: string;
    } | null;
    strategi_gabung: string | null;
    kunjungan_utama_id: number;
    alasan_pemilihan_utama: string | null;
  } | null;
  tarif: number | null;
  version: number;
}

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
}

export interface KunjunganListResponse {
  data: Kunjungan[];
  meta: PaginationMeta;
}

export interface KunjunganFilterParams {
  tanggal_dari?: string;
  tanggal_sampai?: string;
  jenis_layanan_id?: string;
  potensi_pending_id?: string;
  sub_kategori_id?: string;
  status_klaim_id?: string;
  status_kendala_id?: string;
  pic_id?: string;
  sep_jenis?: string;
  sep_bersama?: string;
  belum_diisi?: string;
  peran_gabung?: string;
  kelompok_id?: string;
  q?: string;
  page?: number;
  per_page?: number;
}

export interface ImportPreviewRow {
  id_kunjungan_simrs: number;
  tgl_registrasi: string;
  no_rm: string;
  jenis_layanan: string;
  sep_jenis: 'valid' | 'rawat_inap' | 'tidak_valid';
}

export interface ImportPreviewResponse {
  preview_token: string;
  total_baris: number;
  baris_baru: number;
  baris_sudah_ada: number;
  baris_bukan_bpjs: number;
  duplikat_dalam_file: number;
  baris_error: number;
  sep: {
    valid: number;
    rawat_inap: number;
    tidak_valid: number;
  };
  sep_bersama: {
    jumlah_sep: number;
    jumlah_kunjungan: number;
  };
  jenis_layanan_baru: string[];
  contoh_baris: ImportPreviewRow[];
}

export interface ImportConfirmResponse {
  batch_id: number;
  baris_diimport: number;
  baris_dilewati: number;
  total_baris: number;
}

export interface ImportHistoryItem {
  id: number;
  nama_file: string;
  jumlah_baru: number;
  jumlah_dilewati: number;
  diimport_oleh: string | null;
  created_at: string;
}

export interface ImportHistoryResponse {
  data: ImportHistoryItem[];
}

export interface RiwayatPasienItem {
  id: number;
  tgl_registrasi: string | null;
  no_rm?: string;
  nama_pasien?: string;
  jenis_layanan: string | null;
  no_sep?: string | null;
  sep_jenis?: 'valid' | 'rawat_inap' | 'tidak_valid';
  sep_efektif?: 'valid' | 'rawat_inap' | 'tidak_valid';
  status_klaim: string | null;
  kelompok_id: number | null;
  tarif?: number | null;
  potensi_pending?: {
    id: number;
    nama: string;
    prioritas: number;
  } | null;
}

export interface RiwayatPasienResponse {
  no_rm: string;
  nama_pasien?: string;
  data: RiwayatPasienItem[];
}

export interface KelompokAnggotaItem {
  id: number;
  peran_gabung: 'utama' | 'digabung';
  status_klaim?: string | null;
  jenis_layanan?: string | null;
  tgl_registrasi?: string | null;
}

export interface KelompokTagihanDetail {
  id: number;
  potensi_pending: string | null;
  potensi_pending_id?: number;
  strategi_gabung?: string | null;
  kunjungan_utama_id: number;
  alasan_pemilihan_utama: string | null;
  catatan: string | null;
  dibuat_oleh?: string | null;
  anggota: KelompokAnggotaItem[];
}

export interface CreateKelompokPayload {
  potensi_pending_id: number;
  kunjungan_utama_id: number;
  kunjungan_ids: number[];
  alasan_pemilihan_utama?: string | null;
  catatan?: string | null;
}

export interface UpdateKelompokPayload {
  kunjungan_utama_id: number;
  kunjungan_ids: number[];
  alasan_pemilihan_utama?: string | null;
  catatan?: string | null;
}

export interface SaranKunjunganItem {
  id: number;
  tgl_registrasi: string;
  jenis_layanan: string | null;
  no_sep: string | null;
  tarif: number | null;
}

export interface SaranFragmentasiItem {
  no_rm: string;
  nama_pasien: string;
  jenis: 'jarak_7_hari' | 'frekuensi_bulanan';
  sub_kategori_saran?: {
    id: number;
    nama: string;
  } | null;
  kunjungan_ke_3_dst?: number[];
  kunjungan: SaranKunjunganItem[];
}

export interface SaranFragmentasiDikecualikan {
  jenis_layanan: number;
  sep_sama: number;
  rawat_inap: number;
  sudah_tergabung: number;
}

export interface SaranFragmentasiResponse {
  data: SaranFragmentasiItem[];
  dikecualikan: SaranFragmentasiDikecualikan;
}

export interface DashboardSepSummary {
  valid: number;
  rawat_inap: number;
  tidak_valid: number;
}

export interface DashboardItemJumlah {
  nama: string;
  jumlah: number;
}

export interface DashboardSubKategoriJumlah {
  kategori: string;
  nama: string;
  jumlah: number;
}

export interface DashboardRingkasanResponse {
  periode: string;
  total_kunjungan: number;
  total_kasus_pending: number;
  total_digabung: number;
  sep: DashboardSepSummary;
  belum_diisi: number;
  per_potensi_pending: DashboardItemJumlah[];
  per_sub_kategori: DashboardSubKategoriJumlah[];
  per_status_klaim: DashboardItemJumlah[];
  per_jenis_layanan: DashboardItemJumlah[];
  per_pic: DashboardItemJumlah[];
}

export interface DashboardTrenItem {
  bulan: string;
  potensi_pending: string;
  jumlah: number;
}

export interface DashboardTrenResponse {
  data: DashboardTrenItem[];
}

export interface UserAccount {
  id: number;
  name: string;
  username: string;
  role: UserRole;
  no_whatsapp?: string | null;
  is_active: boolean;
}

export interface UserListResponse {
  data: UserAccount[];
}

export interface CreateUserPayload {
  name: string;
  username: string;
  password: string;
  role: UserRole;
  no_whatsapp?: string | null;
}

export interface UpdateUserPayload {
  name?: string;
  role?: UserRole;
  password?: string;
  no_whatsapp?: string | null;
}

export interface UpdateUserStatusPayload {
  is_active: boolean;
}

export interface AuditLogItem {
  id: number;
  user: string;
  entitas: string;
  entitas_id: number;
  aksi: string;
  nilai_lama: Record<string, unknown> | null;
  nilai_baru: Record<string, unknown> | null;
  created_at: string;
}

export interface AuditLogListResponse {
  data: AuditLogItem[];
  meta: PaginationMeta;
}

export interface AuditLogFilterParams {
  entitas?: string;
  entitas_id?: string;
  aksi?: string;
  user_id?: string;
  dari?: string;
  sampai?: string;
  page?: number;
  per_page?: number;
}

