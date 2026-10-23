import React, { useEffect, useState, useMemo } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { X, Loader2, AlertCircle, RefreshCw, Layers, MessageCircle, Trash2 } from 'lucide-react';
import { Kunjungan, KunjunganListResponse, MasterItem, UserOption } from '@/api/types';
import { kunjunganApi, masterApi, pemberitahuanApi } from '@/api/endpoints';
import { PemberitahuanRencanaItem } from '@/api/types';
import { queryKeys } from '@/lib/query-keys';
import { Badge } from '@/components/ui/Badge';
import { SepBadge } from '@/components/ui/SepBadge';
import { formatTanggalWaktu, formatRupiah, parseRupiah } from '@/lib/format';
import { useToast } from '@/components/ui/Toast';
import { ApiError, ValidationError } from '@/api/client';
import { SepOverrideDialog } from './SepOverrideDialog';
import { HapusKasusDialog } from './HapusKasusDialog';
import { KecocokanRencanaDialog } from './KecocokanRencanaDialog';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';
import { useAuth } from '@/context/AuthContext';
import { buildWhatsAppUrl, buildPicMessage } from '@/lib/whatsapp';

const editKasusSchema = z.object({
  potensi_pending_id: z.number().nullable(),
  sub_kategori_id: z.number().nullable(),
  kendala: z.string().nullable(),
  tanggal_rencana: z.string().nullable().optional(),
  tindak_lanjut: z.string().nullable(),
  status_kendala_id: z.number().nullable(),
  status_klaim_id: z.number().nullable(),
  pic_id: z.number().nullable(),
  tarif: z.number().nullable(),
});

type EditKasusFormData = z.infer<typeof editKasusSchema>;

interface EditKasusDrawerProps {
  isOpen: boolean;
  onClose: () => void;
  kunjunganId: number | null;
  onOpenMerge?: (kunjungan: Kunjungan, cocokVisitId?: number, initialKategoriId?: number) => void;
  onOpenDetailKelompok?: (kelompokId: number) => void;
}

