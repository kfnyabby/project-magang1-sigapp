import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  useReactTable,
  getCoreRowModel,
  flexRender,
  ColumnDef,
} from '@tanstack/react-table';
import { kunjunganApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { Kunjungan } from '@/api/types';
import { Badge } from '@/components/ui/Badge';
import { SepBadge } from '@/components/ui/SepBadge';
import { formatTanggalWaktu } from '@/lib/format';
import { useToast } from '@/components/ui/Toast';
import { useKunjunganFilters } from './useKunjunganFilters';
import { KunjunganFilterBar } from './KunjunganFilterBar';
import { EditKasusDrawer } from './EditKasusDrawer';
import { SepOverrideDialog } from './SepOverrideDialog';
import { GabungTagihanDialog } from './GabungTagihanDialog';
import { DetailKelompokDialog } from './DetailKelompokDialog';
import { HapusKasusDialog } from './HapusKasusDialog';
import { HapusTerpilihDialog } from './HapusTerpilihDialog';
import { HapusSemuaDialog } from './HapusSemuaDialog';
import { AlertCircle, Download, FileUp, RefreshCw, MessageCircle, Trash2, Calendar } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ValidationError } from '@/api/client';
import { useAuth } from '@/context/AuthContext';
import { buildWhatsAppUrl, buildPicMessage } from '@/lib/whatsapp';

