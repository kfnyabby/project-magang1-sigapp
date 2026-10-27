import { apiClient } from './client';
import {
  Kunjungan,
  KunjunganFilterParams,
  KunjunganListResponse,
  MasterItem,
  MasterListResponse,
  UserOption,
  UserOptionsResponse,
  ImportPreviewResponse,
  ImportPreviewBarisResponse,
  BatchConfirmResponse,
  ImportConfirmResponse,
  ImportHistoryItem,
  ImportHistoryResponse,
  ImportDampakResponse,
  DeleteImportResponse,
  RiwayatPasienResponse,
  KelompokTagihanDetail,
  CreateKelompokPayload,
  UpdateKelompokPayload,
  SaranFragmentasiResponse,
  DashboardRingkasanResponse,
  DashboardTrenResponse,
  UserAccount,
  UserListResponse,
  CreateUserPayload,
  UpdateUserPayload,
  AuditLogListResponse,
  AuditLogFilterParams,
  PemberitahuanRencanaItem,
  PemberitahuanListResponse,
  PemberitahuanRingkasanResponse,
  SepOverrideResponse,
} from './types';

export const buildQueryString = (params: Record<string, unknown>): string => {
  const query = new URLSearchParams();
  Object.entries(params).forEach(([key, val]) => {
    if (val !== undefined && val !== null && val !== '') {
      query.set(key, String(val));
    }
  });
  const qs = query.toString();
  return qs ? `?${qs}` : '';
};

export const kunjunganApi = {
  list: (params: KunjunganFilterParams = {}) => {
    const qs = buildQueryString(params as Record<string, unknown>);
    return apiClient.get<KunjunganListResponse>(`/kunjungan${qs}`);
  },
  get: async (id: number): Promise<Kunjungan> => {
    const res = await apiClient.get<Kunjungan | { data: Kunjungan }>(`/kunjungan/${id}`);
    return 'data' in res ? (res.data as Kunjungan) : (res as Kunjungan);
  },
  update: async (id: number, data: Record<string, unknown>): Promise<Kunjungan> => {
    const res = await apiClient.patch<Kunjungan | { data: Kunjungan }>(`/kunjungan/${id}`, data);
    return 'data' in res ? (res.data as Kunjungan) : (res as Kunjungan);
  },
  setSepOverride: (id: number, data: { status: string; alasan: string; version: number }): Promise<SepOverrideResponse> => {
    return apiClient.post<SepOverrideResponse>(`/kunjungan/${id}/sep-override`, data);
  },
  removeSepOverride: (id: number, version: number): Promise<SepOverrideResponse> => {
    return apiClient.delete<SepOverrideResponse>(
      `/kunjungan/${id}/sep-override`,
      { version }
    );
  },
  riwayatPasien: (id: number) => {
    return apiClient.get<RiwayatPasienResponse>(`/kunjungan/${id}/riwayat-pasien`);
  },
  export: (params: KunjunganFilterParams = {}) => {
    const qs = buildQueryString(params as Record<string, unknown>);
    return apiClient.download(`/export/kunjungan${qs}`);
  },
  delete: (id: number) => {
    return apiClient.delete<{ message: string }>(`/kunjungan/${id}`);
  },
  bulkDelete: (ids: number[]) => {
    return apiClient.post<{ message: string; deleted_count: number }>('/kunjungan/bulk-delete', { ids });
  },
  deleteAll: (konfirmasi: string) => {
    return apiClient.delete<{ message: string; deleted_count: number }>('/kunjungan/semua', { konfirmasi });
  },
};

export const kelompokTagihanApi = {
  create: (data: CreateKelompokPayload) => {
    return apiClient.post<KelompokTagihanDetail>('/kelompok-tagihan', data);
  },
  get: (id: number) => {
    return apiClient.get<KelompokTagihanDetail>(`/kelompok-tagihan/${id}`);
  },
  update: (id: number, data: UpdateKelompokPayload) => {
    return apiClient.patch<KelompokTagihanDetail>(`/kelompok-tagihan/${id}`, data);
  },
  delete: (id: number) => {
    return apiClient.delete<{ message: string }>(`/kelompok-tagihan/${id}`);
  },
};

export const saranFragmentasiApi = {
  list: (params: { tanggal_dari: string; tanggal_sampai: string; mode?: string }) => {
    const qs = buildQueryString(params as Record<string, unknown>);
    return apiClient.get<SaranFragmentasiResponse>(`/saran-fragmentasi${qs}`);
  },
};

export const pemberitahuanApi = {
  list: (params: { status?: 'baru' | 'semua' | string; saya?: boolean; page?: number; per_page?: number } = {}) => {
    const qs = buildQueryString(params as Record<string, unknown>);
    return apiClient.get<PemberitahuanListResponse>(`/pemberitahuan${qs}`);
  },
  ringkasan: (params: { saya?: boolean } = {}) => {
    const qs = buildQueryString(params as Record<string, unknown>);
    return apiClient.get<PemberitahuanRingkasanResponse>(`/pemberitahuan/ringkasan${qs}`);
  },
  updateStatus: (id: number, status: 'ditangani' | 'diabaikan') => {
    return apiClient.patch<PemberitahuanRencanaItem>(`/pemberitahuan/${id}`, { status });
  },
};

