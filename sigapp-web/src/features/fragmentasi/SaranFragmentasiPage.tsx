import React, { useState, useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  Calendar,
  AlertCircle,
  Loader2,
  Sparkles,
  Layers,
} from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { GabungTagihanDialog } from '@/features/kunjungan/GabungTagihanDialog';
import { saranFragmentasiApi, masterApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { formatTanggalWaktu, formatRupiah } from '@/lib/format';
import { useToast } from '@/components/ui/Toast';
import { ApiError, ValidationError } from '@/api/client';
import {
  SaranFragmentasiResponse,
  SaranFragmentasiItem,
  MasterItem,
} from '@/api/types';

function formatSepDisplay(noSep?: string | null): string {
  if (!noSep) return '—';
  if (noSep.length > 12) {
    return `...${noSep.slice(-7)}`;
  }
  return noSep;
}

export const SaranFragmentasiPage: React.FC = () => {
  const { addToast } = useToast();

  // Filter input states
  const [tanggalDari, setTanggalDari] = useState<string>('');
  const [tanggalSampai, setTanggalSampai] = useState<string>('');
  const [mode, setMode] = useState<'semua' | 'jarak' | 'frekuensi'>('semua');

  // Active query parameters (only populated when "Cari saran" is clicked)
  const [searchParams, setSearchParams] = useState<{
    tanggal_dari: string;
    tanggal_sampai: string;
    mode: 'semua' | 'jarak' | 'frekuensi';
  } | null>(null);

  const [dateValidationError, setDateValidationError] = useState<string | null>(null);
  const [apiErrorMessage, setApiErrorMessage] = useState<string | null>(null);

  // Dialog Gabung Tagihan state
  const [activeDialog, setActiveDialog] = useState<{
    isOpen: boolean;
    initialVisitId?: number;
    initialSelectedIds?: number[];
    initialKategoriId?: number;
    initialSubKategoriId?: number;
    subKategoriNama?: string;
  }>({
    isOpen: false,
  });

  // Query potensi-pending for identifying "Fragmentasi" category id
  const { data: potensiList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.master.resource('potensi-pending'),
    queryFn: () => masterApi.list('potensi-pending'),
    staleTime: 10 * 60 * 1000,
  });

  const fragmentasiCategory = useMemo(() => {
    return potensiList.find(
      (p) =>
        p.nama.toLowerCase().includes('fragmentasi') &&
        p.ada_gabung
    ) || potensiList.find((p) => p.nama.toLowerCase().includes('fragmentasi'));
  }, [potensiList]);

  // Main Saran Fragmentasi query: only runs when searchParams is set
  const {
    data: saranResponse,
    isLoading,
    isFetching,
    error: queryError,
    refetch,
  } = useQuery<SaranFragmentasiResponse, Error>({
    queryKey: searchParams ? queryKeys.saranFragmentasi.list(searchParams) : ['saran-fragmentasi', 'none'],
    queryFn: async () => {
      if (!searchParams) throw new Error('Rentang tanggal wajib diisi.');
      setApiErrorMessage(null);
      try {
        return await saranFragmentasiApi.list(searchParams);
      } catch (err: unknown) {
        if (err instanceof ValidationError) {
          const firstErr =
            err.errors.tanggal_sampai?.[0] ||
            err.errors.tanggal_dari?.[0] ||
            err.message;
          setApiErrorMessage(firstErr);
          throw new Error(firstErr);
        } else if (err instanceof ApiError) {
          setApiErrorMessage(err.message);
          throw new Error(err.message);
        }
        throw err;
      }
    },
    enabled: !!searchParams,
    retry: false,
  });

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    setDateValidationError(null);
    setApiErrorMessage(null);

    if (!tanggalDari || !tanggalSampai) {
      setDateValidationError('Rentang tanggal wajib diisi.');
      return;
    }

    if (tanggalDari > tanggalSampai) {
      setDateValidationError('Tanggal dari tidak boleh melebihi tanggal sampai.');
      return;
    }

    setSearchParams({
      tanggal_dari: tanggalDari,
      tanggal_sampai: tanggalSampai,
      mode,
    });
  };

  const handleOpenGabung = (item: SaranFragmentasiItem) => {
    if (!item.kunjungan || item.kunjungan.length === 0) return;

    setActiveDialog({
      isOpen: true,
      initialVisitId: item.kunjungan[0].id,
      initialSelectedIds: item.kunjungan.map((k) => k.id),
      initialKategoriId: fragmentasiCategory?.id,
      initialSubKategoriId: item.sub_kategori_saran?.id,
      subKategoriNama: item.sub_kategori_saran?.nama,
    });
  };

  const saranList = saranResponse?.data || [];
  const dikecualikan = saranResponse?.dikecualikan;
  const hasSearched = !!searchParams;

  return (
    <div className="p-8 space-y-6">
      {/* Title */}
      <div>
        <h1 className="text-2xl font-bold text-ink">Saran Fragmentasi</h1>
      </div>

      {/* Filter and Search Bar */}
      <div className="space-y-2">
        <form onSubmit={handleSearch} className="flex flex-wrap items-center gap-3">
          {/* Rentang Tanggal Inputs */}
          <div className="flex items-center gap-2 bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus-within:ring-1 focus-within:ring-teal">
            <Calendar className="w-3.5 h-3.5 text-ink-secondary shrink-0" />
            <input
              type="date"
              aria-label="Tanggal Dari"
              value={tanggalDari}
              onChange={(e) => {
                setTanggalDari(e.target.value);
                setDateValidationError(null);
              }}
              className="bg-transparent text-ink text-xs focus:outline-none cursor-pointer"
            />
            <span className="text-ink-secondary font-medium">–</span>
            <input
              type="date"
              aria-label="Tanggal Sampai"
              value={tanggalSampai}
              onChange={(e) => {
                setTanggalSampai(e.target.value);
                setDateValidationError(null);
              }}
              className="bg-transparent text-ink text-xs focus:outline-none cursor-pointer"
            />
          </div>

          {/* Mode Dropdown */}
          <div className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink">
            <label htmlFor="mode-select" className="text-ink-secondary mr-1">
              Mode:
            </label>
            <select
              id="mode-select"
              aria-label="Mode"
              value={mode}
              onChange={(e) => setMode(e.target.value as 'semua' | 'jarak' | 'frekuensi')}
              className="bg-transparent font-medium text-ink focus:outline-none cursor-pointer"
            >
              <option value="semua">Semua</option>
              <option value="jarak">Jarak</option>
              <option value="frekuensi">Frekuensi</option>
            </select>
          </div>

          {/* Button Cari saran */}
          <button
            type="submit"
            disabled={isFetching}
            className="inline-flex items-center gap-2 px-4 py-2 bg-teal hover:bg-teal-hover text-white text-xs font-medium rounded-control shadow-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
          >
            {isFetching ? (
              <>
                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                Mencari...
              </>
            ) : (
              'Cari saran'
            )}
          </button>
        </form>

        {/* Subtitle / Disclaimer */}
        <p className="text-xs text-ink-secondary">
          Hanya saran: PIC yang memutuskan. Rentang tanggal wajib diisi.
        </p>

        {/* Client-side Date Validation Error */}
        {dateValidationError && (
          <div className="inline-flex items-center gap-1.5 text-xs text-bad bg-bad-light/30 border border-bad/30 px-3 py-1.5 rounded-control">
            <AlertCircle className="w-3.5 h-3.5 shrink-0" />
            <span>{dateValidationError}</span>
          </div>
        )}

        {/* Backend 422 Error Banner (e.g. range > 92 days) */}
        {apiErrorMessage && (
          <div className="p-3 bg-bad-light/40 border border-bad/40 text-bad rounded-card text-xs flex items-center gap-2">
            <AlertCircle className="w-4 h-4 shrink-0" />
            <span>{apiErrorMessage}</span>
          </div>
        )}
      </div>

      {/* Ringkasan Dikecualikan Chips */}
      {hasSearched && dikecualikan && (
        <div className="flex flex-wrap items-center gap-2 pt-1">
          <span className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-ink/80 border border-gray-200">
            Poli rutin/rehab dikecualikan: {dikecualikan.jenis_layanan}
          </span>
          <span className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-ink/80 border border-gray-200">
            SEP sama: {dikecualikan.sep_sama}
          </span>
          <span className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-ink/80 border border-gray-200">
            Rawat inap: {dikecualikan.rawat_inap}
          </span>
          <span className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-ink/80 border border-gray-200">
            Sudah tergabung: {dikecualikan.sudah_tergabung}
          </span>
        </div>
      )}

      {/* Content Area */}
      {!hasSearched ? (
        /* Belum dicari state */
        <div className="bg-white rounded-card border border-border p-12 text-center shadow-sm">
          <div className="w-12 h-12 rounded-full bg-teal-light/50 text-teal flex items-center justify-center mx-auto mb-3">
            <Sparkles className="w-6 h-6" />
          </div>
          <h2 className="text-base font-semibold text-ink mb-1">
            Cari Saran Fragmentasi
          </h2>
          <p className="text-xs text-ink-secondary max-w-md mx-auto">
            Masukkan rentang tanggal dan pilih mode untuk menampilkan kelompok kunjungan yang berpotensi menjadi fragmentasi rawat jalan.
          </p>
        </div>
      ) : isLoading ? (
        /* Loading state */
        <div className="bg-white rounded-card border border-border p-12 text-center shadow-sm flex flex-col items-center justify-center gap-3">
          <Loader2 className="w-8 h-8 animate-spin text-teal" />
          <p className="text-xs text-ink-secondary">
            Menganalisis riwayat kunjungan pasien...
          </p>
        </div>
      ) : queryError && !apiErrorMessage ? (
        /* Generic Query Error */
        <div className="bg-white rounded-card border border-border p-8 text-center shadow-sm">
          <AlertCircle className="w-8 h-8 text-bad mx-auto mb-2" />
          <p className="text-xs text-bad font-medium mb-3">
            Gagal memuat saran fragmentasi. Silakan periksa koneksi dan coba lagi.
          </p>
          <button
            type="button"
            onClick={() => refetch()}
            className="px-3 py-1.5 bg-surface hover:bg-border text-ink text-xs font-medium rounded-control border border-border"
          >
            Coba Lagi
          </button>
        </div>
      ) : saranList.length === 0 ? (
        /* Kosong state */
        <div className="bg-white rounded-card border border-border p-12 text-center shadow-sm">
          <div className="w-10 h-10 rounded-full bg-surface text-ink-secondary flex items-center justify-center mx-auto mb-2">
            <Layers className="w-5 h-5" />
          </div>
          <h2 className="text-sm font-semibold text-ink mb-1">
            Tidak Ada Saran Fragmentasi
          </h2>
          <p className="text-xs text-ink-secondary">
            Tidak ditemukan potensi fragmentasi untuk rentang tanggal dan mode yang dipilih.
          </p>
        </div>
      ) : (
        /* Daftar Kartu Saran Pasien */
        <div className="space-y-4">
          {saranList.map((item, patientIdx) => {
            const isJarak = item.jenis === 'jarak_7_hari';
            const isFrekuensi = item.jenis === 'frekuensi_bulanan';

            return (
              <div
                key={`${item.no_rm}-${patientIdx}`}
                className="bg-white rounded-card border border-border shadow-sm overflow-hidden"
              >
                {/* Header Kartu */}
                <div className="px-5 py-3.5 flex items-center justify-between border-b border-border bg-white">
                  <div className="flex flex-wrap items-center gap-2.5">
                    <span className="font-semibold text-ink text-sm">
                      {item.nama_pasien}
                    </span>
                    <span className="font-mono text-ink-secondary text-xs">
                      {item.no_rm}
                    </span>
                    {isJarak && (
                      <Badge variant="amb" className="text-xs font-medium px-2 py-0.5">
                        Jarak ≤ 7 hari
                      </Badge>
                    )}
                    {isFrekuensi && (
                      <Badge variant="blue" className="text-xs font-medium px-2 py-0.5">
                        Frekuensi bulanan · kunjungan ke-3
                      </Badge>
                    )}
                  </div>

                  <button
                    type="button"
                    onClick={() => handleOpenGabung(item)}
                    className="inline-flex items-center px-3.5 py-1.5 bg-teal hover:bg-teal-hover text-white text-xs font-medium rounded-control shadow-sm transition-colors cursor-pointer"
                  >
                    Buat kelompok
                  </button>
                </div>

                {/* Tabel Kunjungan Pasien */}
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead>
                      <tr className="bg-surface/70 border-b border-border text-[11px] font-semibold text-ink-secondary uppercase tracking-wider">
                        <th className="py-2.5 px-5">TANGGAL</th>
                        <th className="py-2.5 px-4">LAYANAN</th>
                        <th className="py-2.5 px-4">SEP</th>
                        <th className="py-2.5 px-5 text-right">TARIF</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border/60">
                      {item.kunjungan.map((k, vIdx) => {
                        const isKe3Dst =
                          isFrekuensi &&
                          (item.kunjungan_ke_3_dst?.includes(k.id) || vIdx >= 2);

                        return (
                          <tr key={k.id} className="hover:bg-surface/40 transition-colors">
                            <td className="py-2.5 px-5 whitespace-nowrap">
                              {isKe3Dst ? (
                                <span>
                                  <span className="font-bold text-ink">
                                    {formatTanggalWaktu(k.tgl_registrasi, false)}
                                  </span>{' '}
                                  <span className="text-[11px] font-normal text-ink-secondary">
                                    (ke-{vIdx + 1})
                                  </span>
                                </span>
                              ) : (
                                <span className="text-ink">
                                  {formatTanggalWaktu(k.tgl_registrasi, false)}
                                </span>
                              )}
                            </td>
                            <td className="py-2.5 px-4 text-ink font-medium">
                              {k.jenis_layanan || '—'}
                            </td>
                            <td className="py-2.5 px-4 text-ink-secondary font-mono text-[11px]">
                              {formatSepDisplay(k.no_sep)}
                            </td>
                            <td className="py-2.5 px-5 text-right font-medium text-ink">
                              {k.tarif !== null && k.tarif !== undefined
                                ? formatRupiah(k.tarif)
                                : '—'}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {/* Dialog Gabung Tagihan */}
      <GabungTagihanDialog
        isOpen={activeDialog.isOpen}
        onClose={() =>
          setActiveDialog({
            isOpen: false,
          })
        }
        initialVisitId={activeDialog.initialVisitId}
        initialSelectedIds={activeDialog.initialSelectedIds}
        initialKategoriId={activeDialog.initialKategoriId}
        initialSubKategoriId={activeDialog.initialSubKategoriId}
        onSuccess={() => {
          addToast({
            type: 'success',
            title: 'Kelompok Dibuat',
            message: 'Kelompok tagihan fragmentasi berhasil dibuat.',
          });
          refetch();
        }}
      />
    </div>
  );
};
