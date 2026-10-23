import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import {
  Bell,
  Calendar,
  Users,
  CheckCircle2,
  XCircle,
  Clock,
  Loader2,
  AlertCircle,
} from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { SepBadge } from '@/components/ui/SepBadge';
import { GabungTagihanDialog } from '@/features/kunjungan/GabungTagihanDialog';
import { pemberitahuanApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { formatTanggalWaktu } from '@/lib/format';
import { useToast } from '@/components/ui/Toast';
import { PemberitahuanRencanaItem, Kunjungan } from '@/api/types';

export const PemberitahuanPage: React.FC = () => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();

  const [statusFilter, setStatusFilter] = useState<'baru' | 'semua'>('baru');
  const [filterSaya, setFilterSaya] = useState<boolean>(false);
  const [page, setPage] = useState<number>(1);

  // State untuk membuka GabungTagihanDialog
  const [mergeDialogState, setMergeDialogState] = useState<{
    isOpen: boolean;
    initialVisitId?: number;
    initialSelectedIds?: number[];
    initialKategoriId?: number | null;
  }>({
    isOpen: false,
  });

  // Query daftar pemberitahuan
  const {
    data: response,
    isLoading,
    isError,
    refetch,
  } = useQuery({
    queryKey: queryKeys.pemberitahuan.list({
      status: statusFilter,
      saya: filterSaya,
      page,
    }),
    queryFn: () =>
      pemberitahuanApi.list({
        status: statusFilter,
        saya: filterSaya,
        page,
        per_page: 20,
      }),
  });

  const listPemberitahuan = response?.data || [];
  const meta = response?.meta || { current_page: 1, per_page: 20, total: 0 };

  // Mutasi untuk memperbarui status pemberitahuan
  const updateStatusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'ditangani' | 'diabaikan' }) =>
      pemberitahuanApi.updateStatus(id, status),
    onSuccess: (_, variables) => {
      addToast({
        type: 'success',
        title: 'Status Diperbarui',
        message:
          variables.status === 'ditangani'
            ? 'Pemberitahuan ditandai sebagai ditangani.'
            : 'Pemberitahuan telah diabaikan.',
      });
      queryClient.invalidateQueries({ queryKey: queryKeys.pemberitahuan.all });
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
    },
    onError: () => {
      addToast({
        type: 'error',
        title: 'Gagal Memperbarui Status',
        message: 'Terjadi kesalahan saat memperbarui status pemberitahuan.',
      });
    },
  });

  const handleBuatKelompok = (item: PemberitahuanRencanaItem) => {
    setMergeDialogState({
      isOpen: true,
      initialVisitId: item.rencana.id,
      initialSelectedIds: [item.rencana.id, item.cocok.id],
      initialKategoriId: item.rencana.potensi_pending_id,
    });
  };

  return (
    <div className="p-6 max-w-7xl mx-auto space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <div className="w-8 h-8 rounded-full bg-teal/10 flex items-center justify-center text-teal">
              <Bell className="w-4 h-4" />
            </div>
            <h1 className="text-xl font-bold text-ink">Pemberitahuan Rencana</h1>
          </div>
          <p className="text-xs text-ink-secondary mt-1">
            Daftar kecocokan kunjungan pasien dengan tanggal rencana yang telah ditetapkan
          </p>
        </div>

        {/* Filter Bar */}
        <div className="flex flex-wrap items-center gap-3">
          {/* Filter Status: Baru / Semua */}
          <div className="inline-flex rounded-control border border-border bg-white p-0.5 shadow-sm">
            <button
              type="button"
              onClick={() => {
                setStatusFilter('baru');
                setPage(1);
              }}
              className={`px-3 py-1.5 text-xs font-medium rounded-[4px] transition-colors ${
                statusFilter === 'baru'
                  ? 'bg-teal text-white shadow-sm'
                  : 'text-ink-secondary hover:text-ink'
              }`}
            >
              Baru
            </button>
            <button
              type="button"
              onClick={() => {
                setStatusFilter('semua');
                setPage(1);
              }}
              className={`px-3 py-1.5 text-xs font-medium rounded-[4px] transition-colors ${
                statusFilter === 'semua'
                  ? 'bg-teal text-white shadow-sm'
                  : 'text-ink-secondary hover:text-ink'
              }`}
            >
              Semua
            </button>
          </div>

          {/* Filter: Milik Saya */}
          <label className="flex items-center gap-2 text-xs font-medium text-ink bg-white border border-border px-3 py-1.5 rounded-control cursor-pointer select-none shadow-sm hover:bg-surface">
            <input
              type="checkbox"
              checked={filterSaya}
              onChange={(e) => {
                setFilterSaya(e.target.checked);
                setPage(1);
              }}
              className="rounded border-border text-teal focus:ring-teal cursor-pointer"
            />
            <span>Milik saya</span>
          </label>
        </div>
      </div>

      {/* Content */}
      {isLoading ? (
        <div className="flex flex-col items-center justify-center p-12 text-ink-secondary">
          <Loader2 className="w-6 h-6 animate-spin text-teal mb-2" />
          <span className="text-xs">Memuat pemberitahuan rencana...</span>
        </div>
      ) : isError ? (
        <div className="p-4 bg-bad/10 border border-bad/20 rounded-control flex items-center justify-between text-xs text-bad">
          <div className="flex items-center gap-2">
            <AlertCircle className="w-4 h-4" />
            <span>Gagal memuat pemberitahuan rencana. Silakan coba lagi.</span>
          </div>
          <button
            type="button"
            onClick={() => refetch()}
            className="font-medium underline hover:text-bad/80"
          >
            Muat ulang
          </button>
        </div>
      ) : listPemberitahuan.length === 0 ? (
        <div className="p-12 text-center bg-white border border-border rounded-card shadow-sm space-y-2">
          <Bell className="w-8 h-8 mx-auto text-ink-secondary/40" />
          <h3 className="text-sm font-semibold text-ink">Tidak ada pemberitahuan</h3>
          <p className="text-xs text-ink-secondary max-w-sm mx-auto">
            {statusFilter === 'baru'
              ? 'Tidak ada pemberitahuan berstatus baru yang membutuhkan penanganan saat ini.'
              : 'Belum ada data pemberitahuan kecocokan kunjungan.'}
          </p>
        </div>
      ) : (
        <div className="space-y-4">
          <div className="grid grid-cols-1 gap-4">
            {listPemberitahuan.map((item) => {
              const isBaru = item.status === 'baru';
              const isDitangani = item.status === 'ditangani';
              const isDiabaikan = item.status === 'diabaikan';

              // Buat pseudo Kunjungan untuk SepBadge
              const pseudoCocokKunjungan: Kunjungan = {
                id: item.cocok.id,
                id_kunjungan_simrs: item.cocok.id,
                tgl_registrasi: item.cocok.tgl_registrasi,
                no_rm: item.rencana.no_rm,
                nama_pasien: item.rencana.nama_pasien,
                jenis_layanan: item.cocok.jenis_layanan
                  ? { id: 0, nama: item.cocok.jenis_layanan, exclude_fragmentasi: false }
                  : null,
                no_sep: item.cocok.no_sep,
                sep_valid: item.cocok.sep_efektif === 'valid',
                sep_jenis: item.cocok.sep_efektif === 'valid' ? 'valid' : 'tidak_valid',
                sep_efektif: item.cocok.sep_efektif ?? 'tidak_valid',
                sep_ditandai: false,
                sep_override: null,
                sep_bersama: { jumlah_kunjungan: 1 },
                potensi_pending: null,
                sub_kategori: null,
                kendala: null,
                tindak_lanjut: null,
                status_kendala: null,
                status_klaim: null,
                pic: null,
                kelompok_id: item.cocok.kelompok_id,
                peran_gabung: item.cocok.kelompok_id ? 'digabung' : null,
                tarif: null,
                version: 1,
              };

              return (
                <div
                  key={item.id}
                  data-testid={`pemberitahuan-card-${item.id}`}
                  className="bg-white border border-border rounded-card p-5 shadow-sm space-y-4 hover:border-teal/30 transition-colors"
                >
                  {/* Top Bar: Status & Tanggal Kecocokan */}
                  <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-3">
                    <div className="flex items-center gap-2">
                      {isBaru && (
                        <span className="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-warning/20 text-[#7A4A04] border border-warning/40">
                          <span className="w-1.5 h-1.5 rounded-full bg-[#7A4A04]" />
                          Baru
                        </span>
                      )}
                      {isDitangani && (
                        <Badge variant="ok" className="text-[11px]">
                          Ditangani
                        </Badge>
                      )}
                      {isDiabaikan && (
                        <Badge variant="gray" className="text-[11px]">
                          Diabaikan
                        </Badge>
                      )}

                      <span className="text-xs font-semibold text-ink flex items-center gap-1">
                        <Calendar className="w-3.5 h-3.5 text-teal" />
                        <span>Kecocokan Tanggal: {formatTanggalWaktu(item.tanggal, false)}</span>
                      </span>
                    </div>

                    {/* Catatan penanganan bila sudah ditangani / diabaikan */}
                    {!isBaru && item.ditangani_oleh && (
                      <div className="text-[11px] text-ink-secondary flex items-center gap-1">
                        <Clock className="w-3 h-3" />
                        <span>
                          {isDitangani ? 'Ditangani' : 'Diabaikan'} oleh {item.ditangani_oleh.name} pada{' '}
                          {formatTanggalWaktu(item.ditangani_pada)}
                        </span>
                      </div>
                    )}
                  </div>

                  {/* Body: Dua Kolom (Kasus Rencana vs Kunjungan Cocok) */}
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {/* Kolom Kiri: Kasus Rencana */}
                    <div className="bg-surface rounded-control p-3.5 border border-border space-y-2">
                      <div className="text-xs font-bold text-ink uppercase tracking-wider text-teal">
                        KASUS YANG DIRENCANAKAN
                      </div>
                      <div className="space-y-1 text-xs">
                        <div className="flex justify-between">
                          <span className="text-ink-secondary">Nama Pasien:</span>
                          <span className="font-semibold text-ink text-right">
                            {item.rencana.nama_pasien}
                          </span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-ink-secondary">No. RM:</span>
                          <span className="font-mono text-ink text-right">{item.rencana.no_rm}</span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-ink-secondary">Kategori:</span>
                          <span className="font-medium text-ink text-right">
                            {item.rencana.kategori || '—'}
                          </span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-ink-secondary">
                            {item.rencana.label_tanggal || 'Tanggal Rencana'}:
                          </span>
                          <span className="font-semibold text-teal text-right">
                            {formatTanggalWaktu(item.rencana.tanggal_rencana, false)}
                          </span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-ink-secondary">PIC Kasus:</span>
                          <span className="font-medium text-ink text-right">
                            {item.rencana.pic || 'Belum ada'}
                          </span>
                        </div>
                      </div>
                    </div>

                    {/* Kolom Kanan: Kunjungan Cocok */}
                    <div className="bg-teal/5 rounded-control p-3.5 border border-teal/20 space-y-2">
                      <div className="text-xs font-bold text-teal uppercase tracking-wider">
                        KUNJUNGAN YANG COCOK
                      </div>
                      <div className="space-y-1 text-xs">
                        <div className="flex justify-between">
                          <span className="text-ink-secondary">Tgl. Registrasi:</span>
                          <span className="font-semibold text-ink text-right">
                            {formatTanggalWaktu(item.cocok.tgl_registrasi)}
                          </span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-ink-secondary">Layanan:</span>
                          <span className="font-medium text-ink text-right">
                            {item.cocok.jenis_layanan || '—'}
                          </span>
                        </div>
                        <div className="flex justify-between items-center">
                          <span className="text-ink-secondary">SEP:</span>
                          <div className="flex items-center gap-1.5">
                            <span className="font-mono text-ink text-right">
                              {item.cocok.no_sep || '—'}
                            </span>
                            <SepBadge kunjungan={pseudoCocokKunjungan} />
                          </div>
                        </div>
                        {item.cocok.kelompok_id && (
                          <div className="flex justify-between">
                            <span className="text-ink-secondary">Status Kelompok:</span>
                            <span className="text-teal font-medium text-right">
                              Kelompok #{item.cocok.kelompok_id}
                            </span>
                          </div>
                        )}
                      </div>
                    </div>
                  </div>

                  {/* Footer Actions */}
                  <div className="flex flex-wrap items-center justify-end gap-2 pt-1 border-t border-border/40">
                    <button
                      type="button"
                      onClick={() => handleBuatKelompok(item)}
                      className="px-3.5 py-1.5 bg-teal hover:bg-teal-hover text-white rounded-control text-xs font-medium transition-colors flex items-center gap-1.5 shadow-sm"
                    >
                      <Users className="w-3.5 h-3.5" />
                      <span>Buat kelompok</span>
                    </button>

                    {isBaru && (
                      <>
                        <button
                          type="button"
                          disabled={updateStatusMutation.isPending}
                          onClick={() =>
                            updateStatusMutation.mutate({ id: item.id, status: 'ditangani' })
                          }
                          className="px-3.5 py-1.5 border border-border bg-white hover:bg-surface text-ink rounded-control text-xs font-medium transition-colors flex items-center gap-1.5"
                        >
                          <CheckCircle2 className="w-3.5 h-3.5 text-ok" />
                          <span>Tandai ditangani</span>
                        </button>
                        <button
                          type="button"
                          disabled={updateStatusMutation.isPending}
                          onClick={() =>
                            updateStatusMutation.mutate({ id: item.id, status: 'diabaikan' })
                          }
                          className="px-3.5 py-1.5 text-bad hover:bg-bad/10 rounded-control text-xs font-medium transition-colors flex items-center gap-1.5"
                        >
                          <XCircle className="w-3.5 h-3.5" />
                          <span>Abaikan</span>
                        </button>
                      </>
                    )}
                  </div>
                </div>
              );
            })}
          </div>

          {/* Pagination */}
          {meta.total > meta.per_page && (
            <div className="flex items-center justify-between border-t border-border pt-4">
              <span className="text-xs text-ink-secondary">
                Menampilkan {(meta.current_page - 1) * meta.per_page + 1} -{' '}
                {Math.min(meta.current_page * meta.per_page, meta.total)} dari {meta.total} pemberitahuan
              </span>
              <div className="flex items-center gap-2">
                <button
                  type="button"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                  className="px-3 py-1 border border-border bg-white rounded-control text-xs font-medium disabled:opacity-50"
                >
                  Sebelumnya
                </button>
                <span className="text-xs font-medium text-ink">Halaman {page}</span>
                <button
                  type="button"
                  disabled={page * meta.per_page >= meta.total}
                  onClick={() => setPage((p) => p + 1)}
                  className="px-3 py-1 border border-border bg-white rounded-control text-xs font-medium disabled:opacity-50"
                >
                  Berikutnya
                </button>
              </div>
            </div>
          )}
        </div>
      )}

      {/* Gabung Tagihan Dialog */}
      <GabungTagihanDialog
        isOpen={mergeDialogState.isOpen}
        onClose={() => setMergeDialogState({ isOpen: false })}
        initialVisitId={mergeDialogState.initialVisitId}
        initialSelectedIds={mergeDialogState.initialSelectedIds}
        initialKategoriId={mergeDialogState.initialKategoriId ?? undefined}
        onSuccess={() => {
          queryClient.invalidateQueries({ queryKey: queryKeys.pemberitahuan.all });
          queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
        }}
      />
    </div>
  );
};
