import React, { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Trash2, Loader2, X } from 'lucide-react';
import { kunjunganApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { useToast } from '@/components/ui/Toast';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';
import { ApiError } from '@/api/client';

interface HapusSemuaDialogProps {
  isOpen: boolean;
  onClose: () => void;
  onSuccess?: () => void;
}

const REQUIRED_CONFIRMATION = 'HAPUS SEMUA DATA';

export const HapusSemuaDialog: React.FC<HapusSemuaDialogProps> = ({
  isOpen,
  onClose,
  onSuccess,
}) => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();
  const [confirmText, setConfirmText] = useState('');
  const [isDeleting, setIsDeleting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen) {
    return null;
  }

  const isMatched = confirmText.trim() === REQUIRED_CONFIRMATION;

  const handleDeleteAll = async () => {
    if (!isMatched || isDeleting) return;

    setIsDeleting(true);
    setErrorMessage(null);

    try {
      const res = await kunjunganApi.deleteAll(REQUIRED_CONFIRMATION);
      addToast({
        type: 'success',
        title: 'Seluruh Data Dihapus',
        message: res.message || 'Seluruh data kunjungan berhasil dihapus.',
      });

      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      queryClient.invalidateQueries({ queryKey: ['dashboard'] });

      setConfirmText('');
      onSuccess?.();
      onClose();
    } catch (err) {
      if (err instanceof ApiError) {
        setErrorMessage(err.message);
      } else {
        setErrorMessage('Terjadi kesalahan saat menghapus seluruh data kunjungan.');
      }
    } finally {
      setIsDeleting(false);
    }
  };

  const handleClose = () => {
    if (isDeleting) return;
    setConfirmText('');
    setErrorMessage(null);
    onClose();
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/50 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      aria-labelledby="hapus-semua-title"
    >
      <div className="bg-white rounded-card shadow-2xl max-w-md w-full border border-bad/30 overflow-hidden text-xs">
        {/* Header */}
        <div className="p-4 border-b border-border flex items-center justify-between bg-[#FBE0DC]/50">
          <div className="flex items-center gap-2 text-[#9B1C12]">
            <AlertTriangle className="w-5 h-5 shrink-0" />
            <h3 id="hapus-semua-title" className="text-sm font-bold text-[#9B1C12]">
              Hapus Seluruh Data Kunjungan
            </h3>
          </div>
          <button
            type="button"
            onClick={handleClose}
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
              <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{errorMessage}</span>
            </div>
          )}

          {/* High Danger Alert */}
          <div className="p-3.5 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-card space-y-2">
            <span className="font-bold text-xs block uppercase tracking-wide">
              ⚠️ Peringatan Kritis (Tindakan Tidak Dapat Dibatalkan)
            </span>
            <p className="text-[11px] leading-relaxed text-[#9B1C12]/90">
              Aksi ini akan menghapus <strong>SELURUH data kasus kunjungan</strong> beserta
              kelompok tagihan terkait dari database SIGAPP. Fitur ini disediakan khusus Admin jika
              terjadi kesalahan fatal pada proses import atau penginputan data.
            </p>
          </div>

          {/* Confirmation Input */}
          <div className="space-y-2">
            <label htmlFor="confirm-phrase-input" className="block font-medium text-ink">
              Ketik <span className="font-mono font-bold text-[#9B1C12] select-all">HAPUS SEMUA DATA</span> untuk mengonfirmasi:
            </label>
            <input
              id="confirm-phrase-input"
              type="text"
              value={confirmText}
              onChange={(e) => setConfirmText(e.target.value)}
              placeholder="HAPUS SEMUA DATA"
              disabled={isDeleting}
              autoComplete="off"
              className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs font-mono placeholder:text-ink-secondary/50 focus:outline-none focus:ring-2 focus:ring-bad"
            />
          </div>
        </div>

        {/* Footer */}
        <div className="p-4 border-t border-border bg-surface/50 flex items-center justify-end gap-2.5">
          <button
            type="button"
            onClick={handleClose}
            disabled={isDeleting}
            className="px-4 py-2 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors"
          >
            Batal
          </button>
          <button
            type="button"
            onClick={handleDeleteAll}
            disabled={!isMatched || isDeleting}
            className="px-4 py-2 bg-[#9B1C12] hover:bg-[#85180f] text-white font-medium rounded-control shadow-sm transition-colors inline-flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
          >
            {isDeleting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
            <Trash2 className="w-3.5 h-3.5" />
            Ya, Hapus Semua Data
          </button>
        </div>
      </div>
    </div>
  );
};
