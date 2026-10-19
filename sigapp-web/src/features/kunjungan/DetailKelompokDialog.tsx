import React, { useState, useEffect } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { X, AlertCircle, Loader2, Trash2 } from 'lucide-react';
import { KelompokTagihanDetail } from '@/api/types';
import { kelompokTagihanApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { Badge } from '@/components/ui/Badge';
import { useToast } from '@/components/ui/Toast';
import { ApiError, ValidationError } from '@/api/client';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';

interface DetailKelompokDialogProps {
  isOpen: boolean;
  onClose: () => void;
  kelompokId: number | null;
  onSuccess?: () => void;
  onDissolved?: () => void;
  onUpdated?: () => void;
}

export const DetailKelompokDialog: React.FC<DetailKelompokDialogProps> = ({
  isOpen,
  onClose,
  kelompokId,
  onSuccess,
  onDissolved,
  onUpdated,
}) => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();

  const [selectedUtamaId, setSelectedUtamaId] = useState<number | null>(null);
  const [alasanUtama, setAlasanUtama] = useState<string>('');
  const [isUpdatingUtama, setIsUpdatingUtama] = useState<boolean>(false);
  const [isDeleting, setIsDeleting] = useState<boolean>(false);
  const [showConfirmUrai, setShowConfirmUrai] = useState<boolean>(false);
  const [serverError, setServerError] = useState<string | null>(null);

  const {
    data: detail,
    isLoading,
    isError,
    refetch,
  } = useQuery<KelompokTagihanDetail>({
    queryKey: kelompokId ? queryKeys.kelompokTagihan.detail(kelompokId) : ['kelompok', 'none'],
    queryFn: () => kelompokTagihanApi.get(kelompokId!),
    enabled: isOpen && !!kelompokId,
  });

  useEffect(() => {
    if (detail) {
      setSelectedUtamaId(detail.kunjungan_utama_id);
      setAlasanUtama(detail.alasan_pemilihan_utama || '');
      setServerError(null);
      setShowConfirmUrai(false);
    }
  }, [detail]);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen || !kelompokId) return null;

  // Handler Ganti Kunjungan Utama
  const handleUpdateUtama = async () => {
    if (!detail || !selectedUtamaId) return;
    setIsUpdatingUtama(true);
    setServerError(null);

    try {
      const allMemberIds = detail.anggota.map((a) => a.id);
      await kelompokTagihanApi.update(kelompokId, {
        kunjungan_utama_id: selectedUtamaId,
        kunjungan_ids: allMemberIds,
        alasan_pemilihan_utama: alasanUtama ? alasanUtama.trim() : null,
      });

      addToast({
        type: 'success',
        title: 'Kunjungan Utama Diperbarui',
        message: 'Kunjungan utama kelompok tagihan berhasil diubah.',
      });

      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      queryClient.invalidateQueries({ queryKey: queryKeys.kelompokTagihan.detail(kelompokId) });
      refetch();
      onSuccess?.();
      onUpdated?.();
    } catch (err: unknown) {
      if (err instanceof ValidationError) {
        const firstErr = Object.values(err.errors)[0]?.[0];
        setServerError(firstErr || err.message);
      } else if (err instanceof ApiError) {
        setServerError(err.message);
      } else {
        setServerError('Terjadi kesalahan saat memperbarui kunjungan utama.');
      }
    } finally {
      setIsUpdatingUtama(false);
    }
  };

  // Handler Urai Kelompok
  const handleUraiKelompok = async () => {
    setIsDeleting(true);
    setServerError(null);

    try {
      await kelompokTagihanApi.delete(kelompokId);

      addToast({
        type: 'success',
        title: 'Kelompok Diurai',
        message: 'Kelompok tagihan berhasil diurai dan seluruh anggota dipulihkan.',
      });

      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      onSuccess?.();
      onDissolved?.();
      onClose();
    } catch (err: unknown) {
      if (err instanceof ApiError) {
        setServerError(err.message);
      } else {
        setServerError('Gagal mengurai kelompok tagihan.');
      }
    } finally {
      setIsDeleting(false);
      setShowConfirmUrai(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/40 backdrop-blur-[1px] animate-in fade-in duration-150"
      role="dialog"
      aria-modal="true"
      aria-labelledby="detail-kelompok-title"
    >
      <div className="bg-white rounded-card border border-border shadow-2xl w-full max-w-xl overflow-hidden animate-in zoom-in-95 duration-150 flex flex-col max-h-[85vh]">
        {/* Header */}
        <div className="p-5 border-b border-border bg-white flex items-start justify-between gap-4">
          <div>
            <h2 id="detail-kelompok-title" className="text-lg font-bold text-ink">
              Detail Kelompok Tagihan #{kelompokId}
            </h2>
            {detail && (
              <p className="text-xs text-ink-secondary mt-0.5">
                Kategori:{' '}
                <span className="font-semibold text-ink">
                  {detail.potensi_pending || '—'}
                </span>{' '}
                · Dibuat oleh:{' '}
                <span className="text-ink">{detail.dibuat_oleh || 'PIC'}</span>
              </p>
            )}
          </div>
          <button
            type="button"
            onClick={onClose}
            className="text-ink-secondary hover:text-ink p-1 rounded-control transition-colors"
            aria-label="Tutup dialog"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Content */}
        <div className="flex-1 overflow-y-auto p-5 space-y-4 text-xs">
          {serverError && (
            <div className="p-3 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-control flex items-start gap-2">
              <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{serverError}</span>
            </div>
          )}

          {isLoading ? (
            <div className="flex items-center justify-center py-12 text-ink-secondary gap-2">
              <Loader2 className="w-4 h-4 animate-spin text-teal" />
              <span>Memuat rincian kelompok...</span>
            </div>
          ) : isError || !detail ? (
            <div className="p-4 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-card">
              Gagal memuat rincian kelompok tagihan.
            </div>
          ) : (
            <div className="space-y-4">
              {/* Anggota List Table */}
              <div className="space-y-1.5">
                <div className="flex items-center justify-between">
                  <span className="font-semibold text-ink">
                    Anggota Kelompok ({detail.anggota.length} kunjungan):
                  </span>
                  <span className="text-ink-secondary text-[11px]">
                    Pilih radio untuk mengganti kunjungan utama
                  </span>
                </div>

                <div className="border border-border rounded-control overflow-hidden">
                  <table className="w-full text-left border-collapse" role="table">
                    <thead>
                      <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase">
                        <th className="py-2 px-3 w-12 text-center">Utama</th>
                        <th className="py-2 px-3">ID Kunjungan</th>
                        <th className="py-2 px-3">Peran Saat Ini</th>
                        <th className="py-2 px-3">Status Klaim</th>
                      </tr>
                    </thead>
                    <tbody>
                      {detail.anggota.map((a) => {
                        const isMain = selectedUtamaId === a.id;
                        return (
                          <tr
                            key={a.id}
                            onClick={() => setSelectedUtamaId(a.id)}
                            className={`border-b border-border/60 transition-colors cursor-pointer ${
                              isMain ? 'bg-[#F0FAF7]' : 'hover:bg-surface/50'
                            }`}
                          >
                            <td className="py-2 px-3 text-center" onClick={(e) => e.stopPropagation()}>
                              <input
                                type="radio"
                                name="detail_kunjungan_utama"
                                checked={isMain}
                                onChange={() => setSelectedUtamaId(a.id)}
                                className="text-teal focus:ring-teal cursor-pointer"
                                aria-label={`Pilih utama ID ${a.id}`}
                              />
                            </td>
                            <td className="py-2 px-3 font-medium text-ink">
                              <div>Kunjungan #{a.id}</div>
                              {a.jenis_layanan && (
                                <div className="text-ink-secondary text-[11px] font-normal">
                                  {a.jenis_layanan}
                                </div>
                              )}
                            </td>
                            <td className="py-2 px-3">
                              {a.peran_gabung === 'utama' ? (
                                <Badge variant="blue">Utama</Badge>
                              ) : (
                                <Badge variant="gray">Digabung</Badge>
                              )}
                            </td>
                            <td className="py-2 px-3 text-ink">
                              {a.status_klaim || 'Digabung'}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>

              {/* Alasan Pemilihan Utama */}
              <div className="space-y-1">
                <label htmlFor="detail-alasan-utama" className="block font-semibold text-ink">
                  Alasan Pemilihan Kunjungan Utama
                </label>
                <textarea
                  id="detail-alasan-utama"
                  rows={2}
                  value={alasanUtama}
                  onChange={(e) => setAlasanUtama(e.target.value)}
                  placeholder="Alasan mengapa kunjungan ini dipilih sebagai utama..."
                  className="w-full bg-white border border-border rounded-control p-2.5 text-ink text-xs placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal"
                />
              </div>

              {/* Catatan kelompok */}
              {detail.catatan && (
                <div className="p-3 bg-surface rounded-control border border-border/70 text-ink">
                  <span className="font-semibold text-ink-secondary text-[11px] block">
                    Catatan Internal:
                  </span>
                  <p className="mt-0.5">{detail.catatan}</p>
                </div>
              )}

              {/* Konfirmasi Urai Box */}
              {showConfirmUrai && (
                <div className="p-3.5 bg-[#FBE0DC] border border-[#F2B0A8] rounded-card space-y-2 text-xs">
                  <p className="font-semibold text-[#9B1C12]">
                    Apakah Anda yakin ingin mengurai kelompok ini?
                  </p>
                  <p className="text-[#9B1C12]/90 text-[11px]">
                    Seluruh anggota kelompok akan dipulihkan ke status klaim dan kategori sebelum
                    digabung. Riwayat tercatat di audit log.
                  </p>
                  <div className="flex items-center gap-2 pt-1">
                    <button
                      type="button"
                      disabled={isDeleting}
                      onClick={handleUraiKelompok}
                      className="px-3 py-1.5 bg-[#9B1C12] hover:bg-[#85180f] text-white font-medium rounded-control transition-colors text-xs inline-flex items-center gap-1"
                    >
                      {isDeleting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                      Ya, urai kelompok
                    </button>
                    <button
                      type="button"
                      disabled={isDeleting}
                      onClick={() => setShowConfirmUrai(false)}
                      className="px-3 py-1.5 bg-white border border-border text-ink rounded-control text-xs"
                    >
                      Batal
                    </button>
                  </div>
                </div>
              )}
            </div>
          )}
        </div>

        {/* Footer */}
        <div className="p-4 border-t border-border bg-white flex items-center justify-between gap-3 text-xs">
          <div>
            {!showConfirmUrai && (
              <button
                type="button"
                onClick={() => setShowConfirmUrai(true)}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-bad hover:bg-[#FBE0DC]/40 font-medium rounded-control border border-transparent hover:border-[#F2B0A8] transition-colors"
              >
                <Trash2 className="w-3.5 h-3.5" />
                Urai kelompok
              </button>
            )}
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={onClose}
              className="px-3.5 py-2 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors"
            >
              Tutup
            </button>
            <button
              type="button"
              disabled={isUpdatingUtama || isLoading}
              onClick={handleUpdateUtama}
              className="inline-flex items-center gap-1.5 px-4 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white font-medium rounded-control shadow-sm transition-colors disabled:opacity-50"
            >
              {isUpdatingUtama && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
              Simpan perubahan utama
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
