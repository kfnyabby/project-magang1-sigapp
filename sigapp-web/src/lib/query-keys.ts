import { KunjunganFilterParams } from '@/api/types';

export const queryKeys = {
  kunjungan: {
    all: ['kunjungan'] as const,
    list: (filters: KunjunganFilterParams) => ['kunjungan', 'list', filters] as const,
    detail: (id: number) => ['kunjungan', 'detail', id] as const,
    riwayatPasien: (id: number) => ['kunjungan', 'riwayat-pasien', id] as const,
  },
  kelompokTagihan: {
    detail: (id: number) => ['kelompok-tagihan', id] as const,
  },
  saranFragmentasi: {
    list: (params: { tanggal_dari: string; tanggal_sampai: string; mode?: string }) =>
      ['saran-fragmentasi', params] as const,
  },
  master: {
    resource: (name: string) => ['master', name] as const,
    usersOptions: ['master', 'users-options'] as const,
  },
  imports: {
    history: ['imports', 'history'] as const,
    previewBaris: (token: string, params?: Record<string, unknown>) =>
      ['imports', 'preview-baris', token, params] as const,
  },
  dashboard: {
    ringkasan: (params?: { bulan?: string; tanggal_dari?: string; tanggal_sampai?: string }) =>
      ['dashboard', 'ringkasan', params] as const,
    tren: (params?: { dari?: string; sampai?: string; bulan?: string }) =>
      ['dashboard', 'tren', params] as const,
  },
  adminMaster: {
    all: ['admin', 'master'] as const,
    resource: (name: string, params?: Record<string, unknown>) =>
      ['admin', 'master', name, params] as const,
  },
  adminUsers: {
    all: ['admin', 'users'] as const,
  },
  adminAudit: {
    list: (params?: Record<string, unknown>) => ['admin', 'audit-log', params] as const,
  },
  pemberitahuan: {
    all: ['pemberitahuan'] as const,
    list: (params?: Record<string, unknown>) => ['pemberitahuan', 'list', params] as const,
    ringkasan: (params?: Record<string, unknown>) => ['pemberitahuan', 'ringkasan', params] as const,
  },
};

