import React, { useState, useRef, useMemo } from 'react';
import { useNavigate, Link } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { importApi, masterApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import {
  ImportPreviewResponse,
  BatchConfirmResultItem,
  ImportHistoryItem,
  ImportPreviewBarisItem,
  UserOption,
} from '@/api/types';
import { Badge } from '@/components/ui/Badge';
import { SepBadge } from '@/components/ui/SepBadge';
import { useToast } from '@/components/ui/Toast';
import {
  formatTanggalWaktu,
  formatAngka,
  formatRentangTanggal,
  formatJenisSumber,
} from '@/lib/format';
import { useAuth } from '@/context/AuthContext';
import { HapusImportDialog } from './HapusImportDialog';
import {
  UploadCloud,
  FileSpreadsheet,
  AlertCircle,
  CheckCircle2,
  Clock,
  ArrowRight,
  RefreshCw,
  RotateCcw,
  Search,
  ChevronLeft,
  ChevronRight,
  Bell,
  X,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { ApiError, GoneError, ForbiddenError, ValidationError } from '@/api/client';

type ImportStep = 1 | 2 | 3;

interface PreviewFileItem {
  file: File;
  preview: ImportPreviewResponse;
}

interface ImportPreviewTableProps {
  token: string;
}

const ImportPreviewTable: React.FC<ImportPreviewTableProps> = ({ token }) => {
  const [page, setPage] = useState<number>(1);
  const [status, setStatus] = useState<string>('');
  const [search, setSearch] = useState<string>('');

  const {
    data: barisResponse,
    isLoading,
    isFetching,
  } = useQuery({
    queryKey: queryKeys.imports.previewBaris(token, {
      page,
      per_page: 50,
      status: status || undefined,
      q: search || undefined,
    }),
    queryFn: () =>
      importApi.previewBaris(token, {
        page,
        per_page: 50,
        status: status || undefined,
        q: search || undefined,
      }),
    enabled: !!token,
  });

  const rows = barisResponse?.data || [];
  const meta = barisResponse?.meta || {
    current_page: 1,
    per_page: 50,
    total: 0,
    last_page: 1,
  };

  const renderSepBadge = (sepJenis: ImportPreviewBarisItem['sep_jenis']) => {
    return <SepBadge sepEfektif={sepJenis} showActions={false} />;
  };

  const renderStatusBarisBadge = (statusBaris: ImportPreviewBarisItem['status_baris']) => {
    switch (statusBaris) {
      case 'baru':
        return <Badge variant="ok">Baru</Badge>;
      case 'sudah_ada':
        return <Badge variant="gray">Sudah ada</Badge>;
      case 'duplikat_file':
        return <Badge variant="amb">Duplikat file</Badge>;
      case 'ditolak_asuransi':
        return <Badge variant="bad">Ditolak asuransi</Badge>;
      case 'bukan_bpjs':
        return <Badge variant="bad">Bukan BPJS</Badge>;
      case 'error':
        return <Badge variant="bad">Error</Badge>;
      default:
        return <Badge variant="gray">{statusBaris}</Badge>;
    }
  };

  return (
    <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden">
      {/* Table Header Controls */}
      <div className="px-5 py-3 border-b border-border flex flex-wrap items-center justify-between gap-3 text-xs bg-surface-tableHeader">
        <div className="flex items-center gap-2">
          <span className="font-semibold text-ink">Pratinjau Data Lengkap</span>
          {isFetching && <RefreshCw className="w-3.5 h-3.5 text-teal animate-spin" />}
        </div>

        <div className="flex flex-wrap items-center gap-2.5">
          {/* Status Filter */}
          <div className="flex items-center gap-1.5">
            <label htmlFor="filter-status-baris" className="text-ink-secondary text-[11px] font-medium">
              Status:
            </label>
            <select
              id="filter-status-baris"
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(1);
              }}
              className="px-2.5 py-1 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            >
              <option value="">Semua status</option>
              <option value="baru">Baru</option>
              <option value="sudah_ada">Sudah ada</option>
              <option value="duplikat_file">Duplikat file</option>
              <option value="ditolak_asuransi">Ditolak asuransi</option>
              <option value="bukan_bpjs">Bukan BPJS</option>
              <option value="error">Error</option>
            </select>
          </div>

          {/* Kotak Cari */}
          <div className="relative">
            <Search className="w-3.5 h-3.5 text-ink-secondary absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              type="text"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
              placeholder="Cari no. RM / nama / SEP..."
              className="pl-8 pr-3 py-1 text-xs border border-border rounded-control bg-white text-ink placeholder:text-ink-secondary/70 focus:outline-none focus:ring-1 focus:ring-teal w-52"
            />
          </div>
        </div>
      </div>

      {/* Table Content */}
      <div className="overflow-x-auto">
        <table className="w-full text-left border-collapse text-xs">
          <thead>
            <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase">
              <th className="py-2.5 px-3">TANGGAL</th>
              <th className="py-2.5 px-3">NO. RM</th>
              <th className="py-2.5 px-3">NAMA</th>
              <th className="py-2.5 px-3">JK/UMUR</th>
              <th className="py-2.5 px-3">LAYANAN</th>
              <th className="py-2.5 px-3">DPJP</th>
              <th className="py-2.5 px-3">ASURANSI</th>
              <th className="py-2.5 px-3">SEP</th>
              <th className="py-2.5 px-3">KETERANGAN</th>
              <th className="py-2.5 px-3">STATUS BARIS</th>
              <th className="py-2.5 px-3">ALASAN</th>
            </tr>
          </thead>
          <tbody>
            {isLoading ? (
              <tr>
                <td colSpan={11} className="py-8 text-center text-ink-secondary">
                  <div className="flex items-center justify-center gap-2">
                    <RefreshCw className="w-4 h-4 text-teal animate-spin" />
                    <span>Memuat baris data pratinjau...</span>
                  </div>
                </td>
              </tr>
            ) : rows.length > 0 ? (
              rows.map((row) => (
                <tr
                  key={row.nomor_baris}
                  className="border-b border-border/50 hover:bg-surface/40"
                >
                  <td className="py-2 px-3 whitespace-nowrap">{row.tgl_registrasi || '—'}</td>
                  <td className="py-2 px-3 font-mono text-[11px] font-semibold text-ink whitespace-nowrap">
                    {row.no_rm || '—'}
                  </td>
                  <td className="py-2 px-3 font-medium text-ink max-w-[160px] truncate" title={row.nama_pasien || ''}>
                    {row.nama_pasien || '—'}
                  </td>
                  <td className="py-2 px-3 whitespace-nowrap text-ink-secondary">
                    {row.jenis_kelamin || '—'} / {row.umur !== null && row.umur !== undefined ? `${row.umur} th` : '—'}
                  </td>
                  <td className="py-2 px-3 max-w-[140px] truncate" title={row.jenis_layanan || ''}>
                    {row.jenis_layanan || '—'}
                  </td>
                  <td className="py-2 px-3 max-w-[140px] truncate text-ink-secondary" title={row.dpjp || ''}>
                    {row.dpjp || '—'}
                  </td>
                  <td className="py-2 px-3 whitespace-nowrap">{row.asuransi || '—'}</td>
                  <td className="py-2 px-3">
                    <div className="space-y-0.5">
                      <div className="font-mono text-[11px] text-ink">{row.no_sep || '—'}</div>
                      <div>{renderSepBadge(row.sep_jenis)}</div>
                    </div>
                  </td>
                  <td className="py-2 px-3 max-w-[140px] truncate text-ink-secondary" title={row.keterangan || row.tindak_lanjut_igd || ''}>
                    {row.keterangan || row.tindak_lanjut_igd || '—'}
                  </td>
                  <td className="py-2 px-3 whitespace-nowrap">{renderStatusBarisBadge(row.status_baris)}</td>
                  <td className="py-2 px-3 text-ink-secondary max-w-[160px] truncate" title={row.alasan || ''}>
                    {row.alasan || '—'}
                  </td>
                </tr>
              ))
            ) : (
              <tr>
                <td colSpan={11} className="py-6 text-center text-xs text-ink-secondary">
                  Tidak ada baris data yang cocok dengan filter atau kata kunci pencarian.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {/* Pagination Controls */}
      <div className="px-5 py-3 border-t border-border flex items-center justify-between text-xs bg-surface-tableHeader">
        <div className="text-ink-secondary">
          Menampilkan <span className="font-semibold text-ink">{rows.length}</span> dari{' '}
          <span className="font-semibold text-ink">{formatAngka(meta.total)}</span> baris
          {meta.last_page > 1 && ` (Halaman ${meta.current_page} dari ${meta.last_page})`}
        </div>

        <div className="flex items-center gap-2">
          <button
            type="button"
            disabled={page <= 1 || isFetching}
            onClick={() => setPage((p) => Math.max(1, p - 1))}
            className="px-3 py-1 bg-white border border-border rounded-control text-ink hover:bg-surface disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1 font-medium transition-colors"
          >
            <ChevronLeft className="w-3.5 h-3.5" />
            Sebelumnya
          </button>
          <span className="text-ink font-medium px-1">
            {meta.current_page} / {meta.last_page || 1}
          </span>
          <button
            type="button"
            disabled={page >= meta.last_page || isFetching}
            onClick={() => setPage((p) => p + 1)}
            className="px-3 py-1 bg-white border border-border rounded-control text-ink hover:bg-surface disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1 font-medium transition-colors"
          >
            Berikutnya
            <ChevronRight className="w-3.5 h-3.5" />
          </button>
        </div>
      </div>
    </div>
  );
};

export const ImportPage: React.FC = () => {
  const navigate = useNavigate();
  const toast = useToast();
  const queryClient = useQueryClient();
  const fileInputRef = useRef<HTMLInputElement>(null);

  const [step, setStep] = useState<ImportStep>(1);
  const [previewFiles, setPreviewFiles] = useState<PreviewFileItem[]>([]);
  const [activeTabIndex, setActiveTabIndex] = useState<number>(0);
  const [dragOver, setDragOver] = useState<boolean>(false);
  const [clientError, setClientError] = useState<string | null>(null);
  const [confirmError, setConfirmError] = useState<string | null>(null);
  const [kolomHilang, setKolomHilang] = useState<string[]>([]);
  const [selectedBatchToDelete, setSelectedBatchToDelete] = useState<ImportHistoryItem | null>(null);

  const { user } = useAuth();
  const isAdmin = user?.role === 'admin_pic';

  // PIC per preview token state (admin_pic can select PIC per file)
  const [picPerToken, setPicPerToken] = useState<Record<string, number>>({});

  // Query User Options for Admin PIC selection dropdown
  const { data: userOptions = [] } = useQuery<UserOption[]>({
    queryKey: queryKeys.master.usersOptions,
    queryFn: () => masterApi.userOptions(),
  });

  const combinedUserOptions = useMemo(() => {
    if (!user) return userOptions;
    if (userOptions.some((u) => u.id === user.id)) {
      return userOptions;
    }
    return [{ id: user.id, name: user.name }, ...userOptions];
  }, [userOptions, user]);

  // Batch Confirm Results
  const [batchResults, setBatchResults] = useState<BatchConfirmResultItem[]>([]);
  const [pemberitahuanBaruCount, setPemberitahuanBaruCount] = useState<number>(0);

  // Import History Query
  const { data: history = [], isLoading: isLoadingHistory } = useQuery({
    queryKey: queryKeys.imports.history,
    queryFn: importApi.history,
  });

  // Upload Mutation
  const uploadMutation = useMutation({
    mutationFn: async (files: File[]) => {
      const previews = await Promise.all(files.map((file) => importApi.preview(file)));
      return files.map((file, idx) => ({
        file,
        preview: previews[idx],
      }));
    },
    onSuccess: (items) => {
      setPreviewFiles(items);
      setActiveTabIndex(0);
      setStep(2);
      setClientError(null);
      setConfirmError(null);
      setKolomHilang([]);
      const initialMap: Record<string, number> = {};
      if (user?.id) {
        items.forEach((item) => {
          initialMap[item.preview.preview_token] = user.id;
        });
      }
      setPicPerToken(initialMap);
    },
    onError: (err: unknown) => {
      if (err instanceof ValidationError) {
        const errPayload = err.errors as Record<string, string[]>;
        const rawMsg = err.message || 'File tidak valid.';
        if (rawMsg.includes('Kolom file tidak sesuai:')) {
          const cols = rawMsg
            .replace('Kolom file tidak sesuai:', '')
            .split(',')
            .map((c) => c.trim())
            .filter(Boolean);
          setKolomHilang(cols);
          setClientError('File ini bukan Data Pasien NUHA yang valid.');
        } else if (errPayload && errPayload.file) {
          setClientError(errPayload.file[0]);
        } else {
          setClientError(rawMsg);
        }
      } else {
        setClientError('Terjadi kesalahan saat memproses file import.');
      }
    },
  });

  // Batch Confirm Mutation
  const batchConfirmMutation = useMutation({
    mutationFn: (payload: {
      tokens: string[];
      pic_id?: number;
      pic_per_token?: Record<string, number>;
    }) =>
      importApi.batchConfirm(payload.tokens, {
        pic_id: payload.pic_id,
        pic_per_token: payload.pic_per_token,
      }),
    onSuccess: (response) => {
      setBatchResults(response.data);
      const matchCount = response.pemberitahuan_rencana?.jumlah_baru ?? 0;
      setPemberitahuanBaruCount(matchCount);
      setStep(3);
      setConfirmError(null);
      queryClient.invalidateQueries({ queryKey: queryKeys.imports.history });
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      queryClient.invalidateQueries({ queryKey: queryKeys.pemberitahuan.all });
      const totalImported = response.data.reduce((sum, item) => sum + item.jumlah_baru, 0);
      toast.success(
        `${totalImported} baris baru dari ${response.data.length} file berhasil diimport ke sistem.`,
        'Import Berhasil'
      );
    },
    onError: (err: unknown) => {
      if (err instanceof GoneError || (err instanceof ApiError && err.status === 410)) {
        setConfirmError('Pratinjau import telah kedaluwarsa. Silakan upload ulang file.');
        toast.error(
          'Pratinjau import telah kedaluwarsa. Silakan upload ulang file.',
          'Pratinjau Kedaluwarsa'
        );
        handleReset();
      } else if (err instanceof ForbiddenError || (err instanceof ApiError && err.status === 403)) {
        const msg = err instanceof ApiError ? err.message : 'Hanya Admin PIC yang dapat memilih PIC.';
        setConfirmError(msg);
      } else if (err instanceof ValidationError || (err instanceof ApiError && err.status === 422)) {
        const msg = err instanceof ApiError ? err.message : 'Validasi gagal.';
        setConfirmError(msg);
      } else {
        const msg = err instanceof Error ? err.message : 'Gagal mengonfirmasi import data.';
        setConfirmError(msg);
        toast.error(msg, 'Kesalahan');
      }
    },
  });

  // Single Confirm Mutation
  const confirmSingleMutation = useMutation({
    mutationFn: ({ token, pic_id }: { token: string; pic_id?: number }) =>
      importApi.confirm(token, pic_id),
    onSuccess: (response) => {
      const activeFile = previewFiles[activeTabIndex];
      const resultItem: BatchConfirmResultItem = {
        import_id: response.import_id || response.batch_id || 0,
        nama_file: response.nama_file || activeFile?.file.name || 'file.xlsx',
        jenis_sumber: response.jenis_sumber || activeFile?.preview.jenis_sumber || 'umum',
        tanggal_awal: null,
        tanggal_akhir: null,
        jumlah_baru: response.jumlah_baru ?? response.baris_diimport ?? 0,
        jumlah_dilewati: response.jumlah_dilewati ?? response.baris_dilewati ?? 0,
        jumlah_error: 0,
        jumlah_sep_invalid: 0,
        diimport_oleh: response.diimport_oleh || user?.name || '',
        pic: response.pic ?? null,
        created_at: new Date().toISOString(),
      };
      setBatchResults([resultItem]);
      const matchCount = response.pemberitahuan_rencana?.jumlah_baru ?? 0;
      setPemberitahuanBaruCount(matchCount);
      setStep(3);
      setConfirmError(null);
      queryClient.invalidateQueries({ queryKey: queryKeys.imports.history });
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      queryClient.invalidateQueries({ queryKey: queryKeys.pemberitahuan.all });
      toast.success('File berhasil diimport ke sistem.', 'Import Berhasil');
    },
    onError: (err: unknown) => {
      if (err instanceof GoneError || (err instanceof ApiError && err.status === 410)) {
        setConfirmError('Pratinjau import telah kedaluwarsa. Silakan upload ulang file.');
        toast.error('Pratinjau import telah kedaluwarsa. Silakan upload ulang file.', 'Pratinjau Kedaluwarsa');
        handleReset();
      } else if (err instanceof ForbiddenError || (err instanceof ApiError && err.status === 403)) {
        const msg = err instanceof ApiError ? err.message : 'Hanya Admin PIC yang dapat memilih PIC.';
        setConfirmError(msg);
      } else if (err instanceof ValidationError || (err instanceof ApiError && err.status === 422)) {
        const msg = err instanceof ApiError ? err.message : 'Validasi gagal.';
        setConfirmError(msg);
      } else {
        const msg = err instanceof Error ? err.message : 'Gagal mengonfirmasi import data.';
        setConfirmError(msg);
        toast.error(msg, 'Kesalahan');
      }
    },
  });

  const validateAndUpload = (files: File[]) => {
    setClientError(null);
    setConfirmError(null);
    setKolomHilang([]);

    if (files.length === 0) return;

    if (files.length > 6) {
      setClientError('Maksimal 6 file sekaligus.');
      return;
    }

    const validExts = ['.xlsx', '.xls', '.csv'];
    const hasInvalidExt = files.some((f) => {
      const fileName = f.name.toLowerCase();
      return !validExts.some((ext) => fileName.endsWith(ext));
    });

    if (hasInvalidExt) {
      setClientError('Format file harus berupa .xlsx, .xls, atau .csv.');
      return;
    }

    const hasTooLarge = files.some((f) => f.size > 10 * 1024 * 1024);
    if (hasTooLarge) {
      setClientError('Ukuran file melebihi batas maksimal 10 MB.');
      return;
    }

    uploadMutation.mutate(files);
  };

  const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    if (e.target.files) {
      validateAndUpload(Array.from(e.target.files));
    }
  };

  const handleDrop = (e: React.DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    setDragOver(false);
    if (e.dataTransfer.files) {
      validateAndUpload(Array.from(e.dataTransfer.files));
    }
  };

  const handleReset = () => {
    setStep(1);
    setPreviewFiles([]);
    setActiveTabIndex(0);
    setBatchResults([]);
    setPemberitahuanBaruCount(0);
    setClientError(null);
    setConfirmError(null);
    setKolomHilang([]);
    setPicPerToken({});
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  };

  const handleApplyToAllTabs = () => {
    if (!activePreview) return;
    const currentActivePicId = picPerToken[activePreview.preview_token] ?? user?.id ?? 0;
    const newMap: Record<string, number> = {};
    previewFiles.forEach((p) => {
      newMap[p.preview.preview_token] = currentActivePicId;
    });
    setPicPerToken(newMap);
    toast.success('PIC berhasil disalin ke semua file.', 'Berhasil');
  };

  const handleConfirmAll = () => {
    setConfirmError(null);
    const tokens = previewFiles.map((p) => p.preview.preview_token);
    if (tokens.length === 0) return;

    const defaultPicId = user?.id;
    const picPerTokenPayload: Record<string, number> = {};

    previewFiles.forEach((p) => {
      const token = p.preview.preview_token;
      const chosenPic = picPerToken[token] ?? defaultPicId;
      if (chosenPic && chosenPic !== defaultPicId) {
        picPerTokenPayload[token] = chosenPic;
      }
    });

    batchConfirmMutation.mutate({
      tokens,
      pic_id: defaultPicId,
      pic_per_token: picPerTokenPayload,
    });
  };

  const handleConfirmSingle = () => {
    if (!activePreview) return;
    setConfirmError(null);
    const currentActivePicId = picPerToken[activePreview.preview_token] ?? user?.id;
    confirmSingleMutation.mutate({
      token: activePreview.preview_token,
      pic_id: currentActivePicId,
    });
  };

  // Warning bila dua file bertipe sama
  const duplicateSources = useMemo(() => {
    const counts: Record<string, number> = {};
    previewFiles.forEach((p) => {
      const s = p.preview.jenis_sumber || 'umum';
      counts[s] = (counts[s] || 0) + 1;
    });
    return Object.entries(counts)
      .filter(([_, count]) => count > 1)
      .map(([src]) => formatJenisSumber(src));
  }, [previewFiles]);

  const activeItem = previewFiles[activeTabIndex];
  const activePreview = activeItem?.preview;

  const totalBarisBaruSemua = previewFiles.reduce(
    (sum, p) => sum + (p.preview.baris_baru || 0),
    0
  );

  return (
    <div className="p-8 space-y-6 w-full">
      {/* Title */}
      <div>
        <h1 className="text-xl font-bold text-ink">Import Casemix SIMRS</h1>
        <p className="text-xs text-ink-secondary mt-0.5">
          Unggah hingga 6 file export kunjungan SIMRS untuk memperbarui data potensi pending rawat jalan.
        </p>
      </div>

      {/* Step Indicators */}
      <div className="grid grid-cols-3 gap-2 bg-surface-tableHeader p-1.5 rounded-control border border-border select-none text-xs font-medium">
        <div
          className={cn(
            'flex items-center justify-center py-2 px-3 rounded-control transition-colors',
            step === 1 && 'bg-teal text-white shadow-sm',
            step > 1 && 'bg-[#DCF3E8] text-[#0B5A3A]'
          )}
        >
          1 · Unggah file {step > 1 && '✓'}
        </div>
        <div
          className={cn(
            'flex items-center justify-center py-2 px-3 rounded-control transition-colors',
            step === 2 && 'bg-teal text-white shadow-sm',
            step < 2 && 'text-ink-secondary',
            step > 2 && 'bg-[#DCF3E8] text-[#0B5A3A]'
          )}
        >
          2 · Pratinjau {step > 2 && '✓'}
        </div>
        <div
          className={cn(
            'flex items-center justify-center py-2 px-3 rounded-control transition-colors',
            step === 3 && 'bg-teal text-white shadow-sm',
            step < 3 && 'text-ink-secondary'
          )}
        >
          3 · Selesai
        </div>
      </div>

      {/* Error Alert Box */}
      {clientError && (
        <div
          role="alert"
          className="p-4 rounded-card bg-badge-bad-bg/60 border border-badge-bad-text/30 text-badge-bad-text text-xs space-y-1.5"
        >
          <div className="flex items-center gap-2 font-semibold">
            <AlertCircle className="w-4 h-4 flex-shrink-0" />
            <span>{clientError}</span>
          </div>
          {kolomHilang.length > 0 && (
            <div className="pl-6 text-[11px] text-ink-secondary space-y-0.5">
              <p>Kolom wajib yang tidak ditemukan dalam file:</p>
              <div className="flex flex-wrap gap-1 mt-1">
                {kolomHilang.map((col, idx) => (
                  <span
                    key={idx}
                    className="px-2 py-0.5 bg-white border border-border rounded text-ink font-mono text-[11px]"
                  >
                    {col}
                  </span>
                ))}
              </div>
            </div>
          )}
        </div>
      )}

      {/* LANGKAH 1: Unggah File */}
      {step === 1 && (
        <div className="bg-white rounded-card border border-border p-8 shadow-sm">
          <input
            type="file"
            ref={fileInputRef}
            onChange={handleFileChange}
            accept=".xlsx,.xls,.csv"
            multiple
            className="hidden"
            id="file-upload"
          />

          <div
            onDragOver={(e) => {
              e.preventDefault();
              setDragOver(true);
            }}
            onDragLeave={() => setDragOver(false)}
            onDrop={handleDrop}
            onClick={() => fileInputRef.current?.click()}
            className={cn(
              'border-2 border-dashed rounded-card p-10 flex flex-col items-center justify-center cursor-pointer transition-colors text-center',
              dragOver
                ? 'border-teal bg-teal/5'
                : 'border-border hover:border-teal/60 hover:bg-surface/50',
              uploadMutation.isPending && 'pointer-events-none opacity-60'
            )}
          >
            {uploadMutation.isPending ? (
              <div className="flex flex-col items-center gap-3">
                <RefreshCw className="w-10 h-10 text-teal animate-spin" />
                <p className="text-sm font-semibold text-ink">
                  Menganalisis data file...
                </p>
                <p className="text-xs text-ink-secondary">
                  Memeriksa duplikasi, klasifikasi SEP, asuransi, dan pemetaan poliklinik.
                </p>
              </div>
            ) : (
              <>
                <div className="w-14 h-14 rounded-full bg-surface-tableHeader text-teal flex items-center justify-center mb-3">
                  <UploadCloud className="w-8 h-8" />
                </div>
                <p className="text-sm font-semibold text-ink">
                  Tarik dan lepas file di sini atau klik untuk memilih file
                </p>
                <p className="text-xs text-ink-secondary mt-1">
                  Mendukung hingga 6 file (.xlsx, .xls, .csv) maksimal 10 MB per file
                </p>
              </>
            )}
          </div>
        </div>
      )}

      {/* LANGKAH 2: Pratinjau Lengkap Berbasis Tab */}
      {step === 2 && activePreview && (
        <div className="space-y-4">
          {/* Peringatan bila dua file bertipe sama */}
          {duplicateSources.length > 0 && (
            <div
              role="alert"
              className="p-3.5 rounded-card bg-[#FEF3C7] border border-[#F59E0B]/40 text-[#92400E] text-xs flex items-center gap-2 font-medium"
            >
              <AlertCircle className="w-4 h-4 flex-shrink-0 text-[#D97706]" />
              <span>
                Peringatan: Terdapat lebih dari satu file dengan jenis sumber yang sama ({duplicateSources.join(', ')}). Pastikan file tidak saling tumpang tindih.
              </span>
            </div>
          )}

          {/* Banner Error Konfirmasi (403, 422, dll) */}
          {confirmError && (
            <div
              role="alert"
              className="p-3.5 rounded-card bg-badge-bad-bg border border-badge-bad-text/30 text-badge-bad-text text-xs flex items-center justify-between gap-2 font-medium"
            >
              <div className="flex items-center gap-2">
                <AlertCircle className="w-4 h-4 flex-shrink-0 text-badge-bad-text" />
                <span>{confirmError}</span>
              </div>
              <button
                type="button"
                onClick={() => setConfirmError(null)}
                className="text-badge-bad-text hover:opacity-80 p-0.5"
                aria-label="Tutup pesan error"
              >
                <X className="w-3.5 h-3.5" />
              </button>
            </div>
          )}

          {/* Tab Bar Jenis Sumber File */}
          <div className="flex border-b border-border gap-1 overflow-x-auto">
            {previewFiles.map((item, idx) => {
              const isActive = idx === activeTabIndex;
              const label = `${formatJenisSumber(item.preview.jenis_sumber)} (${formatAngka(item.preview.total_baris)} baris)`;
              return (
                <button
                  key={idx}
                  type="button"
                  onClick={() => setActiveTabIndex(idx)}
                  className={cn(
                    'px-4 py-2.5 text-xs font-semibold rounded-t-control border-t border-l border-r transition-colors flex items-center gap-2 whitespace-nowrap',
                    isActive
                      ? 'bg-white border-border text-teal border-b-2 border-b-white -mb-px shadow-sm'
                      : 'bg-surface/60 border-transparent text-ink-secondary hover:text-ink hover:bg-surface'
                  )}
                >
                  <FileSpreadsheet className="w-3.5 h-3.5" />
                  <span>{label}</span>
                </button>
              );
            })}
          </div>

          {/* Active File Info Bar & PIC Configuration */}
          <div className="bg-white rounded-card border border-border px-5 py-3.5 space-y-3 shadow-sm text-xs">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-center gap-2 font-medium text-ink">
                <FileSpreadsheet className="w-4 h-4 text-teal" />
                <span className="font-semibold">{activeItem.file.name}</span>
                <span className="text-ink-secondary">·</span>
                <span className="text-ink-secondary">
                  {formatAngka(activePreview.total_baris)} baris terbaca
                </span>
                <span className="text-ink-secondary">·</span>
                <Badge variant="blue">{formatJenisSumber(activePreview.jenis_sumber)}</Badge>
              </div>
              <button
                type="button"
                onClick={handleReset}
                className="text-teal hover:text-teal-hover font-semibold hover:underline"
              >
                Ganti file
              </button>
            </div>

            {/* PIC Selector / Read-only text */}
            <div className="flex flex-wrap items-center justify-between gap-3 pt-2.5 border-t border-border/60">
              {isAdmin ? (
                <div className="flex flex-wrap items-center gap-3">
                  <label
                    htmlFor={`pic-select-${activePreview.preview_token}`}
                    className="font-semibold text-ink"
                  >
                    PIC untuk data file ini
                  </label>
                  <select
                    id={`pic-select-${activePreview.preview_token}`}
                    aria-label="PIC untuk data file ini"
                    value={picPerToken[activePreview.preview_token] ?? user?.id ?? ''}
                    onChange={(e) => {
                      const newPicId = Number(e.target.value);
                      setPicPerToken((prev) => ({
                        ...prev,
                        [activePreview.preview_token]: newPicId,
                      }));
                    }}
                    className="px-3 py-1.5 bg-white border border-border rounded-control text-ink text-xs font-medium focus:outline-none focus:ring-1 focus:ring-teal"
                  >
                    {combinedUserOptions.map((u) => (
                      <option key={u.id} value={u.id}>
                        {u.name}
                      </option>
                    ))}
                  </select>
                  {previewFiles.length > 1 && (
                    <button
                      type="button"
                      onClick={handleApplyToAllTabs}
                      className="px-3 py-1.5 bg-surface hover:bg-surface-tableHeader border border-border text-ink text-xs font-medium rounded-control transition-colors shadow-sm"
                    >
                      Terapkan ke semua file
                    </button>
                  )}
                </div>
              ) : (
                <div className="flex items-center gap-1.5 text-ink">
                  <span className="font-medium text-ink-secondary">PIC: {user?.name || 'Anda'}</span>
                </div>
              )}

              {previewFiles.length === 1 && (
                <button
                  type="button"
                  onClick={handleConfirmSingle}
                  disabled={activePreview.baris_baru === 0 || confirmSingleMutation.isPending}
                  className="px-3.5 py-1.5 bg-teal hover:bg-teal-hover active:bg-teal text-white text-xs font-semibold rounded-control shadow-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1.5"
                >
                  {confirmSingleMutation.isPending && (
                    <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                  )}
                  Konfirmasi file ini
                </button>
              )}
            </div>
          </div>

          {/* 6 Kartu Angka Metrik */}
          <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(activePreview.baris_baru)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">Baris baru</div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(activePreview.baris_sudah_ada)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">
                Sudah ada (dilewati)
              </div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(activePreview.duplikat_dalam_file)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">
                ID dobel dalam file
              </div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(activePreview.baris_error)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">Baris error</div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(activePreview.baris_bukan_bpjs)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">Bukan BPJS</div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(activePreview.baris_ditolak_asuransi || 0)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">Ditolak asuransi</div>
            </div>
          </div>

          {/* Klasifikasi SEP & Jenis Layanan Baru */}
          <div className="bg-white rounded-card border border-border p-5 shadow-sm space-y-3.5 text-xs">
            {/* Rincian SEP */}
            <div className="flex flex-wrap items-center gap-2">
              <span className="font-semibold text-ink">Klasifikasi SEP:</span>
              <Badge variant="ok">Valid {formatAngka(activePreview.sep.valid)}</Badge>
              <Badge variant="inap">
                Rawat inap {formatAngka(activePreview.sep.rawat_inap)}
              </Badge>
              <Badge variant="gray">
                Batal {formatAngka(activePreview.sep.batal || 0)}
              </Badge>
              <Badge variant="bad">
                Tidak valid {formatAngka(activePreview.sep.tidak_valid)}
              </Badge>
              <span className="text-ink-secondary mx-1">·</span>
              <Badge variant="blue">
                SEP bersama: {formatAngka(activePreview.sep_bersama.jumlah_sep)} SEP (
                {formatAngka(activePreview.sep_bersama.jumlah_kunjungan)} kunjungan)
              </Badge>
            </div>

            {/* Jenis Layanan Baru */}
            {activePreview.jenis_layanan_baru && (
              <div>
                <div className="font-semibold text-ink mb-1.5">
                  Jenis layanan baru yang akan dibuat ({activePreview.jenis_layanan_baru.length})
                </div>
                {activePreview.jenis_layanan_baru.length > 0 ? (
                  <div className="flex flex-wrap items-center gap-1.5">
                    {activePreview.jenis_layanan_baru.slice(0, 6).map((poli, idx) => (
                      <span
                        key={idx}
                        className="px-2.5 py-0.5 rounded-full text-xs font-medium bg-surface border border-border text-ink"
                      >
                        {poli}
                      </span>
                    ))}
                    {activePreview.jenis_layanan_baru.length > 6 && (
                      <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-surface text-ink-secondary">
                        +{activePreview.jenis_layanan_baru.length - 6} lainnya
                      </span>
                    )}
                  </div>
                ) : (
                  <span className="text-xs text-ink-secondary italic">
                    Tidak ada jenis layanan baru yang perlu ditambahkan.
                  </span>
                )}
              </div>
            )}
          </div>

          {/* Tabel Pratinjau Lengkap GET /imports/preview/{token}/baris */}
          <ImportPreviewTable token={activePreview.preview_token} />

          {/* Ringkasan Singkat per File Sebelum Konfirmasi */}
          <div className="bg-white rounded-card border border-border p-3.5 shadow-sm text-xs space-y-1.5">
            <div className="font-semibold text-ink">Ringkasan Penanggung Jawab (PIC):</div>
            <div className="flex flex-wrap items-center gap-2 text-ink">
              {previewFiles.map((item, idx) => {
                const token = item.preview.preview_token;
                const targetPicId = picPerToken[token] ?? user?.id;
                const foundPic = combinedUserOptions.find((u) => u.id === targetPicId);
                const targetPicName = foundPic?.name ?? (targetPicId === user?.id ? user?.name : undefined) ?? '—';
                const jenis = formatJenisSumber(item.preview.jenis_sumber);
                return (
                  <Badge key={idx} variant="blue">
                    {`${jenis} -> ${targetPicName}`}
                  </Badge>
                );
              })}
            </div>
          </div>

          {/* Bottom Bar: Tombol Konfirmasi Batch */}
          <div className="flex flex-wrap items-center justify-between gap-4 pt-2">
            <p className="text-xs text-ink-secondary">
              Pratinjau berlaku 60 menit dan hanya dapat dikonfirmasi oleh Anda.
            </p>

            <div className="flex items-center gap-2.5">
              <button
                type="button"
                onClick={handleReset}
                className="px-4 py-2 bg-white border border-border hover:bg-surface text-ink text-xs font-medium rounded-control shadow-sm transition-colors"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={handleConfirmAll}
                disabled={totalBarisBaruSemua === 0 || batchConfirmMutation.isPending}
                className="px-5 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white text-xs font-semibold rounded-control shadow-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1.5"
              >
                {batchConfirmMutation.isPending && (
                  <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                )}
                Konfirmasi semua ({previewFiles.length} file)
              </button>
            </div>
          </div>
        </div>
      )}

      {/* LANGKAH 3: Selesai (Hasil per File) */}
      {step === 3 && batchResults.length > 0 && (
        <div className="bg-white rounded-card border border-border p-8 shadow-sm max-w-xl mx-auto space-y-5">
          <div className="text-center space-y-2">
            <div className="w-16 h-16 rounded-full bg-[#DCF3E8] text-[#0B5A3A] flex items-center justify-center mx-auto">
              <CheckCircle2 className="w-10 h-10" />
            </div>
            <h2 className="text-lg font-bold text-ink">Import Berhasil Diselesaikan</h2>
            <p className="text-xs text-ink-secondary">
              Sebanyak{' '}
              <strong className="text-ink">
                {formatAngka(batchResults.reduce((sum, r) => sum + r.jumlah_baru, 0))} baris baru
              </strong>{' '}
              dari {batchResults.length} file berhasil disimpan ke database.
            </p>
          </div>

          {/* Banner Pemberitahuan Rencana */}
          {pemberitahuanBaruCount > 0 && (
            <div
              data-testid="banner-pemberitahuan-rencana"
              className="bg-amber-50 border border-amber-200 rounded-card p-4 flex items-center justify-between gap-3 text-xs"
            >
              <div className="flex items-start gap-2.5 text-amber-900">
                <Bell className="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
                <div>
                  <p className="font-semibold">
                    {pemberitahuanBaruCount} kunjungan baru cocok dengan rencana kasus!
                  </p>
                  <p className="text-amber-700 text-[11px] mt-0.5">
                    Kunjungan pasien sesuai tanggal rencana yang sebelumnya ditentukan telah masuk ke sistem.
                  </p>
                </div>
              </div>
              <Link
                to="/pemberitahuan"
                className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-control shadow-sm shrink-0 text-xs"
              >
                <span>Lihat Pemberitahuan</span>
                <ArrowRight className="w-3.5 h-3.5" />
              </Link>
            </div>
          )}

          {/* Daftar Hasil per File */}
          <div className="space-y-3">
            {batchResults.map((result) => (
              <div
                key={result.import_id}
                className="bg-surface rounded-control p-3.5 border border-border text-xs space-y-2"
              >
                <div className="flex items-center justify-between font-semibold text-ink">
                  <div className="flex items-center gap-2 truncate pr-2">
                    <FileSpreadsheet className="w-4 h-4 text-teal flex-shrink-0" />
                    <span className="truncate">{result.nama_file}</span>
                  </div>
                  <Badge variant="blue">{formatJenisSumber(result.jenis_sumber)}</Badge>
                </div>

                <div className="grid grid-cols-3 gap-2 text-ink-secondary text-[11px] pt-1.5 border-t border-border/60">
                  <div>
                    Baris baru:{' '}
                    <span className="font-semibold text-teal">
                      +{formatAngka(result.jumlah_baru)}
                    </span>
                  </div>
                  <div>
                    Dilewati:{' '}
                    <span className="font-semibold text-ink">
                      {formatAngka(result.jumlah_dilewati)}
                    </span>
                  </div>
                  <div>
                    Error:{' '}
                    <span className="font-semibold text-badge-bad-text">
                      {formatAngka(result.jumlah_error)}
                    </span>
                  </div>
                </div>

                {result.pic && (
                  <div className="text-[11px] text-ink-secondary pt-0.5">
                    PIC penanggung jawab: <span className="font-semibold text-ink">{result.pic.name}</span>
                  </div>
                )}
              </div>
            ))}
          </div>

          <div className="flex items-center justify-center gap-3 pt-2">
            <button
              type="button"
              onClick={handleReset}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-border hover:bg-surface text-ink text-xs font-medium rounded-control shadow-sm"
            >
              <RotateCcw className="w-3.5 h-3.5" />
              Import File Lain
            </button>
            <button
              type="button"
              onClick={() => navigate('/kasus')}
              className="inline-flex items-center gap-1.5 px-4 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white text-xs font-semibold rounded-control shadow-sm"
            >
              Lihat Tabel Kasus
              <ArrowRight className="w-3.5 h-3.5" />
            </button>
          </div>
        </div>
      )}

      {/* PANEL RIWAYAT IMPORT (GET /imports) */}
      <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden mt-8">
        <div className="px-5 py-3.5 border-b border-border flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Clock className="w-4 h-4 text-teal" />
            <span className="text-xs font-semibold text-ink">
              Riwayat Batch Import
            </span>
          </div>
        </div>

        {isLoadingHistory ? (
          <div className="p-4 text-xs text-ink-secondary animate-pulse">
            Memuat riwayat import...
          </div>
        ) : history.length > 0 ? (
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse text-xs">
              <thead>
                <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase">
                  <th className="py-3 px-4 min-w-[280px]">NAMA FILE</th>
                  <th className="py-3 px-4 whitespace-nowrap">JENIS SUMBER</th>
                  <th className="py-3 px-4 whitespace-nowrap">RENTANG TANGGAL</th>
                  <th className="py-3 px-4 whitespace-nowrap">JUMLAH</th>
                  <th className="py-3 px-4 whitespace-nowrap">STATUS</th>
                  <th className="py-3 px-4 whitespace-nowrap">PIC</th>
                  <th className="py-3 px-4 whitespace-nowrap">DIIMPORT OLEH</th>
                  <th className="py-3 px-4 whitespace-nowrap">TANGGAL IMPORT</th>
                  <th className="py-3 px-4 whitespace-nowrap text-right">AKSI</th>
                </tr>
              </thead>
              <tbody>
                {history.map((batch) => {
                  const isDeleted = batch.status === 'dihapus';
                  return (
                    <tr key={batch.id} className="border-b border-border/50 hover:bg-surface/30">
                      <td className="py-3 px-4 font-medium text-ink">
                        <div className="flex items-start gap-2.5">
                          <FileSpreadsheet className="w-4 h-4 text-teal flex-shrink-0 mt-0.5" />
                          <span className="font-semibold text-ink break-all leading-relaxed" title={batch.nama_file}>
                            {batch.nama_file}
                          </span>
                        </div>
                      </td>
                      <td className="py-3 px-4 whitespace-nowrap">
                        <Badge variant="blue">
                          {formatJenisSumber(batch.jenis_sumber)}
                        </Badge>
                      </td>
                      <td className="py-3 px-4 whitespace-nowrap text-ink-secondary">
                        {formatRentangTanggal(batch.tanggal_awal, batch.tanggal_akhir)}
                      </td>
                      <td className="py-3 px-4 whitespace-nowrap font-semibold text-teal">
                        +{formatAngka(batch.jumlah_baru)}
                      </td>
                      <td className="py-3 px-4 whitespace-nowrap">
                        {isDeleted ? (
                          <Badge
                            variant="gray"
                            title={`Dihapus oleh ${batch.dihapus_oleh || 'sistem'} pada ${formatTanggalWaktu(batch.dihapus_pada)}`}
                          >
                            Dihapus
                          </Badge>
                        ) : (
                          <Badge variant="ok">Aktif</Badge>
                        )}
                      </td>
                      <td className="py-3 px-4 whitespace-nowrap text-ink font-medium">
                        {batch.pic?.name || '—'}
                      </td>
                      <td className="py-3 px-4 whitespace-nowrap text-ink font-medium">{batch.diimport_oleh || '—'}</td>
                      <td className="py-3 px-4 whitespace-nowrap text-ink-secondary">
                        {formatTanggalWaktu(batch.created_at)}
                      </td>
                      <td className="py-3 px-4 whitespace-nowrap text-right">
                        <div className="flex items-center justify-end gap-3">
                          <Link
                            to={`/kasus?import_batch_id=${batch.id}`}
                            className="text-teal hover:text-teal-hover font-medium underline underline-offset-2"
                          >
                            Lihat data
                          </Link>
                          {isAdmin && !isDeleted && (
                            <button
                              type="button"
                              onClick={() => setSelectedBatchToDelete(batch)}
                              className="text-badge-bad-text hover:text-[#85180f] font-medium underline underline-offset-2"
                            >
                              Hapus data file ini
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="p-6 text-center text-xs text-ink-secondary">
            Belum ada riwayat batch import yang tersimpan.
          </div>
        )}
      </div>

      {/* Dialog Hapus Data File Import */}
      <HapusImportDialog
        isOpen={!!selectedBatchToDelete}
        onClose={() => setSelectedBatchToDelete(null)}
        batch={selectedBatchToDelete}
      />
    </div>
  );
};
