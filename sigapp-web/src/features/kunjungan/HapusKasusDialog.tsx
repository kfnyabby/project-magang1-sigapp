import React, { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { AlertCircle, Trash2, Loader2, X } from 'lucide-react';
import { Kunjungan } from '@/api/types';
import { kunjunganApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { useToast } from '@/components/ui/Toast';
import { formatTanggalWaktu } from '@/lib/format';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';
import { ApiError } from '@/api/client';

interface HapusKasusDialogProps {
  isOpen: boolean;
  onClose: () => void;
  kunjungan: Kunjungan | null;
  onSuccess?: () => void;
}

export const HapusKasusDialog: React.FC<HapusKasusDialogProps> = ({
  isOpen,
  onClose,
  kunjungan,
  onSuccess,
}) => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();
  const [isDeleting, setIsDeleting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen || !kunjungan) {
    return null;
  }

  const isInGroup = Boolean(kunjungan.kelompok_id);

  const handleDelete = async () => {
    if (isInGroup || isDeleting) return;

    setIsDeleting(true);
    setErrorMessage(null);

    try {
      await kunjunganApi.delete(kunjungan.id);
      addToast({
        type: 'success',
        title: 'Kunjungan Dihapus',
        message: `Data kunjungan pasien ${kunjungan.nama_pasien} (No. RM: ${kunjungan.no_rm}) berhasil dihapus.`,
      });

      // Invalidate relevant queries
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      queryClient.invalidateQueries({ queryKey: ['dashboard'] });

      onSuccess?.();
      onClose();
    } catch (err) {
      if (err instanceof ApiError) {
        setErrorMessage(err.message);
      } else {
        setErrorMessage('Terjadi kesalahan saat menghapus data kunjungan. Silakan coba lagi.');
      }
    } finally {
      setIsDeleting(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/40 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      aria-labelledby="hapus-kasus-title"
    >
      <div className="bg-white rounded-card shadow-xl max-w-md w-full border border-border overflow-hidden text-xs">
        {/* Header */}
        <div className="p-4 border-b border-border flex items-center justify-between bg-surface/50">
          <div className="flex items-center gap-2 text-bad">
            <Trash2 className="w-4 h-4 shrink-0" />
            <h3 id="hapus-kasus-title" className="text-sm font-bold text-ink">
              Hapus Data Kunjungan
            </h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            disabled={isDeleting}
            className="text-ink-secondary hover:text-ink p-1 rounded-control transition-colors"
            aria-label="Tutup dialog"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Content */}
        <div className="p-5 space-y-4">
          {errorMessage && (
            <div className="p-3 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-control flex items-start gap-2">
              <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{errorMessage}</span>
            </div>
          )}

          {/* Rincian Kasus */}
          <div className="p-3 bg-surface rounded-control border border-border/70 space-y-1.5">
            <div className="flex justify-between">
              <span className="text-ink-secondary">Nama Pasien:</span>
              <span className="font-semibold text-ink">{kunjungan.nama_pasien}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-ink-secondary">No. RM:</span>
              <span className="font-mono font-medium text-ink">{kunjungan.no_rm}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-ink-secondary">Tgl. Registrasi:</span>
              <span className="text-ink">{formatTanggalWaktu(kunjungan.tgl_registrasi)}</span>
            </div>
            {kunjungan.jenis_layanan && (
              <div className="flex justify-between">
                <span className="text-ink-secondary">Layanan / Poli:</span>
                <span className="text-ink">{kunjungan.jenis_layanan.nama}</span>
              </div>
            )}
            {kunjungan.no_sep && (
              <div className="flex justify-between">
                <span className="text-ink-secondary">No. SEP:</span>
                <span className="font-mono text-ink text-[11px]">{kunjungan.no_sep}</span>
              </div>
            )}
          </div>

          {/* Peringatan Kelompok Tagihan vs Standalone */}
          {isInGroup ? (
            <div className="p-3.5 bg-[#FCEBC8] border border-[#E9C77B] text-[#7A4A04] rounded-card space-y-1.5">
              <div className="flex items-start gap-2 font-semibold">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5 text-[#7A4A04]" />
                <span>Kunjungan Tergabung dalam Kelompok Tagihan</span>
              </div>
              <p className="text-[11px] leading-relaxed text-[#7A4A04]/90 pl-6">
                Kunjungan ini merupakan bagian dari kelompok tagihan #{kunjungan.kelompok_id}.
                Untuk menjaga integritas tagihan, kunjungan tidak dapat dihapus langsung. Silakan urai
                atau lepaskan kunjungan dari kelompok terlebih dahulu.
              </p>
            </div>
          ) : (
            <div className="p-3.5 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-card space-y-1.5">
              <div className="flex items-start gap-2 font-semibold">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5 text-[#9B1C12]" />
                <span>Konfirmasi Penghapusan Permanen</span>
              </div>
              <p className="text-[11px] leading-relaxed text-[#9B1C12]/90 pl-6">
                Data kunjungan ini akan dihapus secara permanen dari sistem. Tindakan ini tidak dapat
                dibatalkan. Seluruh riwayat penghapusan akan tetap dicatat ke dalam <strong>Audit Log</strong> sistem.
              </p>
            </div>
          )}
        </div>

        {/* Footer */}
        <div className="p-4 border-t border-border bg-surface/50 flex items-center justify-end gap-2.5">
          <button
            type="button"
            onClick={onClose}
            disabled={isDeleting}
            className="px-4 py-2 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors"
          >
            Batal
          </button>
          {!isInGroup && (
            <button
              type="button"
              onClick={handleDelete}
              disabled={isDeleting}
              className="px-4 py-2 bg-[#9B1C12] hover:bg-[#85180f] text-white font-medium rounded-control shadow-sm transition-colors inline-flex items-center gap-1.5 disabled:opacity-60"
            >
              {isDeleting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
              Ya, Hapus Kunjungan
            </button>
          )}
        </div>
      </div>
    </div>
  );
};
