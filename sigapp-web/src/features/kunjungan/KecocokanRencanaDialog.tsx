import React from 'react';
import { X, Users, Calendar } from 'lucide-react';
import { Kunjungan, PemberitahuanRencanaItem } from '@/api/types';
import { formatTanggalWaktu } from '@/lib/format';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';

interface KecocokanRencanaDialogProps {
  isOpen: boolean;
  onClose: () => void;
  kunjunganSumber: Kunjungan | null;
  pemberitahuan: PemberitahuanRencanaItem | null;
  onBuatKelompok: () => void;
}

export const KecocokanRencanaDialog: React.FC<KecocokanRencanaDialogProps> = ({
  isOpen,
  onClose,
  kunjunganSumber,
  pemberitahuan,
  onBuatKelompok,
}) => {
  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen || !kunjunganSumber || !pemberitahuan) return null;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="kecocokan-dialog-title"
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm animate-fade-in"
    >
      <div className="bg-white rounded-card shadow-modal border border-border w-full max-w-lg overflow-hidden flex flex-col">
        {/* Header */}
        <div className="px-5 py-4 border-b border-border flex items-center justify-between bg-surface-header">
          <div className="flex items-center gap-2">
            <div className="w-8 h-8 rounded-full bg-teal/10 flex items-center justify-center text-teal">
              <Calendar className="w-4 h-4" />
            </div>
            <div>
              <h2 id="kecocokan-dialog-title" className="text-sm font-bold text-ink">
                Sudah ada kunjungan pasien ini pada {formatTanggalWaktu(pemberitahuan.tanggal, false)}
              </h2>
              <p className="text-xs text-ink-secondary">
                Ditemukan kunjungan cocok dengan rencana kasus
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="text-ink-secondary hover:text-ink p-1 rounded-control transition-colors"
            aria-label="Tutup dialog"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Content */}
        <div className="p-5 space-y-4 text-xs text-ink">
          <div className="bg-surface rounded-control p-3 border border-border space-y-1.5">
            <div className="font-semibold text-ink">Kasus Rencana:</div>
            <div className="grid grid-cols-2 gap-2 text-ink-secondary">
              <div>
                <span className="text-[11px] block">Pasien:</span>
                <span className="font-medium text-ink">
                  {pemberitahuan.rencana.nama_pasien} ({pemberitahuan.rencana.no_rm})
                </span>
              </div>
              <div>
                <span className="text-[11px] block">
                  {pemberitahuan.rencana.label_tanggal || 'Tanggal Rencana'}:
                </span>
                <span className="font-medium text-ink">
                  {formatTanggalWaktu(pemberitahuan.rencana.tanggal_rencana, false)}
                </span>
              </div>
            </div>
          </div>

          <div className="bg-teal/5 rounded-control p-3 border border-teal/20 space-y-1.5">
            <div className="font-semibold text-teal flex items-center gap-1.5">
              <span>Kunjungan yang Cocok:</span>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div>
                <span className="text-[11px] text-ink-secondary block">Tanggal Registrasi:</span>
                <span className="font-medium text-ink">
                  {formatTanggalWaktu(pemberitahuan.cocok.tgl_registrasi)}
                </span>
              </div>
              <div>
                <span className="text-[11px] text-ink-secondary block">Layanan:</span>
                <span className="font-medium text-ink">
                  {pemberitahuan.cocok.jenis_layanan || '—'}
                </span>
              </div>
              <div className="col-span-2">
                <span className="text-[11px] text-ink-secondary block">No. SEP:</span>
                <span className="font-mono text-ink">
                  {pemberitahuan.cocok.no_sep || '—'}
                </span>
              </div>
            </div>
          </div>

          <p className="text-ink-secondary text-[11px]">
            Anda dapat langsung menggabungkan kedua kunjungan ini menjadi satu kelompok tagihan sekarang atau melakukannya nanti.
          </p>
        </div>

        {/* Footer */}
        <div className="px-5 py-3 border-t border-border bg-surface flex items-center justify-end gap-2">
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 border border-border text-ink bg-white hover:bg-surface rounded-control text-xs font-medium transition-colors"
          >
            Nanti
          </button>
          <button
            type="button"
            onClick={onBuatKelompok}
            className="px-4 py-2 bg-teal hover:bg-teal-hover text-white rounded-control text-xs font-medium transition-colors flex items-center gap-1.5"
          >
            <Users className="w-3.5 h-3.5" />
            <span>Buat kelompok</span>
          </button>
        </div>
      </div>
    </div>
  );
};
