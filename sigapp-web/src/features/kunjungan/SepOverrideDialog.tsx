import React, { useState, useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { X, ShieldAlert, Loader2 } from 'lucide-react';
import { useQueryClient } from '@tanstack/react-query';
import { Kunjungan, KunjunganListResponse, SepOverrideResponse } from '@/api/types';
import { kunjunganApi } from '@/api/endpoints';
import { useToast } from '@/components/ui/Toast';
import { ApiError, ValidationError } from '@/api/client';
import { queryKeys } from '@/lib/query-keys';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';

const sepOverrideSchema = z.object({
  status: z.enum(['rawat_inap_dikecualikan', 'valid_manual'], {
    required_error: 'Status override wajib dipilih.',
  }),
  alasan: z
    .string()
    .trim()
    .min(5, 'Alasan wajib diisi, minimal 5 karakter.'),
});

type SepOverrideFormData = z.infer<typeof sepOverrideSchema>;

export type SepOverrideUpdatedPayload = SepOverrideResponse;

interface SepOverrideDialogProps {
  isOpen: boolean;
  onClose: () => void;
  kunjungan: Kunjungan | null;
  onSuccess: (updated: SepOverrideUpdatedPayload) => void;
}

export const SepOverrideDialog: React.FC<SepOverrideDialogProps> = ({
  isOpen,
  onClose,
  kunjungan,
  onSuccess,
}) => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isCancelling, setIsCancelling] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<SepOverrideFormData>({
    resolver: zodResolver(sepOverrideSchema),
    defaultValues: {
      status: 'valid_manual',
      alasan: '',
    },
  });

  useEffect(() => {
    if (kunjungan) {
      reset({
        status:
          kunjungan.sep_override?.status === 'rawat_inap_dikecualikan'
            ? 'rawat_inap_dikecualikan'
            : 'valid_manual',
        alasan: kunjungan.sep_override?.alasan || '',
      });
      setServerError(null);
    }
  }, [kunjungan, reset]);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen || !kunjungan) return null;

  const isExistingOverride = Boolean(kunjungan.sep_override);

  const onSubmit = async (values: SepOverrideFormData) => {
    setIsSubmitting(true);
    setServerError(null);

    try {
      const res = await kunjunganApi.setSepOverride(kunjungan.id, {
        status: values.status,
        alasan: values.alasan,
        version: kunjungan.version,
      });

      addToast({
        type: 'success',
        title: 'Override Berhasil',
        message: 'Status SEP berhasil ditandai oleh PIC.',
      });

      // 1. Perbarui cache detail dengan SEMUA field dari respons
      queryClient.setQueryData<Kunjungan>(
        queryKeys.kunjungan.detail(kunjungan.id),
        (old) => {
          if (!old) return old;
          return {
            ...old,
            sep_jenis: res.sep_jenis,
            sep_efektif: res.sep_efektif,
            sep_ditandai: res.sep_ditandai,
            sep_override: res.sep_override,
            version: res.version,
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
                    sep_jenis: res.sep_jenis,
                    sep_efektif: res.sep_efektif,
                    sep_ditandai: res.sep_ditandai,
                    sep_override: res.sep_override,
                    version: res.version,
                  }
                : item
            ),
          };
        }
      );

      // 3. Invalidate untuk sinkronisasi di latar
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });

      reset();
      onSuccess(res);
      onClose();
    } catch (err: unknown) {
      if (err instanceof ValidationError) {
        setServerError(err.errors.alasan?.[0] || err.message);
      } else if (err instanceof ApiError) {
        setServerError(err.message);
      } else {
        setServerError('Terjadi kesalahan saat menyimpan override SEP.');
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleCancelOverride = async () => {
    if (!kunjungan) return;
    setIsCancelling(true);
    setServerError(null);

    try {
      const res = await kunjunganApi.removeSepOverride(kunjungan.id, kunjungan.version);
      addToast({
        type: 'success',
        title: 'Override Dibatalkan',
        message: 'Status override SEP berhasil dibatalkan.',
      });

      const effectiveSep = (res.sep_jenis ?? kunjungan.sep_jenis) as 'valid' | 'rawat_inap' | 'tidak_valid' | 'batal';
      const cancelledPayload: SepOverrideResponse = {
        id: kunjungan.id,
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
            sep_jenis: cancelledPayload.sep_jenis,
            sep_efektif: cancelledPayload.sep_efektif,
            sep_ditandai: cancelledPayload.sep_ditandai,
            sep_override: cancelledPayload.sep_override,
            version: cancelledPayload.version,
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
                    sep_jenis: cancelledPayload.sep_jenis,
                    sep_efektif: cancelledPayload.sep_efektif,
                    sep_ditandai: cancelledPayload.sep_ditandai,
                    sep_override: cancelledPayload.sep_override,
                    version: cancelledPayload.version,
                  }
                : item
            ),
          };
        }
      );

      // 3. Invalidate untuk sinkronisasi di latar
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });

      reset();
      onSuccess(cancelledPayload);
      onClose();
    } catch (err: unknown) {
      if (err instanceof ApiError) {
        setServerError(err.message);
      } else {
        setServerError('Terjadi kesalahan saat membatalkan override SEP.');
      }
    } finally {
      setIsCancelling(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/40 backdrop-blur-[1px] animate-in fade-in duration-150"
      role="dialog"
      aria-modal="true"
      aria-labelledby="override-dialog-title"
    >
      <div className="bg-white rounded-card border border-border shadow-2xl w-full max-w-md overflow-hidden animate-in zoom-in-95 duration-150">
        {/* Header */}
        <div className="flex items-center justify-between px-5 py-4 border-b border-border bg-surface">
          <div className="flex items-center gap-2 text-ink">
            <ShieldAlert className="w-5 h-5 text-teal" />
            <h3 id="override-dialog-title" className="text-sm font-bold text-ink">
              {isExistingOverride
                ? 'Ubah / Batalkan Tandai SEP (Override PIC)'
                : 'Tandai Jenis SEP (Override PIC)'}
            </h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="text-ink-secondary hover:text-ink p-1 rounded-control transition-colors"
            aria-label="Tutup modal"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Content & Form */}
        <form onSubmit={handleSubmit(onSubmit)} className="p-5 space-y-4 text-xs">
          <div className="bg-surface-tableHeader p-3 rounded-control text-ink-secondary space-y-1 border border-border/60">
            <div>
              <span className="font-semibold text-ink">Pasien:</span>{' '}
              {kunjungan.nama_pasien} ({kunjungan.no_rm})
            </div>
            <div>
              <span className="font-semibold text-ink">No. SEP:</span>{' '}
              <span className="font-mono text-ink">{kunjungan.no_sep || '—'}</span>
            </div>
          </div>

          {serverError && (
            <div className="p-3 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-control">
              {serverError}
            </div>
          )}

          {/* Status Override */}
          <div className="space-y-1.5">
            <label className="block font-semibold text-ink">
              Pilih Status Override <span className="text-bad">*</span>
            </label>
            <div className="space-y-2 mt-1">
              <label className="flex items-start gap-2.5 p-2.5 rounded-control border border-border hover:bg-surface cursor-pointer">
                <input
                  type="radio"
                  value="valid_manual"
                  {...register('status')}
                  className="mt-0.5 text-teal focus:ring-teal"
                />
                <div>
                  <div className="font-medium text-ink">Valid manual</div>
                  <div className="text-[11px] text-ink-secondary">
                    Diakui sah dan diverifikasi oleh PIC sebagai SEP rawat jalan valid.
                  </div>
                </div>
              </label>

              <label className="flex items-start gap-2.5 p-2.5 rounded-control border border-border hover:bg-surface cursor-pointer">
                <input
                  type="radio"
                  value="rawat_inap_dikecualikan"
                  {...register('status')}
                  className="mt-0.5 text-teal focus:ring-teal"
                />
                <div>
                  <div className="font-medium text-ink">Rawat inap, dikecualikan</div>
                  <div className="text-[11px] text-ink-secondary">
                    SEP rawat inap yang dikecualikan dari kelompok tagihan rawat jalan.
                  </div>
                </div>
              </label>
            </div>
            {errors.status && (
              <p className="text-[11px] text-bad mt-1">{errors.status.message}</p>
            )}
          </div>

          {/* Alasan */}
          <div className="space-y-1.5">
            <label htmlFor="alasan-override" className="block font-semibold text-ink">
              Alasan Override <span className="text-bad">*</span>
            </label>
            <textarea
              id="alasan-override"
              rows={3}
              placeholder="Tuliskan alasan verifikasi manual (minimal 5 karakter)..."
              {...register('alasan')}
              className="w-full bg-white border border-border rounded-control p-2.5 text-ink placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal text-xs"
            />
            {errors.alasan && (
              <p className="text-[11px] text-bad">{errors.alasan.message}</p>
            )}
          </div>

          {/* Actions */}
          <div className="flex items-center justify-between gap-2 pt-2 border-t border-border">
            {isExistingOverride ? (
              <button
                type="button"
                disabled={isSubmitting || isCancelling}
                onClick={handleCancelOverride}
                className="text-bad hover:underline font-semibold text-xs disabled:opacity-50 inline-flex items-center gap-1"
              >
                {isCancelling && <Loader2 className="w-3 h-3 animate-spin" />}
                Batalkan override
              </button>
            ) : (
              <div />
            )}

            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={onClose}
                disabled={isSubmitting || isCancelling}
                className="px-3.5 py-1.5 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={isSubmitting || isCancelling}
                className="inline-flex items-center gap-1.5 px-4 py-1.5 bg-teal hover:bg-teal-hover active:bg-teal text-white font-medium rounded-control shadow-sm transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
              >
                {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                Simpan override
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  );
};