export const TabelKasusPage: React.FC = () => {
  const navigate = useNavigate();
  const toast = useToast();
  const queryClient = useQueryClient();
  const { user: currentUser } = useAuth();
  const isAdmin = currentUser?.role === 'admin_pic';
  const [isExporting, setIsExporting] = useState<boolean>(false);
  const [selectedKunjunganId, setSelectedKunjunganId] = useState<number | null>(null);
  const [isDrawerOpen, setIsDrawerOpen] = useState<boolean>(false);
  const [overrideKunjungan, setOverrideKunjungan] = useState<Kunjungan | null>(null);
  const [isOverrideModalOpen, setIsOverrideModalOpen] = useState<boolean>(false);
  const [mergeKunjungan, setMergeKunjungan] = useState<Kunjungan | null>(null);
  const [mergeInitialIds, setMergeInitialIds] = useState<number[] | undefined>(undefined);
  const [mergeInitialKategoriId, setMergeInitialKategoriId] = useState<number | undefined>(undefined);
  const [isMergeModalOpen, setIsMergeModalOpen] = useState<boolean>(false);
  const [detailKelompokId, setDetailKelompokId] = useState<number | null>(null);
  const [isDetailKelompokOpen, setIsDetailKelompokOpen] = useState<boolean>(false);
  const [deletingKunjungan, setDeletingKunjungan] = useState<Kunjungan | null>(null);
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [isBulkDeleteDialogOpen, setIsBulkDeleteDialogOpen] = useState<boolean>(false);
  const [isDeleteAllDialogOpen, setIsDeleteAllDialogOpen] = useState<boolean>(false);

  const {
    filters,
    searchInput,
    setSearchInput,
    updateFilters,
    setPage,
    resetAllFilters,
  } = useKunjunganFilters();

  // Fetch Kunjungan with TanStack Query
  const {
    data: response,
    isLoading,
    isError,
    error,
    refetch,
    isFetching,
  } = useQuery({
    queryKey: queryKeys.kunjungan.list(filters),
    queryFn: () => kunjunganApi.list(filters),
  });

  const kunjunganList = response?.data || [];
  const meta = response?.meta || { current_page: 1, per_page: 50, total: 0 };

  // Export Excel Handler
  const handleExport = async () => {
    setIsExporting(true);
    try {
      const { blob, filename } = await kunjunganApi.export(filters);
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.URL.revokeObjectURL(url);
      toast.success('File Excel berhasil diunduh.', 'Export Sukses');
    } catch (err) {
      if (err instanceof ValidationError) {
        toast.error(err.message, 'Gagal Export');
      } else {
        toast.error('Gagal mengekspor data kunjungan.', 'Kesalahan');
      }
    } finally {
      setIsExporting(false);
    }
  };

  const handleOpenDrawer = (k: Kunjungan) => {
    setSelectedKunjunganId(k.id);
    setIsDrawerOpen(true);
  };

  const handleOpenOverride = (k: Kunjungan) => {
    setOverrideKunjungan(k);
    setIsOverrideModalOpen(true);
  };

  // TanStack Table Column Definitions
  const columns: ColumnDef<Kunjungan>[] = [
    ...(isAdmin
      ? [
          {
            id: 'select',
            header: () => {
              const isAllSelected =
                kunjunganList.length > 0 &&
                kunjunganList.every((k) => selectedIds.includes(k.id));
              const isSomeSelected = kunjunganList.some((k) =>
                selectedIds.includes(k.id)
              );
              return (
                <div className="flex items-center justify-center">
                  <input
                    type="checkbox"
                    checked={isAllSelected}
                    ref={(el) => {
                      if (el) el.indeterminate = !isAllSelected && isSomeSelected;
                    }}
                    onChange={(e) => {
                      if (e.target.checked) {
                        const allPageIds = kunjunganList.map((k) => k.id);
                        setSelectedIds((prev) =>
                          Array.from(new Set([...prev, ...allPageIds]))
                        );
                      } else {
                        const pageIdSet = new Set(kunjunganList.map((k) => k.id));
                        setSelectedIds((prev) =>
                          prev.filter((id) => !pageIdSet.has(id))
                        );
                      }
                    }}
                    aria-label="Pilih semua baris pada halaman ini"
                    className="rounded border-border text-teal focus:ring-teal cursor-pointer"
                  />
                </div>
              );
            },
            cell: ({ row }: { row: { original: Kunjungan } }) => {
              const isChecked = selectedIds.includes(row.original.id);
              return (
                <div
                  className="flex items-center justify-center"
                  onClick={(e) => e.stopPropagation()}
                >
                  <input
                    type="checkbox"
                    checked={isChecked}
                    onChange={(e) => {
                      const id = row.original.id;
                      if (e.target.checked) {
                        setSelectedIds((prev) => [...prev, id]);
                      } else {
                        setSelectedIds((prev) => prev.filter((item) => item !== id));
                      }
                    }}
                    aria-label={`Pilih kunjungan ${row.original.nama_pasien}`}
                    className="rounded border-border text-teal focus:ring-teal cursor-pointer"
                  />
                </div>
              );
            },
          },
        ]
      : []),
    {
      accessorKey: 'tgl_registrasi',
      header: 'TANGGAL',
      cell: ({ row }) => (
        <span className="whitespace-nowrap font-medium text-ink">
          {formatTanggalWaktu(row.original.tgl_registrasi, false)}
        </span>
      ),
    },
    {
      accessorKey: 'no_rm',
      header: 'NO. RM',
      cell: ({ row }) => (
        <span className="font-mono text-ink text-xs">{row.original.no_rm}</span>
      ),
    },
    {
      accessorKey: 'nama_pasien',
      header: 'NAMA',
      cell: ({ row }) => (
        <span className="font-medium text-ink">{row.original.nama_pasien}</span>
      ),
    },
    {
      accessorKey: 'jenis_layanan',
      header: 'LAYANAN',
      cell: ({ row }) => (
        <span>{row.original.jenis_layanan?.nama || '—'}</span>
      ),
    },
    {
      id: 'sep',
      header: 'SEP',
      cell: ({ row }) => {
        const k = row.original;
        return (
          <div onClick={(e) => e.stopPropagation()}>
            <SepBadge
              kunjungan={k}
              onTandai={() => handleOpenOverride(k)}
              onUbahBatalkan={() => handleOpenOverride(k)}
            />
          </div>
        );
      },
    },
    {
      id: 'kategori',
      header: 'KATEGORI',
      cell: ({ row }) => {
        const k = row.original;
        if (!k.potensi_pending) {
          return <span className="text-ink-secondary italic">— belum diisi</span>;
        }

        return (
          <div className="space-y-0.5">
            <div className="flex items-center gap-1.5">
              <span className="font-medium text-ink">
                {k.potensi_pending.nama}
              </span>
              {k.peran_gabung === 'utama' && (
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    if (k.kelompok_id) {
                      setDetailKelompokId(k.kelompok_id);
                      setIsDetailKelompokOpen(true);
                    }
                  }}
                  className="focus:outline-none"
                  title="Lihat detail kelompok"
                >
                  <Badge variant="blue" className="text-[10px] px-1.5 py-0 hover:opacity-80 cursor-pointer">
                    Utama
                  </Badge>
                </button>
              )}
            </div>
            {k.sub_kategori && (
              <div className="text-[11px] text-ink-secondary leading-tight">
                {k.sub_kategori.nama}
              </div>
            )}
            {k.peran_gabung === 'digabung' && (
              <div>
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    if (k.kelompok_id) {
                      setDetailKelompokId(k.kelompok_id);
                      setIsDetailKelompokOpen(true);
                    }
                  }}
                  className="text-[11px] text-teal hover:text-teal-hover hover:underline italic focus:outline-none cursor-pointer"
                >
                  Digabung ke kelompok #{k.kelompok_id}
                </button>
              </div>
            )}
            {k.tanggal_rencana && (
              <div className="flex flex-wrap items-center gap-1 pt-0.5">
                <span className="inline-flex items-center gap-1 text-[10px] font-medium px-1.5 py-0.5 rounded bg-teal/10 text-teal border border-teal/20">
                  <Calendar className="w-2.5 h-2.5" />
                  <span>Rencana {formatTanggalWaktu(k.tanggal_rencana, false)}</span>
                </span>
                {Boolean(k.pemberitahuan_baru && k.pemberitahuan_baru > 0) && (
                  <span
                    className="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-warning/20 text-[#7A4A04] border border-warning/40 animate-pulse"
                    title="Ada kunjungan cocok yang baru terdeteksi"
                  >
                    <span className="w-1.5 h-1.5 rounded-full bg-[#7A4A04]" />
                    <span>Ada kecocokan</span>
                  </span>
                )}
              </div>
            )}
          </div>
        );
      },
    },
    {
      accessorKey: 'kendala',
      header: 'KENDALA',
      cell: ({ row }) => (
        <span className="text-xs text-ink/90 line-clamp-2">
          {row.original.kendala || '—'}
        </span>
      ),
    },
    {
      id: 'status_kendala',
      header: 'STATUS KENDALA',
      cell: ({ row }) => {
        const nama = row.original.status_kendala?.nama;
        if (!nama) return <span className="text-ink-secondary">—</span>;

        if (nama.toLowerCase().includes('selesai') && !nama.toLowerCase().includes('belum')) {
          return <Badge variant="ok">{nama}</Badge>;
        }
        return <Badge variant="amb">{nama}</Badge>;
      },
    },
    {
      id: 'status_klaim',
      header: 'STATUS KLAIM',
      cell: ({ row }) => {
        const k = row.original;
        if (k.peran_gabung === 'digabung') {
          return <Badge variant="gray">Digabung · terkunci</Badge>;
        }

        const nama = k.status_klaim?.nama;
        if (!nama) return <span className="text-ink-secondary">—</span>;

        if (nama.toLowerCase().includes('layak')) {
          return <Badge variant="ok">{nama}</Badge>;
        }
        return <Badge variant="gray">{nama}</Badge>;
      },
    },
    {
      id: 'pic',
      header: 'PIC',
      cell: ({ row }) => {
        const pic = row.original.pic;
        if (!pic) return <span className="text-ink-secondary">—</span>;

        const isOtherUser = Boolean(currentUser && pic.id !== currentUser.id);
        const hasWhatsApp = Boolean(pic.no_whatsapp);

        if (hasWhatsApp && isOtherUser) {
          const message = buildPicMessage(pic.name, currentUser?.name || 'Rekan');
          const waUrl = buildWhatsAppUrl(pic.no_whatsapp!, message);

          return (
            <a
              href={waUrl}
              target="_blank"
              rel="noopener noreferrer"
              aria-label={`Chat WhatsApp ${pic.name}`}
              onClick={(e) => e.stopPropagation()}
              className="inline-flex items-center gap-1 text-xs font-medium text-teal hover:underline focus:outline-none"
            >
              <span>{pic.name}</span>
              <MessageCircle className="w-3.5 h-3.5 flex-shrink-0 text-teal" />
            </a>
          );
        }

        // Bila nomor kosong atau PIC adalah user sendiri: teks biasa; untuk nomor kosong beri title "Nomor WhatsApp belum diisi"
        return (
          <span
            className="text-xs font-medium text-ink"
            title={!hasWhatsApp ? 'Nomor WhatsApp belum diisi' : undefined}
          >
            {pic.name}
          </span>
        );
      },
    },
    {
      id: 'aksi',
      header: '',
      cell: ({ row }) => {
        const isDigabung = row.original.peran_gabung === 'digabung';
        return (
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={(e) => {
                e.stopPropagation();
                handleOpenDrawer(row.original);
              }}
              className="text-teal hover:text-teal-hover font-medium text-xs hover:underline focus:outline-none"
            >
              {isDigabung ? 'Lihat' : 'Edit'}
            </button>
            <button
              type="button"
              onClick={(e) => {
                e.stopPropagation();
                setDeletingKunjungan(row.original);
              }}
              className="text-bad hover:text-bad/80 font-medium text-xs hover:underline focus:outline-none"
              title="Hapus data kunjungan"
            >
              Hapus
            </button>
          </div>
        );
      },
    },
  ];

  const table = useReactTable({
    data: kunjunganList,
    columns,
    getCoreRowModel: getCoreRowModel(),
    manualPagination: true,
  });

  const totalPages = Math.ceil(meta.total / meta.per_page) || 1;
  const startItem = meta.total === 0 ? 0 : (meta.current_page - 1) * meta.per_page + 1;
  const endItem = Math.min(meta.total, meta.current_page * meta.per_page);

  return (
    <div className="p-8 space-y-5">
      {/* Top Header Bar */}
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-3">
          <h1 className="text-xl font-bold text-ink">Tabel Kasus</h1>
          {isFetching && !isLoading && (
            <span className="text-xs text-ink-secondary flex items-center gap-1 animate-pulse">
              <RefreshCw className="w-3 h-3 animate-spin" />
              Menyinkronkan...
            </span>
          )}
        </div>

        <div className="flex items-center gap-2.5">
          {isAdmin && (
            <button
              type="button"
              onClick={() => setIsDeleteAllDialogOpen(true)}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-[#F2B0A8] text-bad hover:bg-[#FBE0DC]/40 text-xs font-medium rounded-control shadow-sm transition-colors"
              title="Hapus seluruh data kunjungan sistem"
            >
              <Trash2 className="w-3.5 h-3.5" />
              Hapus Semua Data
            </button>
          )}
          <button
            type="button"
            onClick={() => navigate('/imports')}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-border hover:bg-surface text-ink text-xs font-medium rounded-control shadow-sm transition-colors"
          >
            <FileUp className="w-3.5 h-3.5" />
            Import NUHA
          </button>
          <button
            type="button"
            onClick={handleExport}
            disabled={isExporting}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white text-xs font-medium rounded-control shadow-sm transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
          >
            <Download className="w-3.5 h-3.5" />
            {isExporting ? 'Mengunduh...' : 'Export Excel'}
          </button>
        </div>
      </div>

      {/* Filter Bar */}
      <KunjunganFilterBar
        filters={filters}
        searchInput={searchInput}
        setSearchInput={setSearchInput}
        updateFilters={updateFilters}
        resetAllFilters={resetAllFilters}
      />

      {/* Admin Bulk Selection Bar */}
      {isAdmin && selectedIds.length > 0 && (
        <div className="bg-[#F0FAF7] border border-teal/40 rounded-control p-2.5 px-3.5 flex items-center justify-between shadow-sm animate-fade-in">
          <div className="flex items-center gap-2 text-ink text-xs font-medium">
            <span className="inline-flex items-center justify-center bg-teal text-white text-[11px] font-bold rounded-full w-5 h-5">
              {selectedIds.length}
            </span>
            <span className="font-semibold text-teal-dark">
              {selectedIds.length} kunjungan dipilih
            </span>
          </div>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setSelectedIds([])}
              className="px-2.5 py-1.5 text-xs text-ink-secondary hover:text-ink hover:underline"
            >
              Batal Pilih
            </button>
            <button
              type="button"
              onClick={() => setIsBulkDeleteDialogOpen(true)}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-[#9B1C12] hover:bg-[#85180f] text-white text-xs font-medium rounded-control shadow-sm transition-colors"
            >
              <Trash2 className="w-3.5 h-3.5" />
              Hapus {selectedIds.length} Terpilih
            </button>
          </div>
        </div>
      )}

      {/* Main Table Container */}
      <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden">
        {/* Error State */}
        {isError && (
          <div className="p-8 text-center space-y-3">
            <div className="inline-flex items-center justify-center w-10 h-10 rounded-full bg-badge-bad-bg text-badge-bad-text">
              <AlertCircle className="w-5 h-5" />
            </div>
            <p className="text-xs text-ink font-medium">
              {(error as Error)?.message || 'Gagal memuat data kunjungan.'}
            </p>
            <button
              type="button"
              onClick={() => refetch()}
              className="px-3.5 py-1.5 bg-white border border-border hover:bg-surface text-ink text-xs font-medium rounded-control shadow-sm"
            >
              Coba lagi
            </button>
          </div>
        )}

        {/* Loading Skeleton State */}
        {isLoading && (
          <div className="p-8 space-y-3">
            <div className="h-6 bg-surface-tableHeader rounded animate-pulse w-full mb-4" />
            {[...Array(6)].map((_, i) => (
              <div
                key={i}
                className="h-10 bg-surface rounded animate-pulse w-full"
              />
            ))}
          </div>
        )}

        {/* Loaded Data Table */}
        {!isLoading && !isError && (
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse" role="table">
              <thead>
                {table.getHeaderGroups().map((headerGroup) => (
                  <tr
                    key={headerGroup.id}
                    className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary tracking-wider uppercase select-none"
                  >
                    {headerGroup.headers.map((header) => (
                      <th key={header.id} className="py-2.5 px-3">
                        {header.isPlaceholder
                          ? null
                          : flexRender(
                              header.column.columnDef.header,
                              header.getContext()
                            )}
                      </th>
                    ))}
                  </tr>
                ))}
              </thead>
              <tbody>
                {table.getRowModel().rows.length > 0 ? (
                  table.getRowModel().rows.map((row) => {
                    const isDigabung = row.original.peran_gabung === 'digabung';
                    return (
                      <tr
                        key={row.id}
                        tabIndex={0}
                        role="row"
                        aria-label={`Kunjungan ${row.original.nama_pasien}`}
                        onKeyDown={(e) => {
                          if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            handleOpenDrawer(row.original);
                          }
                        }}
                        onClick={() => handleOpenDrawer(row.original)}
                        className={cn(
                          'border-b border-border/50 text-xs transition-colors hover:bg-surface/50 cursor-pointer focus:outline-none focus:bg-teal/5 focus:ring-1 focus:ring-teal',
                          isDigabung && 'bg-[#F9FBFA] text-ink/80'
                        )}
                      >
                        {row.getVisibleCells().map((cell) => (
                          <td key={cell.id} className="py-2.5 px-3 align-top">
                            {flexRender(
                              cell.column.columnDef.cell,
                              cell.getContext()
                            )}
                          </td>
                        ))}
                      </tr>
                    );
                  })
                ) : (
                  <tr>
                    <td
                      colSpan={columns.length}
                      className="py-12 text-center text-xs text-ink-secondary"
                    >
                      Tidak ada data kunjungan yang cocok dengan filter.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Pagination Footer */}
      {!isLoading && !isError && meta.total > 0 && (
        <div className="flex flex-wrap items-center justify-between gap-4 pt-1">
          <p className="text-xs text-ink-secondary">
            Menampilkan {startItem}–{endItem} dari {meta.total} kunjungan
          </p>

          <div className="flex items-center gap-2">
            <button
              type="button"
              disabled={meta.current_page <= 1}
              onClick={() => setPage(meta.current_page - 1)}
              className="px-3.5 py-1.5 bg-white border border-border rounded-control text-xs font-medium text-ink hover:bg-surface disabled:opacity-40 disabled:cursor-not-allowed shadow-sm transition-colors"
            >
              ‹ Sebelumnya
            </button>
            <button
              type="button"
              disabled={meta.current_page >= totalPages}
              onClick={() => setPage(meta.current_page + 1)}
              className="px-3.5 py-1.5 bg-white border border-border rounded-control text-xs font-medium text-ink hover:bg-surface disabled:opacity-40 disabled:cursor-not-allowed shadow-sm transition-colors"
            >
              Berikutnya ›
            </button>
          </div>
        </div>
      )}

      {/* Edit Kasus Drawer */}
      <EditKasusDrawer
        isOpen={isDrawerOpen}
        onClose={() => {
          setIsDrawerOpen(false);
          setSelectedKunjunganId(null);
        }}
        kunjunganId={selectedKunjunganId}
        onOpenMerge={(k, cocokVisitId, initialKategoriId) => {
          setMergeKunjungan(k);
          if (cocokVisitId) {
            setMergeInitialIds([k.id, cocokVisitId]);
          } else {
            setMergeInitialIds([k.id]);
          }
          setMergeInitialKategoriId(initialKategoriId ?? k.potensi_pending?.id);
          setIsMergeModalOpen(true);
        }}
        onOpenDetailKelompok={(id) => {
          setDetailKelompokId(id);
          setIsDetailKelompokOpen(true);
        }}
      />

      {/* Override SEP Dialog */}
      <SepOverrideDialog
        isOpen={isOverrideModalOpen}
        onClose={() => {
          setIsOverrideModalOpen(false);
          setOverrideKunjungan(null);
        }}
        kunjungan={overrideKunjungan}
        onSuccess={() => {
          queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
        }}
      />

      {/* Gabung Tagihan Dialog */}
      <GabungTagihanDialog
        isOpen={isMergeModalOpen}
        onClose={() => {
          setIsMergeModalOpen(false);
          setMergeKunjungan(null);
          setMergeInitialIds(undefined);
          setMergeInitialKategoriId(undefined);
        }}
        kunjungan={mergeKunjungan}
        initialSelectedIds={mergeInitialIds}
        initialKategoriId={mergeInitialKategoriId}
        onSuccess={() => {
          queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
        }}
      />

      {/* Detail Kelompok Dialog */}
      <DetailKelompokDialog
        isOpen={isDetailKelompokOpen}
        onClose={() => {
          setIsDetailKelompokOpen(false);
          setDetailKelompokId(null);
        }}
        kelompokId={detailKelompokId}
        onDissolved={() => {
          queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
        }}
        onUpdated={() => {
          queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
        }}
        onSelectKasus={(kunjunganId) => {
          setIsDetailKelompokOpen(false);
          setDetailKelompokId(null);
          setSelectedKunjunganId(kunjunganId);
          setIsDrawerOpen(true);
        }}
      />

      {/* Hapus Kasus Dialog */}
      <HapusKasusDialog
        isOpen={Boolean(deletingKunjungan)}
        onClose={() => setDeletingKunjungan(null)}
        kunjungan={deletingKunjungan}
        onSuccess={() => {
          setDeletingKunjungan(null);
        }}
      />

      {/* Hapus Terpilih Dialog (Khusus Admin) */}
      <HapusTerpilihDialog
        isOpen={isBulkDeleteDialogOpen}
        onClose={() => setIsBulkDeleteDialogOpen(false)}
        selectedKunjungan={kunjunganList.filter((k) => selectedIds.includes(k.id))}
        onSuccess={() => {
          setSelectedIds([]);
        }}
      />

      {/* Hapus Semua Dialog (Khusus Admin) */}
      <HapusSemuaDialog
        isOpen={isDeleteAllDialogOpen}
        onClose={() => setIsDeleteAllDialogOpen(false)}
        onSuccess={() => {
          setSelectedIds([]);
        }}
      />
    </div>
  );
};
