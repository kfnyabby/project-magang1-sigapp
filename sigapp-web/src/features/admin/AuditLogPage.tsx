import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  RefreshCw,
  AlertCircle,
  Filter,
  ChevronDown,
  ChevronRight,
  ChevronLeft,
  X,
  FileText,
} from 'lucide-react';
import { AuditLogItem, AuditLogListResponse, UserOption } from '@/api/types';
import { adminAuditApi, masterApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { Badge } from '@/components/ui/Badge';
import { formatTanggalWaktu } from '@/lib/format';
import { AuditDiffViewer } from './components/AuditDiffViewer';

const ENTITAS_OPTIONS = [
  { value: '', label: 'Semua Entitas' },
  { value: 'kunjungan', label: 'Kunjungan Kasus' },
  { value: 'kelompok-tagihan', label: 'Kelompok Tagihan' },
  { value: 'jenis-layanan', label: 'Jenis Layanan' },
  { value: 'potensi-pending', label: 'Potensi Pending' },
  { value: 'sub-kategori', label: 'Sub-kategori' },
  { value: 'status-kendala', label: 'Status Kendala' },
  { value: 'status-klaim', label: 'Status Klaim' },
  { value: 'users', label: 'Pengguna / PIC' },
  { value: 'imports', label: 'Import NUHA' },
];

const AKSI_OPTIONS = [
  { value: '', label: 'Semua Aksi' },
  { value: 'create', label: 'Tambah (create)' },
  { value: 'update', label: 'Ubah (update)' },
  { value: 'update_status', label: 'Ubah Status (update_status)' },
  { value: 'override_sep', label: 'Override SEP (override_sep)' },
  { value: 'remove_override', label: 'Batal Override (remove_override)' },
  { value: 'merge', label: 'Gabung Tagihan (merge)' },
  { value: 'dissolve', label: 'Urai Kelompok (dissolve)' },
  { value: 'import', label: 'Import Data (import)' },
  { value: 'login', label: 'Login' },
];

export const AuditLogPage: React.FC = () => {
  // Filter state
  const [filterEntitas, setFilterEntitas] = useState<string>('');
  const [filterAksi, setFilterAksi] = useState<string>('');
  const [filterUserId, setFilterUserId] = useState<string>('');
  const [filterDari, setFilterDari] = useState<string>('');
  const [filterSampai, setFilterSampai] = useState<string>('');
  const [page, setPage] = useState<number>(1);
  const [perPage, setPerPage] = useState<number>(50);

  // Expanded row IDs
  const [expandedRowIds, setExpandedRowIds] = useState<Set<number>>(new Set());

  // Fetch PIC / user options
  const { data: userOptions = [] } = useQuery<UserOption[]>({
    queryKey: queryKeys.master.usersOptions,
    queryFn: () => masterApi.userOptions(),
    staleTime: 5 * 60 * 1000,
  });

  // Fetch paginated audit logs
  const activeParams = {
    entitas: filterEntitas || undefined,
    aksi: filterAksi || undefined,
    user_id: filterUserId || undefined,
    dari: filterDari || undefined,
    sampai: filterSampai || undefined,
    page,
    per_page: perPage,
  };

  const {
    data: auditData,
    isLoading,
    isError,
    error,
    refetch,
    isFetching,
  } = useQuery<AuditLogListResponse>({
    queryKey: queryKeys.adminAudit.list(activeParams),
    queryFn: () => adminAuditApi.list(activeParams),
  });

  const logs = auditData?.data || [];
  const meta = auditData?.meta || { current_page: 1, per_page: 50, total: 0 };
  const totalPages = Math.ceil(meta.total / (meta.per_page || 50)) || 1;

  const toggleRow = (id: number) => {
    setExpandedRowIds((prev) => {
      const next = new Set(prev);
      if (next.has(id)) {
        next.delete(id);
      } else {
        next.add(id);
      }
      return next;
    });
  };

  const handleResetFilters = () => {
    setFilterEntitas('');
    setFilterAksi('');
    setFilterUserId('');
    setFilterDari('');
    setFilterSampai('');
    setPage(1);
  };

  const hasActiveFilters =
    Boolean(filterEntitas) ||
    Boolean(filterAksi) ||
    Boolean(filterUserId) ||
    Boolean(filterDari) ||
    Boolean(filterSampai);

  const getAksiBadge = (aksi: string) => {
    switch (aksi) {
      case 'create':
      case 'import':
        return <Badge variant="ok">{aksi}</Badge>;
      case 'update':
        return <Badge variant="blue">{aksi}</Badge>;
      case 'update_status':
        return <Badge variant="amb">{aksi}</Badge>;
      case 'override_sep':
        return <Badge variant="inap">{aksi}</Badge>;
      case 'remove_override':
      case 'dissolve':
      case 'destroy':
        return <Badge variant="bad">{aksi}</Badge>;
      default:
        return <Badge variant="gray">{aksi}</Badge>;
    }
  };

  return (
    <div className="p-8 space-y-6">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-xl font-bold text-ink">Audit Log</h1>
          <p className="text-xs text-ink-secondary mt-1">
            Riwayat jejak seluruh perubahan dan aktivitas sistem secara kronologis.
          </p>
        </div>
        <button
          type="button"
          onClick={() => refetch()}
          disabled={isFetching}
          className="flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-ink-secondary bg-white border border-border rounded-control hover:bg-slate-50 transition-colors shadow-sm self-start sm:self-auto disabled:opacity-50"
          title="Muat ulang log"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${isFetching ? 'animate-spin' : ''}`} />
          <span>Segarkan</span>
        </button>
      </div>

      {/* Filter Bar */}
      <div className="bg-white rounded-card border border-border p-4 shadow-sm space-y-3">
        <div className="flex items-center justify-between pb-2 border-b border-border">
          <div className="flex items-center gap-1.5 text-xs font-semibold text-ink">
            <Filter className="w-3.5 h-3.5 text-teal" />
            <span>Filter Audit Log</span>
          </div>
          {hasActiveFilters && (
            <button
              type="button"
              onClick={handleResetFilters}
              className="text-xs text-bad hover:underline flex items-center gap-1"
            >
              <X className="w-3.5 h-3.5" />
              <span>Reset Filter</span>
            </button>
          )}
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3">
          {/* Entitas */}
          <div>
            <label htmlFor="filter-entitas" className="block text-[11px] font-medium text-ink-secondary mb-1">
              Entitas
            </label>
            <select
              id="filter-entitas"
              value={filterEntitas}
              onChange={(e) => {
                setFilterEntitas(e.target.value);
                setPage(1);
              }}
              className="w-full px-2.5 py-1.5 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            >
              {ENTITAS_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>
          </div>

          {/* Aksi */}
          <div>
            <label htmlFor="filter-aksi" className="block text-[11px] font-medium text-ink-secondary mb-1">
              Aksi
            </label>
            <select
              id="filter-aksi"
              value={filterAksi}
              onChange={(e) => {
                setFilterAksi(e.target.value);
                setPage(1);
              }}
              className="w-full px-2.5 py-1.5 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            >
              {AKSI_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>
          </div>

          {/* Pengguna / PIC */}
          <div>
            <label htmlFor="filter-user" className="block text-[11px] font-medium text-ink-secondary mb-1">
              Pengguna (PIC)
            </label>
            <select
              id="filter-user"
              value={filterUserId}
              onChange={(e) => {
                setFilterUserId(e.target.value);
                setPage(1);
              }}
              className="w-full px-2.5 py-1.5 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            >
              <option value="">Semua Pengguna</option>
              {userOptions.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name}
                </option>
              ))}
            </select>
          </div>

          {/* Tanggal Dari */}
          <div>
            <label htmlFor="filter-dari" className="block text-[11px] font-medium text-ink-secondary mb-1">
              Dari Tanggal
            </label>
            <input
              id="filter-dari"
              type="date"
              value={filterDari}
              onChange={(e) => {
                setFilterDari(e.target.value);
                setPage(1);
              }}
              className="w-full px-2.5 py-1.5 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            />
          </div>

          {/* Tanggal Sampai */}
          <div>
            <label htmlFor="filter-sampai" className="block text-[11px] font-medium text-ink-secondary mb-1">
              Sampai Tanggal
            </label>
            <input
              id="filter-sampai"
              type="date"
              value={filterSampai}
              onChange={(e) => {
                setFilterSampai(e.target.value);
                setPage(1);
              }}
              className="w-full px-2.5 py-1.5 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            />
          </div>
        </div>
      </div>

      {/* Audit Log Table Card */}
      <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden">
        {isLoading ? (
          <div className="p-12 text-center text-ink-secondary space-y-2">
            <div className="w-6 h-6 border-2 border-teal border-t-transparent rounded-full animate-spin mx-auto" />
            <p className="text-xs">Memuat data audit log...</p>
          </div>
        ) : isError ? (
          <div className="p-12 text-center space-y-3">
            <AlertCircle className="w-8 h-8 text-bad mx-auto" />
            <p className="text-xs text-bad font-medium">
              Gagal memuat catatan audit:{' '}
              {error instanceof Error ? error.message : 'Terjadi kesalahan sistem'}
            </p>
            <button
              type="button"
              onClick={() => refetch()}
              className="px-3.5 py-1.5 text-xs bg-white border border-border rounded-control text-ink hover:bg-slate-50 transition-colors"
            >
              Coba Lagi
            </button>
          </div>
        ) : logs.length === 0 ? (
          <div className="p-12 text-center text-ink-secondary space-y-1">
            <FileText className="w-8 h-8 mx-auto text-slate-300 mb-2" />
            <p className="text-xs font-medium text-ink">
              Belum ada data audit log untuk filter ini.
            </p>
            <p className="text-[11px]">
              Coba ubah rentang tanggal atau bersihkan filter di atas.
            </p>
          </div>
        ) : (
          <div>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="bg-table-header text-ink font-semibold border-b border-border select-none">
                    <th className="py-2.5 px-3 w-8 text-center" aria-label="Ekspansi Baris" />
                    <th className="py-2.5 px-3 w-40">Waktu</th>
                    <th className="py-2.5 px-3">Pengguna</th>
                    <th className="py-2.5 px-3">Aksi</th>
                    <th className="py-2.5 px-3">Entitas</th>
                    <th className="py-2.5 px-3 font-mono">ID Entitas</th>
                    <th className="py-2.5 px-3 text-right">Rincian Perubahan</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {logs.map((log: AuditLogItem) => {
                    const isExpanded = expandedRowIds.has(log.id);

                    return (
                      <React.Fragment key={log.id}>
                        <tr
                          onClick={() => toggleRow(log.id)}
                          className={`cursor-pointer transition-colors text-ink select-none ${
                            isExpanded ? 'bg-slate-50' : 'hover:bg-slate-50/70'
                          }`}
                        >
                          <td className="py-2.5 px-3 text-center text-ink-secondary">
                            {isExpanded ? (
                              <ChevronDown className="w-4 h-4 text-teal mx-auto" />
                            ) : (
                              <ChevronRight className="w-4 h-4 text-slate-400 mx-auto" />
                            )}
                          </td>
                          <td className="py-2.5 px-3 font-medium whitespace-nowrap text-ink">
                            {formatTanggalWaktu(log.created_at)}
                          </td>
                          <td className="py-2.5 px-3 font-medium">
                            {log.user || 'Sistem'}
                          </td>
                          <td className="py-2.5 px-3">{getAksiBadge(log.aksi)}</td>
                          <td className="py-2.5 px-3 font-medium text-ink-secondary">
                            {log.entitas}
                          </td>
                          <td className="py-2.5 px-3 font-mono text-[11px] text-ink-secondary">
                            #{log.entitas_id}
                          </td>
                          <td className="py-2.5 px-3 text-right">
                            <span className="text-[11px] text-teal font-medium hover:underline">
                              {isExpanded ? 'Tutup Perubahan' : 'Lihat Diff Perubahan'}
                            </span>
                          </td>
                        </tr>

                        {/* Expanded Diff Viewer Row */}
                        {isExpanded && (
                          <tr className="bg-slate-50/70 border-b border-border">
                            <td colSpan={7} className="p-4 pl-11">
                              <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                  <h4 className="text-xs font-semibold text-ink">
                                    Perbandingan Nilai Lama vs Nilai Baru ({log.entitas} #{log.entitas_id}):
                                  </h4>
                                  <span className="text-[11px] text-ink-secondary">
                                    Aksi: <code className="font-mono font-semibold">{log.aksi}</code>
                                  </span>
                                </div>
                                <AuditDiffViewer
                                  nilaiLama={log.nilai_lama}
                                  nilaiBaru={log.nilai_baru}
                                />
                              </div>
                            </td>
                          </tr>
                        )}
                      </React.Fragment>
                    );
                  })}
                </tbody>
              </table>
            </div>

            {/* Pagination Controls */}
            <div className="flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 border-t border-border bg-[#F8FAFA]">
              <div className="text-xs text-ink-secondary">
                Menampilkan{' '}
                <span className="font-medium text-ink">
                  {meta.total === 0 ? 0 : (meta.current_page - 1) * meta.per_page + 1}
                </span>{' '}
                s/d{' '}
                <span className="font-medium text-ink">
                  {Math.min(meta.current_page * meta.per_page, meta.total)}
                </span>{' '}
                dari <span className="font-medium text-ink">{meta.total}</span> log
              </div>

              <div className="flex items-center gap-2">
                <span className="text-xs text-ink-secondary">Baris per halaman:</span>
                <select
                  value={perPage}
                  onChange={(e) => {
                    setPerPage(Number(e.target.value));
                    setPage(1);
                  }}
                  className="px-2 py-1 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
                >
                  <option value={20}>20</option>
                  <option value={50}>50</option>
                  <option value={100}>100</option>
                </select>

                <div className="flex items-center gap-1 ml-2">
                  <button
                    type="button"
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                    disabled={page <= 1}
                    className="p-1 rounded-control border border-border bg-white text-ink hover:bg-slate-50 disabled:opacity-40 disabled:hover:bg-white transition-colors"
                    aria-label="Halaman sebelumnya"
                  >
                    <ChevronLeft className="w-4 h-4" />
                  </button>
                  <span className="px-2 text-xs font-medium text-ink">
                    Halaman {page} dari {totalPages}
                  </span>
                  <button
                    type="button"
                    onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                    disabled={page >= totalPages}
                    className="p-1 rounded-control border border-border bg-white text-ink hover:bg-slate-50 disabled:opacity-40 disabled:hover:bg-white transition-colors"
                    aria-label="Halaman berikutnya"
                  >
                    <ChevronRight className="w-4 h-4" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
};
