import React, { useState, useEffect } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Trash2, Loader2, X, FileSpreadsheet } from 'lucide-react';
import { importApi, kunjunganApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { useToast } from '@/components/ui/Toast';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';
import { ApiError, ConflictError, ForbiddenError, ValidationError } from '@/api/client';
import { formatAngka, formatRentangTanggal } from '@/lib/format';
import { ImportHistoryItem } from '@/api/types';

interface HapusImportDialogProps {
  isOpen: boolean;
  onClose: () => void;
  batch: ImportHistoryItem | null;
  onSuccess?: () => void;
}

export const HapusImportDialog: React.FC<HapusImportDialogProps> = ({
  isOpen,
  onClose,
  batch,
  onSuccess,
}) => {
  const queryClient = useQueryClient();
  const toast = useToast();

  const [confirmText, setConfirmText] = useState('');
  const [uraiKelompok, setUraiKelompok] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [errorJumlahTergabung, setErrorJumlahTergabung] = useState<number | null>(null);
  const [isExporting, setIsExporting] = useState(false);

  useDialogAccessibility({ isOpen, onClose });

  // Query impact details
  const {
    data: dampak,
    isLoading: isLoadingDampak,
    isError: isDampakError,
    error: dampakError,
  } = useQuery({
    queryKey: ['imports', batch?.id, 'dampak'],
    queryFn: () => (batch ? importApi.dampak(batch.id) : Promise.reject('No batch')),
    enabled: isOpen && !!batch?.id,
  });

  const handleClose = () => {
    if (deleteMutation.isPending) return;
    setConfirmText('');
    setUraiKelompok(false);
    setErrorMessage(null);
    setErrorJumlahTergabung(null);
    onClose();
  };

  const deleteMutation = useMutation({
    mutationFn: async () => {
      if (!batch) throw new Error('No batch');
      return await importApi.delete(batch.id, {
        konfirmasi: confirmText.trim(),
        urai_kelompok: uraiKelompok,
      });
    },
    onSuccess: (res) => {
      toast.success(`${res.jumlah_dihapus} data dihapus`, 'Hapus Data Berhasil');
      queryClient.invalidateQueries({ queryKey: queryKeys.imports.history });
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      queryClient.invalidateQueries({ queryKey: ['dashboard'] });
      handleClose();
      onSuccess?.();
    },
    onError: (err: unknown) => {
      if (err instanceof ConflictError || (err instanceof ApiError && err.status === 409)) {
        toast.error('Batch import sudah dihapus sebelumnya.', 'Konflik Status');
        queryClient.invalidateQueries({ queryKey: queryKeys.imports.history });
        setErrorMessage(err.message || 'Batch import sudah dihapus sebelumnya.');
      } else if (err instanceof ForbiddenError || (err instanceof ApiError && err.status === 403)) {
        setErrorMessage('Anda tidak memiliki hak akses untuk menghapus data import ini.');
      } else if (err instanceof ApiError && err.status === 404) {
        setErrorMessage('Batch import tidak ditemukan.');
      } else if (err instanceof ValidationError || (err instanceof ApiError && err.status === 422)) {
        setErrorMessage(err.message || 'Validasi gagal.');
        const rawErr = err as ApiError;
        const jTergabung = rawErr.data?.jumlah_tergabung;
        if (typeof jTergabung === 'number') {
          setErrorJumlahTergabung(jTergabung);
        }
      } else if (err instanceof ApiError) {
        setErrorMessage(err.message);
      } else {
        setErrorMessage('Terjadi kesalahan saat menghapus data import.');
      }
    },
  });

  // Reset state when opened with a new batch
  useEffect(() => {
    if (isOpen) {
      setConfirmText('');
      setUraiKelompok(false);
      setErrorMessage(null);
      setErrorJumlahTergabung(null);
      setIsExporting(false);
    }
  }, [isOpen, batch?.id]);

  if (!isOpen || !batch) {
    return null;
  }

  const expectedPhrase = `HAPUS IMPORT #${batch.id}`;
  const isPhraseMatched = confirmText.trim() === expectedPhrase;
  const hasTergabung = (dampak?.jumlah_tergabung ?? 0) > 0;
  const isUraiValid = !hasTergabung || uraiKelompok;
  const canDelete = isPhraseMatched && isUraiValid && !isLoadingDampak && !isDampakError;

  const handleDownloadBackup = async () => {
    if (!batch || isExporting) return;
    setIsExporting(true);
    try {
      const { blob, filename } = await kunjunganApi.export({ import_batch_id: batch.id });
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename || `cadangan_import_${batch.id}.xlsx`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.URL.revokeObjectURL(url);
      toast.success('File cadangan Excel berhasil diunduh.', 'Unduh Cadangan');
    } catch {
      toast.error('Gagal mengunduh file cadangan.', 'Kesalahan');
    } finally {
      setIsExporting(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/50 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      aria-labelledby="hapus-import-title"
    >
      <div className="bg-white rounded-card shadow-2xl max-w-lg w-full border border-badge-bad-text/30 overflow-hidden text-xs">
        {/* Header */}
        <div className="p-4 border-b border-border flex items-center justify-between bg-badge-bad-bg/50">
          <div className="flex items-center gap-2 text-badge-bad-text">
            <AlertTriangle className="w-5 h-5 shrink-0" />
            <h3 id="hapus-import-title" className="text-sm font-bold text-badge-bad-text">
              Hapus Data File Ini
            </h3>
          </div>
          <button
            type="button"
            onClick={handleClose}
            disabled={deleteMutation.isPending}
            className="text-ink-secondary hover:text-ink p-1 rounded-control transition-colors"
            aria-label="Tutup dialog"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Content */}
        <div className="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
          {errorMessage && (
            <div className="p-3 bg-badge-bad-bg border border-badge-bad-text/30 text-badge-bad-text rounded-control flex items-start gap-2">
              <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
              <div className="space-y-1">
                <span>{errorMessage}</span>
                {errorJumlahTergabung !== null && (
                  <p className="text-[11px] font-semibold">
                    Jumlah kunjungan tergabung: {formatAngka(errorJumlahTergabung)}
                  </p>
                )}
              </div>
            </div>
          )}

          {isLoadingDampak ? (
            <div className="py-8 flex flex-col items-center justify-center gap-2 text-ink-secondary">
              <Loader2 className="w-5 h-5 animate-spin text-teal" />
              <span>Memuat rincian dampak penghapusan...</span>
            </div>
          ) : isDampakError ? (
            <div className="p-3 bg-badge-bad-bg text-badge-bad-text rounded-control">
              {dampakError instanceof Error
                ? dampakError.message
                : 'Gagal memuat rincian dampak penghapusan.'}
            </div>
          ) : dampak ? (
            <>
              {/* File & Impact Meta Box */}
              <div className="bg-surface rounded-control p-3.5 border border-border space-y-2 text-xs">
                <div className="flex justify-between items-start gap-2">
                  <span className="text-ink-secondary">Nama file:</span>
                  <span className="font-semibold text-ink text-right break-all">
                    {dampak.nama_file}
                  </span>
                </div>
                <div className="flex justify-between items-center gap-2">
                  <span className="text-ink-secondary">Jumlah kunjungan:</span>
                  <span className="font-semibold text-ink">
                    {formatAngka(dampak.jumlah_kunjungan)} kunjungan
                  </span>
                </div>
                <div className="flex justify-between items-center gap-2">
                  <span className="text-ink-secondary">Rentang tanggal:</span>
                  <span className="font-semibold text-ink">
                    {formatRentangTanggal(dampak.tanggal_awal, dampak.tanggal_akhir)}
                  </span>
                </div>
                {(dampak.pic || batch?.pic) && (
                  <div className="flex justify-between items-center gap-2">
                    <span className="text-ink-secondary">PIC penanggung jawab:</span>
                    <span className="font-semibold text-ink">
                      {dampak.pic?.name || batch?.pic?.name}
                    </span>
                  </div>
                )}
                <div className="flex justify-between items-center gap-2 border-t border-border pt-2 text-badge-bad-text font-medium">
                  <span>Dampak isian PIC:</span>
                  <span>
                    {formatAngka(dampak.jumlah_sudah_diisi)} sudah diisi PIC
                    (kategori/status/tindak lanjut) dan akan ikut hilang
                  </span>
                </div>
              </div>

              {/* Unduh cadangan Excel */}
              <div className="flex items-center justify-between p-2.5 bg-surface-tableHeader rounded-control border border-border">
                <span className="text-[11px] text-ink-secondary">
                  Amankan data sebelum dihapus:
                </span>
                <button
                  type="button"
                  onClick={handleDownloadBackup}
                  disabled={isExporting}
                  className="inline-flex items-center gap-1.5 text-xs text-teal hover:text-teal-hover font-semibold underline underline-offset-2 disabled:opacity-50"
                >
                  {isExporting ? (
                    <Loader2 className="w-3.5 h-3.5 animate-spin" />
                  ) : (
                    <FileSpreadsheet className="w-3.5 h-3.5" />
                  )}
                  Unduh cadangan (Excel)
                </button>
              </div>

              {/* Peringatan Tetap */}
              <div className="p-3 bg-badge-bad-bg/60 border border-badge-bad-text/30 text-badge-bad-text rounded-card space-y-1.5">
                <p className="font-bold text-xs uppercase tracking-wide flex items-center gap-1.5">
                  <AlertTriangle className="w-4 h-4 shrink-0" />
                  Peringatan
                </p>
                <p className="text-[11px] leading-relaxed">
                  Hanya data yang dibuat oleh file ini yang dihapus. Data yang dilewati saat
                  import karena sudah ada tetap milik file sebelumnya.
                </p>
                <p className="text-[11px] leading-relaxed font-semibold">
                  Tindakan ini tidak dapat dibatalkan. Mengimpor ulang file akan mengembalikan
                  data tanpa isian PIC.
                </p>
              </div>

              {/* Bila jumlah_tergabung > 0 */}
              {dampak.jumlah_tergabung > 0 && (
                <div className="p-3.5 bg-badge-amb-bg/60 border border-badge-amb-text/30 rounded-card space-y-2.5">
                  <div className="flex items-start gap-2 text-badge-amb-text font-semibold text-xs">
                    <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
                    <span>
                      {formatAngka(dampak.jumlah_tergabung)} kunjungan tergabung dalam{' '}
                      {formatAngka(dampak.jumlah_kelompok_terdampak)} kelompok tagihan
                    </span>
                  </div>
                  <label className="flex items-start gap-2.5 cursor-pointer select-none text-ink text-xs font-medium">
                    <input
                      type="checkbox"
                      checked={uraiKelompok}
                      onChange={(e) => setUraiKelompok(e.target.checked)}
                      disabled={deleteMutation.isPending}
                      className="mt-0.5 rounded border-border text-teal focus:ring-teal"
                    />
                    <span>Urai kelompok tagihan terkait lalu hapus</span>
                  </label>
                  {!uraiKelompok && (
                    <p className="text-[11px] text-badge-bad-text">
                      Kotak centang di atas wajib dicentang untuk mengurai kelompok tagihan
                      terkait sebelum penghapusan data dapat dilakukan.
                    </p>
                  )}
                </div>
              )}

              {/* Input Konfirmasi */}
              <div className="space-y-2 pt-1">
                <label htmlFor="confirm-phrase-import" className="block font-medium text-ink">
                  Ketik persis{' '}
                  <span className="font-mono font-bold text-badge-bad-text select-all">
                    {expectedPhrase}
                  </span>{' '}
                  untuk mengonfirmasi:
                </label>
                <input
                  id="confirm-phrase-import"
                  type="text"
                  value={confirmText}
                  onChange={(e) => setConfirmText(e.target.value)}
                  placeholder={expectedPhrase}
                  disabled={deleteMutation.isPending}
                  autoComplete="off"
                  className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs font-mono placeholder:text-ink-secondary/40 focus:outline-none focus:ring-2 focus:ring-badge-bad-text"
                />
              </div>
            </>
          ) : null}
        </div>

        {/* Footer */}
        <div className="p-4 border-t border-border bg-surface/50 flex items-center justify-end gap-2.5">
          <button
            type="button"
            onClick={handleClose}
            disabled={deleteMutation.isPending}
            className="px-4 py-2 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors"
          >
            Batal
          </button>
          <button
            type="button"
            onClick={() => deleteMutation.mutate()}
            disabled={!canDelete || deleteMutation.isPending}
            className="px-4 py-2 bg-badge-bad-text hover:bg-[#85180f] text-white font-medium rounded-control shadow-sm transition-colors inline-flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
          >
            {deleteMutation.isPending && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
            <Trash2 className="w-3.5 h-3.5" />
            Hapus data
          </button>
        </div>
      </div>
    </div>
  );
};