export const EditKasusDrawer: React.FC<EditKasusDrawerProps> = ({
  isOpen,
  onClose,
  kunjunganId,
  onOpenMerge,
  onOpenDetailKelompok,
}) => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();
  const { user: currentUser } = useAuth();

  const [hasConflict, setHasConflict] = useState(false);
  const [isReloading, setIsReloading] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isCancellingOverride, setIsCancellingOverride] = useState(false);
  const [isOverrideModalOpen, setIsOverrideModalOpen] = useState(false);
  const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
  const [currentVersion, setCurrentVersion] = useState<number>(1);
  const [tarifDisplay, setTarifDisplay] = useState<string>('');
  const [matchData, setMatchData] = useState<{
    kunjungan: Kunjungan;
    notif: PemberitahuanRencanaItem;
  } | null>(null);

  // Initial baseline data to compute diff
  const [baselineValues, setBaselineValues] = useState<EditKasusFormData>({
    potensi_pending_id: null,
    sub_kategori_id: null,
    kendala: null,
    tanggal_rencana: '',
    tindak_lanjut: null,
    status_kendala_id: null,
    status_klaim_id: null,
    pic_id: null,
    tarif: null,
  });

  // Fetch Kunjungan detail
  const {
    data: kunjungan,
    isLoading: isLoadingKunjungan,
    isError: isErrorKunjungan,
    refetch: refetchKunjungan,
  } = useQuery({
    queryKey: kunjunganId ? queryKeys.kunjungan.detail(kunjunganId) : ['kunjungan', 'none'],
    queryFn: () => kunjunganApi.get(kunjunganId!),
    enabled: isOpen && !!kunjunganId,
  });

  // Master options
  const { data: potensiPendingList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.master.resource('potensi-pending'),
    queryFn: () => masterApi.list('potensi-pending'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: allSubKategoriList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.master.resource('sub-kategori'),
    queryFn: () => masterApi.list('sub-kategori'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: statusKendalaList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.master.resource('status-kendala'),
    queryFn: () => masterApi.list('status-kendala'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: statusKlaimList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.master.resource('status-klaim'),
    queryFn: () => masterApi.list('status-klaim'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: userOptions = [] } = useQuery<UserOption[]>({
    queryKey: queryKeys.master.usersOptions,
    queryFn: () => masterApi.userOptions(),
    staleTime: 10 * 60 * 1000,
  });

  const {
    register,
    handleSubmit,
    setValue,
    watch,
    setError,
    clearErrors,
    reset,
    getValues,
    formState: { errors },
  } = useForm<EditKasusFormData>({
    resolver: zodResolver(editKasusSchema),
    defaultValues: {
      potensi_pending_id: null,
      sub_kategori_id: null,
      kendala: '',
      tanggal_rencana: '',
      tindak_lanjut: '',
      status_kendala_id: null,
      status_klaim_id: null,
      pic_id: null,
      tarif: null,
    },
  });

  // Reset form when fresh kunjungan is loaded
  useEffect(() => {
    if (kunjungan) {
      setCurrentVersion(kunjungan.version);
      setHasConflict(false);

      const initial: EditKasusFormData = {
        potensi_pending_id: kunjungan.potensi_pending?.id ?? null,
        sub_kategori_id: kunjungan.sub_kategori?.id ?? null,
        kendala: kunjungan.kendala ?? '',
        tanggal_rencana: kunjungan.tanggal_rencana ?? '',
        tindak_lanjut: kunjungan.tindak_lanjut ?? '',
        status_kendala_id: kunjungan.status_kendala?.id ?? null,
        status_klaim_id: kunjungan.status_klaim?.id ?? null,
        pic_id: kunjungan.pic?.id ?? null,
        tarif: kunjungan.tarif ?? null,
      };

      setBaselineValues(initial);
      reset(initial);
      setTarifDisplay(kunjungan.tarif ? formatRupiah(kunjungan.tarif) : '');
    }
  }, [kunjungan, reset]);

  // Close on Escape key
  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && isOpen && !isOverrideModalOpen) {
        onClose();
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isOpen, isOverrideModalOpen, onClose]);

  const watchedPotensiPendingId = watch('potensi_pending_id');

  // Chained sub-kategories: filtered by watchedPotensiPendingId
  const availableSubKategori = useMemo(() => {
    if (!watchedPotensiPendingId) return [];
    const list = allSubKategoriList.filter(
      (sub) => sub.potensi_pending_id === Number(watchedPotensiPendingId)
    );

    // Merge inactive sub-kategori if current visit possesses it
    if (
      kunjungan?.sub_kategori &&
      kunjungan.potensi_pending?.id === Number(watchedPotensiPendingId) &&
      !list.some((s) => s.id === kunjungan.sub_kategori!.id)
    ) {
      list.unshift({
        id: kunjungan.sub_kategori.id,
        nama: `${kunjungan.sub_kategori.nama} (tersimpan)`,
        potensi_pending_id: Number(watchedPotensiPendingId),
      });
    }

    return list;
  }, [watchedPotensiPendingId, allSubKategoriList, kunjungan]);

  // Merge inactive items if they are currently set on kunjungan
  const mergedPotensiPending = useMemo(() => {
    const list = [...potensiPendingList];
    if (
      kunjungan?.potensi_pending &&
      !list.some((p) => p.id === kunjungan.potensi_pending!.id)
    ) {
      list.unshift({
        id: kunjungan.potensi_pending.id,
        nama: `${kunjungan.potensi_pending.nama} (tersimpan)`,
      });
    }
    return list;
  }, [potensiPendingList, kunjungan]);

  const mergedStatusKendala = useMemo(() => {
    const list = [...statusKendalaList];
    if (
      kunjungan?.status_kendala &&
      !list.some((s) => s.id === kunjungan.status_kendala!.id)
    ) {
      list.unshift({
        id: kunjungan.status_kendala.id,
        nama: `${kunjungan.status_kendala.nama} (tersimpan)`,
      });
    }
    return list;
  }, [statusKendalaList, kunjungan]);

  const mergedStatusKlaim = useMemo(() => {
    const list = [...statusKlaimList];
    if (
      kunjungan?.status_klaim &&
      !list.some((s) => s.id === kunjungan.status_klaim!.id)
    ) {
      list.unshift({
        id: kunjungan.status_klaim.id,
        nama: `${kunjungan.status_klaim.nama} (tersimpan)`,
      });
    }
    return list;
  }, [statusKlaimList, kunjungan]);

  const mergedUserOptions = useMemo(() => {
    const list = [...userOptions];
    if (kunjungan?.pic && !list.some((u) => u.id === kunjungan.pic!.id)) {
      list.unshift({
        id: kunjungan.pic.id,
        name: `${kunjungan.pic.name} (tersimpan)`,
      });
    }
    return list;
  }, [userOptions, kunjungan]);

  // Handle changing category: reset sub-kategori and clear tanggal_rencana if not applicable
  const handlePotensiChange = (e: React.ChangeEvent<HTMLSelectElement>) => {
    const val = e.target.value ? Number(e.target.value) : null;
    setValue('potensi_pending_id', val, { shouldDirty: true });
    setValue('sub_kategori_id', null, { shouldDirty: true });
    const targetPotensi = mergedPotensiPending.find((p) => p.id === val);
    if (!targetPotensi?.butuh_tanggal_rencana) {
      setValue('tanggal_rencana', '', { shouldDirty: true });
    }
    clearErrors('potensi_pending_id');
    clearErrors('sub_kategori_id');
    clearErrors('tanggal_rencana');
  };

  const selectedPotensi = useMemo(() => {
    return mergedPotensiPending.find((p) => p.id === Number(watchedPotensiPendingId));
  }, [mergedPotensiPending, watchedPotensiPendingId]);

  const needsTanggalRencana = Boolean(selectedPotensi?.butuh_tanggal_rencana);
  const labelTanggalRencana = selectedPotensi?.label_tanggal_rencana || 'Tanggal Rencana';
  const minTanggalRencana = kunjungan?.tgl_registrasi ? kunjungan.tgl_registrasi.slice(0, 10) : undefined;

  // Handle tarif input
  const handleTarifChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const raw = e.target.value;
    const parsed = parseRupiah(raw);
    setValue('tarif', parsed, { shouldDirty: true });
    setTarifDisplay(parsed !== null ? formatRupiah(parsed) : '');
  };

  // Reload data for 409 conflict
  const handleReloadData = async () => {
    if (!kunjunganId) return;
    setIsReloading(true);

    try {
      const fresh = await kunjunganApi.get(kunjunganId);
      setCurrentVersion(fresh.version);

      const currentFormValues = getValues();
      const freshInitial: EditKasusFormData = {
        potensi_pending_id: fresh.potensi_pending?.id ?? null,
        sub_kategori_id: fresh.sub_kategori?.id ?? null,
        kendala: fresh.kendala ?? '',
        tanggal_rencana: fresh.tanggal_rencana ?? '',
        tindak_lanjut: fresh.tindak_lanjut ?? '',
        status_kendala_id: fresh.status_kendala?.id ?? null,
        status_klaim_id: fresh.status_klaim?.id ?? null,
        pic_id: fresh.pic?.id ?? null,
        tarif: fresh.tarif ?? null,
      };

      // Merge: keep touched fields by user, overwrite untouched fields with fresh values
      if (currentFormValues.potensi_pending_id === baselineValues.potensi_pending_id) {
        setValue('potensi_pending_id', freshInitial.potensi_pending_id);
      }
      if (currentFormValues.sub_kategori_id === baselineValues.sub_kategori_id) {
        setValue('sub_kategori_id', freshInitial.sub_kategori_id);
      }
      if ((currentFormValues.kendala || '') === (baselineValues.kendala || '')) {
        setValue('kendala', freshInitial.kendala);
      }
      if ((currentFormValues.tanggal_rencana || '') === (baselineValues.tanggal_rencana || '')) {
        setValue('tanggal_rencana', freshInitial.tanggal_rencana);
      }
      if ((currentFormValues.tindak_lanjut || '') === (baselineValues.tindak_lanjut || '')) {
        setValue('tindak_lanjut', freshInitial.tindak_lanjut);
      }
      if (currentFormValues.status_kendala_id === baselineValues.status_kendala_id) {
        setValue('status_kendala_id', freshInitial.status_kendala_id);
      }
      if (currentFormValues.status_klaim_id === baselineValues.status_klaim_id) {
        setValue('status_klaim_id', freshInitial.status_klaim_id);
      }
      if (currentFormValues.pic_id === baselineValues.pic_id) {
        setValue('pic_id', freshInitial.pic_id);
      }
      if (currentFormValues.tarif === baselineValues.tarif) {
        setValue('tarif', freshInitial.tarif);
        setTarifDisplay(freshInitial.tarif ? formatRupiah(freshInitial.tarif) : '');
      }

      setBaselineValues(freshInitial);
      setHasConflict(false);

      addToast({
        type: 'info',
        title: 'Data Dimuat Ulang',
        message: 'Versi terbaru diterapkan. Isian Anda tetap tersimpan.',
      });
    } catch {
      addToast({
        type: 'error',
        title: 'Gagal Memuat Ulang',
        message: 'Tidak dapat mengambil versi terbaru dari server.',
      });
    } finally {
      setIsReloading(false);
    }
  };

  // Submit Handler: send ONLY changed fields + version
  const onSubmit = async (values: EditKasusFormData) => {
    if (!kunjungan) return;
    setIsSubmitting(true);
    setHasConflict(false);

    // Compute diff
    const diffPayload: Record<string, unknown> = {
      version: currentVersion,
    };

    if (values.potensi_pending_id !== baselineValues.potensi_pending_id) {
      diffPayload.potensi_pending_id = values.potensi_pending_id;
    }
    if (values.sub_kategori_id !== baselineValues.sub_kategori_id) {
      diffPayload.sub_kategori_id = values.sub_kategori_id;
    }
    if ((values.kendala || '') !== (baselineValues.kendala || '')) {
      diffPayload.kendala = values.kendala ? values.kendala : null;
    }
    const currentTanggalRencana = values.tanggal_rencana ? values.tanggal_rencana : null;
    const initialTanggalRencana = baselineValues.tanggal_rencana ? baselineValues.tanggal_rencana : null;
    if (currentTanggalRencana !== initialTanggalRencana) {
      diffPayload.tanggal_rencana = currentTanggalRencana;
    }
    if ((values.tindak_lanjut || '') !== (baselineValues.tindak_lanjut || '')) {
      diffPayload.tindak_lanjut = values.tindak_lanjut ? values.tindak_lanjut : null;
    }
    if (values.status_kendala_id !== baselineValues.status_kendala_id) {
      diffPayload.status_kendala_id = values.status_kendala_id;
    }
    if (values.status_klaim_id !== baselineValues.status_klaim_id) {
      diffPayload.status_klaim_id = values.status_klaim_id;
    }
    if (values.pic_id !== baselineValues.pic_id) {
      diffPayload.pic_id = values.pic_id;
    }
    if (values.tarif !== baselineValues.tarif) {
      diffPayload.tarif = values.tarif;
    }

    try {
      const updated = await kunjunganApi.update(kunjungan.id, diffPayload);

      addToast({
        type: 'success',
        title: 'Perubahan Disimpan',
        message: 'Perubahan kasus berhasil disimpan.',
      });

      // Update detail cache and list cache
      queryClient.setQueryData(queryKeys.kunjungan.detail(kunjungan.id), updated);
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      queryClient.invalidateQueries({ queryKey: queryKeys.pemberitahuan.all });

      if (updated.pemberitahuan_baru && updated.pemberitahuan_baru > 0) {
        try {
          const notifs = await pemberitahuanApi.list({ status: 'baru' });
          const match = notifs.data.find((n) => n.rencana.id === updated.id);
          if (match) {
            setMatchData({ kunjungan: updated, notif: match });
            return;
          }
        } catch {
          // If fetching notif fails, fall through to close
        }
      }

      onClose();
    } catch (err: unknown) {
      if (err instanceof ApiError && err.status === 409) {
        setHasConflict(true);
      } else if (err instanceof ValidationError) {
        Object.entries(err.errors).forEach(([field, msgs]) => {
          setError(field as keyof EditKasusFormData, {
            type: 'server',
            message: msgs[0],
          });
        });
      } else if (err instanceof ApiError) {
        addToast({
          type: 'error',
          title: 'Gagal Menyimpan',
          message: err.message,
        });
      } else {
        addToast({
          type: 'error',
          title: 'Kesalahan Sistem',
          message: 'Terjadi kesalahan saat menyimpan perubahan.',
        });
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleBuatKelompokFromMatch = () => {
    if (!matchData) return;
    const { kunjungan: updatedKunjungan, notif } = matchData;
    setMatchData(null);
    onClose();
    onOpenMerge?.(updatedKunjungan, notif.cocok.id, updatedKunjungan.potensi_pending?.id);
  };

  const handleCloseMatchDialog = () => {
    setMatchData(null);
    onClose();
  };

  // Batalkan Override SEP
  const handleRemoveSepOverride = async () => {
    if (!kunjungan) return;
    setIsCancellingOverride(true);

    try {
      const res = await kunjunganApi.removeSepOverride(kunjungan.id, currentVersion);
      addToast({
        type: 'success',
        title: 'Override Dibatalkan',
        message: 'Override status SEP berhasil dibatalkan.',
      });

      const effectiveSep = (res.sep_jenis ?? kunjungan.sep_jenis) as 'valid' | 'rawat_inap' | 'tidak_valid' | 'batal';
      const cancelledPayload = {
        sep_jenis: effectiveSep,
        sep_efektif: effectiveSep,
        sep_ditandai: false,
        sep_override: null,
        version: res.version,
      };

      // 1. Perbarui cache detail
      queryClient.setQueryData<Kunjungan>(
        queryKeys.kunjungan.detail(kunjungan.id),
        (old) => {
          if (!old) return old;
          return {
            ...old,
            ...cancelledPayload,
          };
        }
      );

      // 2. Perbarui baris yang sama di SEMUA cache daftar kunjungan
      queryClient.setQueriesData<KunjunganListResponse>(
        { queryKey: ['kunjungan', 'list'] },
        (old) => {
          if (!old || !old.data) return old;
          return {
            ...old,
            data: old.data.map((item) =>
              item.id === kunjungan.id
                ? {
                    ...item,
                    ...cancelledPayload,
                  }
                : item
            ),
          };
        }
      );

      setCurrentVersion(res.version);
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
    } catch (err: unknown) {
      if (err instanceof ApiError && err.status === 409) {
        setHasConflict(true);
      } else {
        addToast({
          type: 'error',
          title: 'Gagal Membatalkan Override',
          message: err instanceof Error ? err.message : 'Terjadi kesalahan.',
        });
      }
    } finally {
      setIsCancellingOverride(false);
    }
  };

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen) return null;

  const isDigabung = kunjungan?.peran_gabung === 'digabung';
  const isUtama = kunjungan?.peran_gabung === 'utama';

  return (
    <>
      {/* Backdrop */}
      <div
        className="fixed inset-0 z-40 bg-ink/40 backdrop-blur-[1px] transition-opacity"
        onClick={onClose}
        aria-hidden="true"
      />

      {/* Drawer Container */}
      <div
        className="fixed inset-y-0 right-0 z-50 w-full max-w-[540px] bg-white shadow-2xl border-l border-border flex flex-col animate-in slide-in-from-right duration-200"
        role="dialog"
        aria-modal="true"
        aria-labelledby="drawer-edit-kasus-title"
      >
        {/* Header */}
        <div className="p-6 border-b border-border bg-white space-y-2.5">
          <div className="flex items-start justify-between gap-4">
            <div>
              <h2 id="drawer-edit-kasus-title" className="text-xl font-bold text-ink">
                Edit kasus
              </h2>
              {kunjungan && (
                <p className="text-xs text-ink-secondary mt-1">
                  <span className="font-semibold text-ink">{kunjungan.nama_pasien}</span> ·{' '}
                  <span className="font-mono">{kunjungan.no_rm}</span> ·{' '}
                  <span>{kunjungan.jenis_layanan?.nama || '—'}</span> ·{' '}
                  <span>{formatTanggalWaktu(kunjungan.tgl_registrasi, false)}</span>
                </p>
              )}
            </div>
            <button
              type="button"
              onClick={onClose}
              className="text-ink-secondary hover:text-ink p-1.5 rounded-control transition-colors"
              aria-label="Tutup drawer"
            >
              <X className="w-5 h-5" />
            </button>
          </div>

          {/* Badges & Override Actions */}
          {kunjungan && (
            <div className="flex flex-wrap items-center gap-2 pt-1">
              <SepBadge
                kunjungan={kunjungan}
                onTandai={() => setIsOverrideModalOpen(true)}
                onUbahBatalkan={() => setIsOverrideModalOpen(true)}
                onOverrideSuccess={() => {
                  refetchKunjungan();
                  queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
                }}
              />

              <Badge variant="gray">Versi {currentVersion}</Badge>
            </div>
          )}

          {/* SEP Override Info Box if exists */}
          {kunjungan?.sep_override && (
            <div className="bg-surface-tableHeader border border-border/80 rounded-card p-3 text-xs space-y-1 mt-2">
              <div className="flex items-center justify-between">
                <span className="font-semibold text-ink">
                  Ditandai:{' '}
                  {kunjungan.sep_override.status === 'valid_manual'
                    ? 'Valid manual'
                    : 'Rawat inap, dikecualikan'}
                </span>
                <button
                  type="button"
                  disabled={isCancellingOverride}
                  onClick={handleRemoveSepOverride}
                  className="text-[11px] text-bad hover:underline font-semibold"
                >
                  {isCancellingOverride ? 'Membatalkan...' : 'Batalkan override'}
                </button>
              </div>
              <div className="text-[11px] text-ink-secondary">
                Oleh {kunjungan.sep_override.oleh || 'PIC'} pada{' '}
                {formatTanggalWaktu(kunjungan.sep_override.pada, true)}
              </div>
              <div className="text-[11px] text-ink italic">
                &ldquo;{kunjungan.sep_override.alasan}&rdquo;
              </div>
            </div>
          )}
        </div>

        {/* Drawer Body Form */}
        <div className="flex-1 overflow-y-auto p-6 space-y-5">
          {isLoadingKunjungan ? (
            <div className="flex items-center justify-center py-16 text-ink-secondary gap-2 text-xs">
              <Loader2 className="w-5 h-5 animate-spin text-teal" />
              <span>Memuat data kunjungan...</span>
            </div>
          ) : isErrorKunjungan ? (
            <div className="p-4 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-card text-xs flex items-center gap-2">
              <AlertCircle className="w-4 h-4 shrink-0" />
              <span>Gagal memuat data kunjungan. Silakan coba kembali.</span>
            </div>
          ) : (
            <form id="edit-kasus-form" onSubmit={handleSubmit(onSubmit)} className="space-y-4 text-xs">
              {/* 409 Conflict Yellow Banner */}
              {hasConflict && (
                <div className="bg-[#FCEBC8] border border-[#E9C77B] text-[#7A4A04] p-3.5 rounded-card text-xs">
                  <p>
                    <span className="font-bold">Data diubah pengguna lain.</span> Muat
                    ulang untuk melihat versi terbaru. Isian Anda tetap tersimpan di form
                    ini.
                  </p>
                </div>
              )}

              {/* Row 1: Kategori & Sub-kategori */}
              <div className="space-y-1.5">
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label htmlFor="kategori-select" className="block font-semibold text-ink mb-1">
                      Kategori
                    </label>
                    <select
                      id="kategori-select"
                      disabled={isDigabung || isUtama}
                      value={watchedPotensiPendingId ?? ''}
                      onChange={handlePotensiChange}
                      className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs focus:outline-none focus:ring-1 focus:ring-teal disabled:bg-surface disabled:text-ink-muted disabled:cursor-not-allowed cursor-pointer"
                    >
                      <option value="">-- Pilih Kategori --</option>
                      {mergedPotensiPending.map((p) => (
                        <option key={p.id} value={p.id}>
                          {p.nama}
                        </option>
                      ))}
                    </select>
                    {isDigabung && (
                      <span className="text-[11px] text-ink-muted block mt-1">
                        Ubah melalui kelompok tagihan
                      </span>
                    )}
                    {isUtama && (
                      <span className="text-[11px] text-ink-muted block mt-1">
                        Terkunci sesuai kelompok tagihan
                      </span>
                    )}
                    {errors.potensi_pending_id && (
                      <p className="text-[11px] text-bad mt-0.5">
                        {errors.potensi_pending_id.message}
                      </p>
                    )}
                  </div>

                  <div>
                    <label htmlFor="sub-kategori-select" className="block font-semibold text-ink mb-1">
                      Sub-kategori
                    </label>
                    <select
                      id="sub-kategori-select"
                      disabled={isDigabung || isUtama || !watchedPotensiPendingId}
                      value={watch('sub_kategori_id') ?? ''}
                      onChange={(e) =>
                        setValue(
                          'sub_kategori_id',
                          e.target.value ? Number(e.target.value) : null,
                          { shouldDirty: true }
                        )
                      }
                      className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs focus:outline-none focus:ring-1 focus:ring-teal disabled:bg-surface disabled:text-ink-muted disabled:cursor-not-allowed cursor-pointer"
                    >
                      <option value="">
                        {!watchedPotensiPendingId
                          ? '-- Pilih kategori dahulu --'
                          : '-- Pilih Sub-kategori --'}
                      </option>
                      {availableSubKategori.map((sub) => (
                        <option key={sub.id} value={sub.id}>
                          {sub.nama}
                        </option>
                      ))}
                    </select>
                    {isDigabung && (
                      <span className="text-[11px] text-ink-muted block mt-1">
                        Ubah melalui kelompok tagihan
                      </span>
                    )}
                    {isUtama && (
                      <span className="text-[11px] text-ink-muted block mt-1">
                        Terkunci sesuai kelompok tagihan
                      </span>
                    )}
                    {errors.sub_kategori_id && (
                      <p className="text-[11px] text-bad mt-0.5">
                        {errors.sub_kategori_id.message}
                      </p>
                    )}
                  </div>
                </div>
                <p className="text-[11px] text-ink-secondary">
                  Sub-kategori hanya milik kategori terpilih. Mengganti kategori mengosongkan sub-kategori.
                </p>
              </div>

              {/* Row 2: Kendala */}
              <div className="space-y-1">
                <label htmlFor="kendala-input" className="block font-semibold text-ink">
                  Kendala
                </label>
                <textarea
                  id="kendala-input"
                  rows={3}
                  placeholder="Kunjungan poli lain 3 hari sebelumnya..."
                  {...register('kendala')}
                  className="w-full bg-white border border-border rounded-control p-2.5 text-ink text-xs placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal"
                />
                {errors.kendala && (
                  <p className="text-[11px] text-bad">{errors.kendala.message}</p>
                )}
              </div>

              {/* Row 2.5: Tanggal rencana */}
              {needsTanggalRencana ? (
                <div className="space-y-1">
                  <label htmlFor="tanggal-rencana-input" className="block font-semibold text-ink">
                    {labelTanggalRencana}
                  </label>
                  <input
                    id="tanggal-rencana-input"
                    type="date"
                    min={minTanggalRencana}
                    {...register('tanggal_rencana')}
                    className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs focus:outline-none focus:ring-1 focus:ring-teal"
                  />
                  <p className="text-[11px] text-ink-secondary">
                    Opsional. Minimal tanggal adalah tanggal registrasi kunjungan ({minTanggalRencana || '—'}).
                  </p>
                  {errors.tanggal_rencana && (
                    <p className="text-[11px] text-bad">{errors.tanggal_rencana.message}</p>
                  )}
                </div>
              ) : watchedPotensiPendingId ? (
                <p className="text-[11px] text-ink-secondary italic">
                  Kategori ini tidak memakai tanggal rencana.
                </p>
              ) : null}

              {/* Row 3: Tindak lanjut */}
              <div className="space-y-1">
                <label htmlFor="tindak-lanjut-input" className="block font-semibold text-ink">
                  Tindak lanjut
                </label>
                <textarea
                  id="tindak-lanjut-input"
                  rows={3}
                  placeholder="Konfirmasi ke poli terkait..."
                  {...register('tindak_lanjut')}
                  className="w-full bg-white border border-border rounded-control p-2.5 text-ink text-xs placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal"
                />
                {errors.tindak_lanjut && (
                  <p className="text-[11px] text-bad">{errors.tindak_lanjut.message}</p>
                )}
              </div>

              {/* Row 4: Status kendala & Status klaim */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label htmlFor="status-kendala-select" className="block font-semibold text-ink mb-1">
                    Status kendala
                  </label>
                  <select
                    id="status-kendala-select"
                    value={watch('status_kendala_id') ?? ''}
                    onChange={(e) =>
                      setValue(
                        'status_kendala_id',
                        e.target.value ? Number(e.target.value) : null,
                        { shouldDirty: true }
                      )
                    }
                    className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
                  >
                    <option value="">-- Pilih Status Kendala --</option>
                    {mergedStatusKendala.map((sk) => (
                      <option key={sk.id} value={sk.id}>
                        {sk.nama}
                      </option>
                    ))}
                  </select>
                  {errors.status_kendala_id && (
                    <p className="text-[11px] text-bad mt-0.5">
                      {errors.status_kendala_id.message}
                    </p>
                  )}
                </div>

                <div>
                  <label htmlFor="status-klaim-select" className="block font-semibold text-ink mb-1">
                    Status klaim
                  </label>
                  <select
                    id="status-klaim-select"
                    disabled={isDigabung}
                    value={watch('status_klaim_id') ?? ''}
                    onChange={(e) =>
                      setValue(
                        'status_klaim_id',
                        e.target.value ? Number(e.target.value) : null,
                        { shouldDirty: true }
                      )
                    }
                    className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs focus:outline-none focus:ring-1 focus:ring-teal disabled:bg-surface disabled:text-ink-muted disabled:cursor-not-allowed cursor-pointer"
                  >
                    <option value="">-- Pilih Status Klaim --</option>
                    {mergedStatusKlaim.map((sk) => (
                      <option key={sk.id} value={sk.id}>
                        {sk.nama}
                      </option>
                    ))}
                  </select>
                  {isDigabung && (
                    <span className="text-[11px] text-ink-muted block mt-1">
                      Ubah melalui kelompok tagihan
                    </span>
                  )}
                  {errors.status_klaim_id && (
                    <p className="text-[11px] text-bad mt-0.5">
                      {errors.status_klaim_id.message}
                    </p>
                  )}
                </div>
              </div>

              {/* Row 5: PIC & Tarif (opsional) */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label htmlFor="pic-select" className="block font-semibold text-ink mb-1">
                    PIC
                  </label>
                  <select
                    id="pic-select"
                    value={watch('pic_id') ?? ''}
                    onChange={(e) =>
                      setValue('pic_id', e.target.value ? Number(e.target.value) : null, {
                        shouldDirty: true,
                      })
                    }
                    className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
                  >
                    <option value="">-- Pilih PIC --</option>
                    {mergedUserOptions.map((user) => (
                      <option key={user.id} value={user.id}>
                        {user.name}
                      </option>
                    ))}
                  </select>
                  {errors.pic_id && (
                    <p className="text-[11px] text-bad mt-0.5">{errors.pic_id.message}</p>
                  )}
                  {(() => {
                    const currentPicId = watch('pic_id');
                    if (!currentPicId) return null;
                    const selectedPic = mergedUserOptions.find(
                      (u) => u.id === Number(currentPicId)
                    );
                    if (!selectedPic || !selectedPic.no_whatsapp) return null;
                    if (currentUser && currentUser.id === selectedPic.id) return null;

                    const message = buildPicMessage(
                      selectedPic.name,
                      currentUser?.name || 'Rekan'
                    );
                    const waUrl = buildWhatsAppUrl(selectedPic.no_whatsapp, message);

                    return (
                      <div className="mt-1.5">
                        <a
                          href={waUrl}
                          target="_blank"
                          rel="noopener noreferrer"
                          aria-label={`Chat WhatsApp ${selectedPic.name}`}
                          className="inline-flex items-center gap-1 text-[11px] text-teal hover:underline focus:outline-none"
                        >
                          <MessageCircle className="w-3 h-3 flex-shrink-0 text-teal" />
                          <span>Chat WhatsApp {selectedPic.name}</span>
                        </a>
                      </div>
                    );
                  })()}
                </div>

                <div>
                  <label htmlFor="tarif-input" className="block font-semibold text-ink mb-1">
                    Tarif (opsional)
                  </label>
                  <input
                    id="tarif-input"
                    type="text"
                    value={tarifDisplay}
                    onChange={handleTarifChange}
                    placeholder="Rp 0"
                    className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal"
                  />
                  {errors.tarif && (
                    <p className="text-[11px] text-bad mt-0.5">{errors.tarif.message}</p>
                  )}
                </div>
              </div>

              {/* Tautan Gabung Tagihan / Detail Kelompok */}
              <div className="pt-2">
                {kunjungan?.kelompok_id ? (
                  <button
                    type="button"
                    onClick={() => {
                      if (kunjungan.kelompok_id && onOpenDetailKelompok) {
                        onOpenDetailKelompok(kunjungan.kelompok_id);
                      }
                    }}
                    className="text-teal hover:text-teal-hover font-semibold hover:underline text-xs inline-flex items-center gap-1.5"
                  >
                    <Layers className="w-3.5 h-3.5" />
                    Lihat detail kelompok #{kunjungan.kelompok_id}
                  </button>
                ) : (
                  <button
                    type="button"
                    onClick={() => {
                      if (kunjungan && onOpenMerge) {
                        onOpenMerge(kunjungan);
                      }
                    }}
                    className="text-teal hover:text-teal-hover font-semibold hover:underline text-xs inline-flex items-center gap-1.5"
                  >
                    <Layers className="w-3.5 h-3.5" />
                    Gabungkan dengan kunjungan lain…
                  </button>
                )}
              </div>
            </form>
          )}
        </div>

        {/* Footer Actions */}
        <div className="p-5 border-t border-border bg-white flex items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={onClose}
              disabled={isSubmitting}
              className="px-4 py-2 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors text-xs"
            >
              Batal
            </button>

            {kunjungan && (
              <button
                type="button"
                onClick={() => setIsDeleteDialogOpen(true)}
                disabled={isSubmitting || isLoadingKunjungan}
                className="px-3 py-2 text-bad hover:bg-[#FBE0DC]/40 border border-transparent hover:border-[#F2B0A8] font-medium rounded-control transition-colors text-xs inline-flex items-center gap-1.5 focus:outline-none"
                title="Hapus data kunjungan ini"
              >
                <Trash2 className="w-3.5 h-3.5" />
                Hapus kasus
              </button>
            )}
          </div>

          <div className="flex items-center gap-2">
            {hasConflict && (
              <button
                type="button"
                onClick={handleReloadData}
                disabled={isReloading}
                className="px-3.5 py-2 bg-white border border-[#E9C77B] hover:bg-surface text-[#7A4A04] font-medium rounded-control shadow-sm transition-colors text-xs inline-flex items-center gap-1"
              >
                <RefreshCw className={`w-3.5 h-3.5 ${isReloading ? 'animate-spin' : ''}`} />
                Muat ulang data
              </button>
            )}

            <button
              type="submit"
              form="edit-kasus-form"
              disabled={isSubmitting || isLoadingKunjungan}
              className="inline-flex items-center gap-1.5 px-4 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white font-medium rounded-control shadow-sm transition-colors disabled:opacity-60 disabled:cursor-not-allowed text-xs"
            >
              {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
              Simpan perubahan
            </button>
          </div>
        </div>
      </div>

      {/* Modal Override SEP */}
      {isOverrideModalOpen && (
        <SepOverrideDialog
          isOpen={isOverrideModalOpen}
          onClose={() => setIsOverrideModalOpen(false)}
          kunjungan={kunjungan ?? null}
          onSuccess={(updated) => {
            if (kunjungan) {
              const fresh: Kunjungan = {
                ...kunjungan,
                sep_jenis: updated.sep_jenis,
                sep_efektif: updated.sep_efektif,
                sep_ditandai: updated.sep_ditandai,
                sep_override: updated.sep_override,
                version: updated.version,
              };
              queryClient.setQueryData(queryKeys.kunjungan.detail(kunjungan.id), fresh);
              queryClient.setQueriesData<KunjunganListResponse>(
                { queryKey: ['kunjungan', 'list'] },
                (old) => {
                  if (!old || !old.data) return old;
                  return {
                    ...old,
                    data: old.data.map((item) =>
                      item.id === kunjungan.id
                        ? {
                            ...item,
                            sep_jenis: updated.sep_jenis,
                            sep_efektif: updated.sep_efektif,
                            sep_ditandai: updated.sep_ditandai,
                            sep_override: updated.sep_override,
                            version: updated.version,
                          }
                        : item
                    ),
                  };
                }
              );
              setCurrentVersion(updated.version);
            }
            queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
          }}
        />
      )}

      {/* Modal Hapus Kasus */}
      {isDeleteDialogOpen && (
        <HapusKasusDialog
          isOpen={isDeleteDialogOpen}
          onClose={() => setIsDeleteDialogOpen(false)}
          kunjungan={kunjungan ?? null}
          onSuccess={() => {
            setIsDeleteDialogOpen(false);
            onClose();
          }}
        />
      )}

      {/* Dialog Kecocokan Kunjungan Pasca-Simpan */}
      <KecocokanRencanaDialog
        isOpen={Boolean(matchData)}
        onClose={handleCloseMatchDialog}
        kunjunganSumber={matchData?.kunjungan ?? null}
        pemberitahuan={matchData?.notif ?? null}
        onBuatKelompok={handleBuatKelompokFromMatch}
      />
    </>
  );
};