export const masterApi = {
  list: async (resource: string): Promise<MasterItem[]> => {
    const res = await apiClient.get<MasterListResponse>(
      `/master/${resource}?aktif=true`
    );
    return res.data;
  },
  userOptions: async (): Promise<UserOption[]> => {
    const res = await apiClient.get<UserOptionsResponse>('/users/options');
    return res.data;
  },
};

export const importApi = {
  preview: (file: File): Promise<ImportPreviewResponse> => {
    const formData = new FormData();
    formData.append('file', file);
    return apiClient.post<ImportPreviewResponse>('/imports/preview', formData);
  },
  previewBaris: (
    token: string,
    params: { page?: number; per_page?: number; status?: string; q?: string } = {}
  ): Promise<ImportPreviewBarisResponse> => {
    const qs = buildQueryString(params as Record<string, unknown>);
    return apiClient.get<ImportPreviewBarisResponse>(`/imports/preview/${token}/baris${qs}`);
  },
  confirm: (previewToken: string, picId?: number): Promise<ImportConfirmResponse> => {
    return apiClient.post<ImportConfirmResponse>('/imports', {
      preview_token: previewToken,
      ...(picId !== undefined ? { pic_id: picId } : {}),
    });
  },
  batchConfirm: (
    previewTokens: string[],
    options?: { pic_id?: number; pic_per_token?: Record<string, number> }
  ): Promise<BatchConfirmResponse> => {
    return apiClient.post<BatchConfirmResponse>('/imports/batch', {
      preview_tokens: previewTokens,
      ...(options?.pic_id !== undefined ? { pic_id: options.pic_id } : {}),
      ...(options?.pic_per_token && Object.keys(options.pic_per_token).length > 0
        ? { pic_per_token: options.pic_per_token }
        : {}),
    });
  },
  history: async (): Promise<ImportHistoryItem[]> => {
    const res = await apiClient.get<ImportHistoryResponse>('/imports');
    return res.data;
  },
  dampak: (id: number): Promise<ImportDampakResponse> => {
    return apiClient.get<ImportDampakResponse>(`/imports/${id}/dampak`);
  },
  delete: (
    id: number,
    data: { konfirmasi: string; urai_kelompok?: boolean }
  ): Promise<DeleteImportResponse> => {
    return apiClient.delete<DeleteImportResponse>(`/imports/${id}`, data);
  },
};

export const dashboardApi = {
  ringkasan: (params?: {
    bulan?: string;
    tanggal_dari?: string;
    tanggal_sampai?: string;
  }): Promise<DashboardRingkasanResponse> => {
    const qs = params ? buildQueryString(params as Record<string, unknown>) : '';
    return apiClient.get<DashboardRingkasanResponse>(`/dashboard/ringkasan${qs}`);
  },
  tren: (params?: {
    dari?: string;
    sampai?: string;
    bulan?: string;
  }): Promise<DashboardTrenResponse> => {
    const qs = params ? buildQueryString(params as Record<string, unknown>) : '';
    return apiClient.get<DashboardTrenResponse>(`/dashboard/tren${qs}`);
  },
};

export const adminMasterApi = {
  list: async (
    resource: string,
    params?: { aktif?: boolean; potensi_pending_id?: number }
  ): Promise<MasterItem[]> => {
    const qs = params ? buildQueryString(params as Record<string, unknown>) : '';
    const res = await apiClient.get<MasterListResponse>(`/master/${resource}${qs}`);
    return res.data;
  },
  create: async (resource: string, data: Record<string, unknown>): Promise<MasterItem> => {
    return apiClient.post<MasterItem>(`/master/${resource}`, data);
  },
  update: async (
    resource: string,
    id: number,
    data: Record<string, unknown>
  ): Promise<MasterItem> => {
    return apiClient.patch<MasterItem>(`/master/${resource}/${id}`, data);
  },
};

export const adminUsersApi = {
  list: async (): Promise<UserAccount[]> => {
    const res = await apiClient.get<UserListResponse>('/users');
    return res.data;
  },
  create: async (data: CreateUserPayload): Promise<UserAccount> => {
    return apiClient.post<UserAccount>('/users', data);
  },
  update: async (id: number, data: UpdateUserPayload): Promise<UserAccount> => {
    return apiClient.patch<UserAccount>(`/users/${id}`, data);
  },
  updateStatus: async (
    id: number,
    is_active: boolean
  ): Promise<{ id: number; is_active: boolean }> => {
    return apiClient.patch<{ id: number; is_active: boolean }>(`/users/${id}/status`, {
      is_active,
    });
  },
};

export const adminAuditApi = {
  list: async (params: AuditLogFilterParams = {}): Promise<AuditLogListResponse> => {
    const qs = buildQueryString(params as Record<string, unknown>);
    return apiClient.get<AuditLogListResponse>(`/audit-log${qs}`);
  },
};

