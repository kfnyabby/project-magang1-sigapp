import React, { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { AlertCircle, Trash2, Loader2, X, CheckSquare } from 'lucide-react';
import { Kunjungan } from '@/api/types';
import { kunjunganApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { useToast } from '@/components/ui/Toast';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';
import { ApiError } from '@/api/client';

interface HapusTerpilihDialogProps {
  isOpen: boolean;
  onClose: () => void;
  selectedKunjungan: Kunjungan[];
  onSuccess?: () => void;
}

export const HapusTerpilihDialog: React.FC<HapusTerpilihDialogProps> = ({
  isOpen,
  onClose,
  selectedKunjungan,
  onSuccess,
}) => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();
  const [isDeleting, setIsDeleting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen || selectedKunjungan.length === 0) {
    return null;
  }

  const blockedInGroup = selectedKunjungan.filter((k) => Boolean(k.kelompok_id));
  const hasBlocked = blockedInGroup.length > 0;

  const handleBulkDelete = async () => {
    if (hasBlocked || isDeleting) return;

    setIsDeleting(true);
    setErrorMessage(null);

    const ids = selectedKunjungan.map((k) => k.id);

    try {
      const res = await kunjunganApi.bulkDelete(ids);
      addToast({
        type: 'success',
        title: 'Penghapusan Massal Berhasil',
        message: res.message || `${ids.length} data kunjungan berhasil dihapus.`,
      });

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

  const previewList = selectedKunjungan.slice(0, 5);
  const remainingCount = selectedKunjungan.length - previewList.length;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/40 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      aria-labelledby="hapus-terpilih-title"
    >
      <div className="bg-white rounded-card shadow-xl max-w-lg w-full border border-border overflow-hidden text-xs">
        {/* Header */}
        <div className="p-4 border-b border-border flex items-center justify-between bg-surface/50">
          <div className="flex items-center gap-2 text-bad">
            <CheckSquare className="w-4 h-4 shrink-0" />
            <h3 id="hapus-terpilih-title" className="text-sm font-bold text-ink">
              Hapus {selectedKunjungan.length} Data Kunjungan Terpilih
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
        <div className="p-5 space-y-4 max-h-[70vh] overflow-y-auto">
          {errorMessage && (
            <div className="p-3 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-control flex items-start gap-2">
              <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{errorMessage}</span>
            </div>
          )}

          {/* Warning / Error jika ada yang sedang di kelompok tagihan */}
          {hasBlocked ? (
            <div className="p-3.5 bg-[#FCEBC8] border border-[#E9C77B] text-[#7A4A04] rounded-card space-y-1.5">
              <div className="flex items-start gap-2 font-semibold">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5 text-[#7A4A04]" />
                <span>Sebagian Kunjungan Tergabung dalam Kelompok Tagihan</span>
              </div>
              <p className="text-[11px] leading-relaxed text-[#7A4A04]/90 pl-6">
                Terdapat <strong>{blockedInGroup.length}</strong> kunjungan terpilih yang sedang tergabung
                dalam kelompok tagihan. Kunjungan yang digabung tidak dapat dihapus massal demi menjaga integritas data klaim.
                Silakan urai kelompok tagihan atau hilangkan centang pada kunjungan terkait terlebih dahulu.
              </p>
            </div>
          ) : (
            <div className="p-3.5 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-card space-y-1.5">
              <div className="flex items-start gap-2 font-semibold">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5 text-[#9B1C12]" />
                <span>Konfirmasi Penghapusan Massal (Khusus Admin)</span>
              </div>
              <p className="text-[11px] leading-relaxed text-[#9B1C12]/90 pl-6">
                Seluruh <strong>{selectedKunjungan.length}</strong> data kunjungan yang Anda pilih akan dihapus secara permanen dari database.
                Tindakan ini tidak dapat dibatalkan. Riwayat penghapusan setiap data akan dicatat ke dalam <strong>Audit Log</strong> sistem.
              </p>
            </div>
          )}

          {/* Daftar Pratinjau Kunjungan Terpilih */}
          <div className="space-y-1.5">
            <span className="font-semibold text-ink block">
              Pratinjau Data Terpilih ({selectedKunjungan.length} kunjungan):
            </span>
            <div className="border border-border rounded-control divide-y divide-border/60 bg-surface/30">
              {previewList.map((k) => (
                <div key={k.id} className="p-2.5 flex items-center justify-between">
                  <div>
                    <span className="font-semibold text-ink">{k.nama_pasien}</span>
                    <span className="text-ink-secondary text-[11px] ml-2 font-mono">
                      (RM: {k.no_rm})
                    </span>
                    {k.jenis_layanan && (
                      <span className="text-ink-secondary text-[11px] block">
                        {k.jenis_layanan.nama}
                      </span>
                    )}
                  </div>
                  {k.kelompok_id && (
                    <span className="text-[11px] font-medium text-[#7A4A04] bg-[#FCEBC8] px-2 py-0.5 rounded-control">
                      Kelompok #{k.kelompok_id}
                    </span>
                  )}
                </div>
              ))}
              {remainingCount > 0 && (
                <div className="p-2 text-center text-ink-secondary text-[11px] font-medium bg-surface/50">
                  ... dan {remainingCount} kunjungan lainnya
                </div>
              )}
            </div>
          </div>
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
          {!hasBlocked && (
            <button
              type="button"
              onClick={handleBulkDelete}
              disabled={isDeleting}
              className="px-4 py-2 bg-[#9B1C12] hover:bg-[#85180f] text-white font-medium rounded-control shadow-sm transition-colors inline-flex items-center gap-1.5 disabled:opacity-60"
            >
              {isDeleting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
              <Trash2 className="w-3.5 h-3.5" />
              Ya, Hapus {selectedKunjungan.length} Kunjungan
            </button>
          )}
        </div>
      </div>
    </div>
  );
};
