import React, { useState, useEffect, useMemo } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { X, Check, AlertCircle, ArrowLeft, Loader2, Info } from 'lucide-react';
import { Kunjungan, MasterItem, RiwayatPasienItem, RiwayatPasienResponse } from '@/api/types';
import { kunjunganApi, kelompokTagihanApi, masterApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { Badge } from '@/components/ui/Badge';
import { SepBadge } from '@/components/ui/SepBadge';
import { formatTanggalWaktu, formatRupiah } from '@/lib/format';
import { useToast } from '@/components/ui/Toast';
import { ApiError, ValidationError } from '@/api/client';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';

interface GabungTagihanDialogProps {
  isOpen: boolean;
  onClose: () => void;
  kunjungan?: Kunjungan | null;
  initialVisitId?: number | null;
  initialSelectedIds?: number[];
  initialKategoriId?: number;
  initialSubKategoriId?: number;
  subKategoriNama?: string;
  onSuccess?: (groupId: number) => void;
}

export const GabungTagihanDialog: React.FC<GabungTagihanDialogProps> = ({
  isOpen,
  onClose,
  kunjungan,
  initialVisitId,
  initialSelectedIds,
  initialKategoriId,
  initialSubKategoriId: _initialSubKategoriId,
  subKategoriNama,
  onSuccess,
}) => {
  const queryClient = useQueryClient();
  const { addToast } = useToast();

  const activeVisitId = initialVisitId ?? kunjungan?.id ?? null;

  // Stepper state: 1 = Pilih kunjungan, 2 = Kategori & kunjungan utama, 3 = Konfirmasi
  const [step, setStep] = useState<1 | 2 | 3>(1);

  // Form selection state
  const [selectedVisitIds, setSelectedVisitIds] = useState<number[]>([]);
  const [selectedPotensiPendingId, setSelectedPotensiPendingId] = useState<number | null>(null);
  const [kunjunganUtamaId, setKunjunganUtamaId] = useState<number | null>(null);
  const [alasanPemilihanUtama, setAlasanPemilihanUtama] = useState<string>('');
  const [catatan, setCatatan] = useState<string>('');

  const [isSubmitting, setIsSubmitting] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);

  // Fetch patient history visits
  const {
    data: riwayatData,
    isLoading: isLoadingRiwayat,
    isError: isErrorRiwayat,
  } = useQuery<RiwayatPasienResponse>({
    queryKey: activeVisitId ? queryKeys.kunjungan.riwayatPasien(activeVisitId) : ['kunjungan', 'riwayat', 'none'],
    queryFn: () => kunjunganApi.riwayatPasien(activeVisitId!),
    enabled: isOpen && !!activeVisitId,
  });

  // Fetch Potensi Pending list (only ada_gabung === true)
  const { data: potensiList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.master.resource('potensi-pending'),
    queryFn: () => masterApi.list('potensi-pending'),
    staleTime: 10 * 60 * 1000,
  });

  const mergeableCategories = useMemo(() => {
    return potensiList.filter((p) => p.ada_gabung);
  }, [potensiList]);

  // Initial population from props
  useEffect(() => {
    if (isOpen) {
      setStep(1);
      setServerError(null);
      setAlasanPemilihanUtama('');
      setCatatan('');

      if (initialSelectedIds && initialSelectedIds.length >= 2) {
        setSelectedVisitIds(initialSelectedIds);
      } else if (activeVisitId) {
        setSelectedVisitIds([activeVisitId]);
      } else {
        setSelectedVisitIds([]);
      }

      if (initialKategoriId) {
        setSelectedPotensiPendingId(initialKategoriId);
      } else if (kunjungan?.potensi_pending?.id) {
        setSelectedPotensiPendingId(kunjungan.potensi_pending.id);
      } else {
        setSelectedPotensiPendingId(null);
      }
    }
  }, [isOpen, activeVisitId, initialSelectedIds, initialKategoriId, kunjungan]);

  const patientName = riwayatData?.nama_pasien || kunjungan?.nama_pasien || 'Pasien';
  const patientNoRm = riwayatData?.no_rm || kunjungan?.no_rm || '—';
  const allVisits = useMemo(() => riwayatData?.data || [], [riwayatData?.data]);

  // Selected Potensi object
  const selectedPotensi = useMemo(() => {
    return mergeableCategories.find((p) => p.id === selectedPotensiPendingId) || null;
  }, [mergeableCategories, selectedPotensiPendingId]);

  // Set default category when available
  useEffect(() => {
    if (!selectedPotensiPendingId && mergeableCategories.length > 0) {
      const defaultCat = initialKategoriId
        ? mergeableCategories.find((c) => c.id === initialKategoriId)
        : mergeableCategories[0];
      if (defaultCat) {
        setSelectedPotensiPendingId(defaultCat.id);
      }
    }
  }, [selectedPotensiPendingId, mergeableCategories, initialKategoriId]);

  // Visits selected by user
  const selectedVisits = useMemo(() => {
    return allVisits.filter((v) => selectedVisitIds.includes(v.id));
  }, [allVisits, selectedVisitIds]);

  // Auto-select kunjungan utama when step 2 opens or visits change
  useEffect(() => {
    if (step === 2 && selectedVisits.length > 0) {
      if (!kunjunganUtamaId || !selectedVisitIds.includes(kunjunganUtamaId)) {
        if (selectedPotensi?.strategi_gabung === 'latest_tindakan') {
          // Choose latest visit
          const sorted = [...selectedVisits].sort((a, b) =>
            (b.tgl_registrasi || '').localeCompare(a.tgl_registrasi || '')
          );
          setKunjunganUtamaId(sorted[0].id);
        } else {
          // Choose earliest visit by default
          const sorted = [...selectedVisits].sort((a, b) =>
            (a.tgl_registrasi || '').localeCompare(b.tgl_registrasi || '')
          );
          setKunjunganUtamaId(sorted[0].id);
        }
      }
    }
  }, [step, selectedVisits, selectedVisitIds, kunjunganUtamaId, selectedPotensi]);

  // Determine earliest visit among selected
  const earliestSelectedVisit = useMemo(() => {
    if (selectedVisits.length === 0) return null;
    return [...selectedVisits].sort((a, b) =>
      (a.tgl_registrasi || '').localeCompare(b.tgl_registrasi || '')
    )[0];
  }, [selectedVisits]);

  // Validation rule for alasan:
  // - first_or_highest_tarif: required if utama !== earliest
  // - highest_tarif: always required
  // - latest_tindakan: optional
  const isAlasanWajib = useMemo(() => {
    if (!selectedPotensi) return false;
    const strat = selectedPotensi.strategi_gabung;
    if (strat === 'highest_tarif') return true;
    if (strat === 'first_or_highest_tarif') {
      return kunjunganUtamaId !== earliestSelectedVisit?.id;
    }
    return false;
  }, [selectedPotensi, kunjunganUtamaId, earliestSelectedVisit]);

  // Check disabled status & reason for a visit in step 1
  const getDisabledInfo = (v: RiwayatPasienItem): { disabled: boolean; reason?: string } => {
    // 1. Sudah tergabung di kelompok
    if (v.kelompok_id) {
      return {
        disabled: true,
        reason: `Tidak dapat digabung: sudah tergabung di kelompok #${v.kelompok_id}`,
      };
    }

    // 2. SEP rawat inap
    if (v.sep_efektif === 'rawat_inap') {
      return {
        disabled: true,
        reason: 'Tidak dapat digabung: SEP rawat inap',
      };
    }

    // 3. No. SEP valid sama dengan kunjungan lain yang sudah dipilih
    if (v.no_sep && v.sep_efektif === 'valid') {
      const otherSelectedWithSameSep = selectedVisits.find(
        (sv) => sv.id !== v.id && sv.no_sep === v.no_sep && sv.sep_efektif === 'valid'
      );
      if (otherSelectedWithSameSep) {
        return {
          disabled: true,
          reason: `Tidak dapat digabung: No. SEP sama (${v.no_sep}) dengan kunjungan terpilih`,
        };
      }
    }

    return { disabled: false };
  };

  const handleToggleVisit = (id: number) => {
    setServerError(null);
    if (selectedVisitIds.includes(id)) {
      setSelectedVisitIds(selectedVisitIds.filter((vId) => vId !== id));
    } else {
      setSelectedVisitIds([...selectedVisitIds, id]);
    }
  };

  const handleNextToStep2 = () => {
    if (selectedVisitIds.length < 2) {
      setServerError('Pilih minimal 2 kunjungan untuk digabungkan.');
      return;
    }
    setServerError(null);
    setStep(2);
  };

  const handleNextToStep3 = () => {
    if (!selectedPotensiPendingId) {
      setServerError('Pilih kategori penggabungan tagihan.');
      return;
    }
    if (!kunjunganUtamaId) {
      setServerError('Pilih salah satu kunjungan sebagai kunjungan utama.');
      return;
    }
    if (isAlasanWajib && (!alasanPemilihanUtama || alasanPemilihanUtama.trim().length < 5)) {
      setServerError('Alasan pemilihan kunjungan utama wajib diisi (minimal 5 karakter).');
      return;
    }
    setServerError(null);
    setStep(3);
  };

  // Submit final group creation
  const handleConfirmMerge = async () => {
    if (!selectedPotensiPendingId || !kunjunganUtamaId || selectedVisitIds.length < 2) {
      return;
    }

    setIsSubmitting(true);
    setServerError(null);

    try {
      const res = await kelompokTagihanApi.create({
        potensi_pending_id: selectedPotensiPendingId,
        kunjungan_utama_id: kunjunganUtamaId,
        kunjungan_ids: selectedVisitIds,
        alasan_pemilihan_utama: alasanPemilihanUtama ? alasanPemilihanUtama.trim() : null,
        catatan: catatan ? catatan.trim() : null,
      });

      addToast({
        type: 'success',
        title: 'Penggabungan Berhasil',
        message: `Kelompok tagihan #${res.id} berhasil dibuat dengan ${res.anggota.length} kunjungan.`,
      });

      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      onSuccess?.(res.id);
      onClose();
    } catch (err: unknown) {
      if (err instanceof ValidationError) {
        const firstErr = Object.values(err.errors)[0]?.[0];
        setServerError(firstErr || err.message);
      } else if (err instanceof ApiError) {
        setServerError(err.message);
      } else {
        setServerError('Terjadi kesalahan saat menggabungkan tagihan.');
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen) return null;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/40 backdrop-blur-[1px] animate-in fade-in duration-150"
      role="dialog"
      aria-modal="true"
      aria-labelledby="gabung-dialog-title"
    >
      <div className="bg-white rounded-card border border-border shadow-2xl w-full max-w-2xl overflow-hidden animate-in zoom-in-95 duration-150 flex flex-col max-h-[90vh]">
        {/* Header */}
        <div className="p-6 border-b border-border bg-white space-y-4">
          <div className="flex items-start justify-between gap-4">
            <div>
              <h2 id="gabung-dialog-title" className="text-xl font-bold text-ink">
                Gabungkan tagihan
              </h2>
              <p className="text-xs text-ink-secondary mt-0.5">
                <span className="font-semibold text-ink">{patientName}</span> ·{' '}
                <span>No. RM {patientNoRm}</span>
              </p>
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

          {/* Stepper Header Bar */}
          <div className="grid grid-cols-3 gap-2 bg-surface-tableHeader p-1 rounded-control border border-border text-xs select-none">
            <div
              className={`flex items-center justify-center py-1.5 px-3 rounded-control font-medium transition-colors ${
                step === 1
                  ? 'bg-teal text-white shadow-sm'
                  : 'bg-[#DCF3E8] text-[#0B5A3A]'
              }`}
            >
              1 · Pilih kunjungan {step > 1 && <Check className="w-3.5 h-3.5 ml-1" />}
            </div>
            <div
              className={`flex items-center justify-center py-1.5 px-3 rounded-control font-medium transition-colors ${
                step === 2
                  ? 'bg-teal text-white shadow-sm'
                  : step > 2
                  ? 'bg-[#DCF3E8] text-[#0B5A3A]'
                  : 'text-ink-secondary'
              }`}
            >
              2 · Kategori & utama {step > 2 && <Check className="w-3.5 h-3.5 ml-1" />}
            </div>
            <div
              className={`flex items-center justify-center py-1.5 px-3 rounded-control font-medium transition-colors ${
                step === 3 ? 'bg-teal text-white shadow-sm' : 'text-ink-secondary'
              }`}
            >
              3 · Konfirmasi
            </div>
          </div>
        </div>

        {/* Dialog Body */}
        <div className="flex-1 overflow-y-auto p-6 space-y-5 text-xs">
          {serverError && (
            <div className="p-3.5 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-control flex items-start gap-2">
              <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{serverError}</span>
            </div>
          )}

          {/* ================= STEP 1: PILIH KUNJUNGAN ================= */}
          {step === 1 && (
            <div className="space-y-4">
              <div className="flex items-center justify-between">
                <span className="font-semibold text-ink">
                  Pilih minimal 2 kunjungan yang akan digabung:
                </span>
                <span className="text-ink-secondary">
                  {selectedVisitIds.length} terpilih
                </span>
              </div>

              {isLoadingRiwayat ? (
                <div className="flex items-center justify-center py-12 text-ink-secondary gap-2">
                  <Loader2 className="w-4 h-4 animate-spin text-teal" />
                  <span>Memuat riwayat kunjungan pasien...</span>
                </div>
              ) : isErrorRiwayat ? (
                <div className="p-4 bg-[#FBE0DC] border border-[#F2B0A8] text-[#9B1C12] rounded-card">
                  Gagal memuat riwayat kunjungan pasien.
                </div>
              ) : allVisits.length === 0 ? (
                <div className="py-8 text-center text-ink-secondary">
                  Tidak ada data kunjungan untuk pasien ini.
                </div>
              ) : (
                <div className="border border-border rounded-control overflow-hidden">
                  <table className="w-full text-left border-collapse" role="table">
                    <thead>
                      <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase tracking-wider">
                        <th className="py-2.5 px-3 w-10 text-center">Pilih</th>
                        <th className="py-2.5 px-3">Tanggal</th>
                        <th className="py-2.5 px-3">Layanan</th>
                        <th className="py-2.5 px-3">SEP</th>
                        <th className="py-2.5 px-3">Tarif</th>
                      </tr>
                    </thead>
                    <tbody>
                      {allVisits.map((v) => {
                        const { disabled, reason } = getDisabledInfo(v);
                        const isChecked = selectedVisitIds.includes(v.id);

                        return (
                          <tr
                            key={v.id}
                            className={`border-b border-border/60 transition-colors ${
                              disabled
                                ? 'bg-surface/60 text-ink-muted cursor-not-allowed'
                                : isChecked
                                ? 'bg-[#F0FAF7]'
                                : 'hover:bg-surface/50 cursor-pointer'
                            }`}
                            onClick={() => {
                              if (!disabled) handleToggleVisit(v.id);
                            }}
                          >
                            <td className="py-2.5 px-3 text-center" onClick={(e) => e.stopPropagation()}>
                              <input
                                type="checkbox"
                                checked={isChecked}
                                disabled={disabled}
                                onChange={() => handleToggleVisit(v.id)}
                                className="rounded border-border text-teal focus:ring-teal cursor-pointer disabled:cursor-not-allowed"
                                aria-label={`Pilih kunjungan tanggal ${v.tgl_registrasi || '-'}`}
                              />
                            </td>
                            <td className="py-2.5 px-3 font-medium text-ink">
                              <div>{formatTanggalWaktu(v.tgl_registrasi, false)}</div>
                              {disabled && reason && (
                                <div className="text-[10px] text-bad mt-0.5 font-normal">
                                  {reason}
                                </div>
                              )}
                            </td>
                            <td className="py-2.5 px-3 text-ink">
                              {v.jenis_layanan || '—'}
                            </td>
                            <td className="py-2.5 px-3">
                              <div className="font-mono text-[11px] text-ink">{v.no_sep || '—'}</div>
                              <SepBadge kunjungan={v} showActions={false} className="mt-0.5" />
                            </td>
                            <td className="py-2.5 px-3 text-ink">
                              {v.tarif ? formatRupiah(v.tarif) : '—'}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          )}

          {/* ================= STEP 2: KATEGORI & KUNJUNGAN UTAMA ================= */}
          {step === 2 && (
            <div className="space-y-4">
              {/* Kategori Select */}
              <div className="space-y-1">
                <label htmlFor="select-kategori-gabung" className="block font-semibold text-ink">
                  Kategori
                </label>
                <select
                  id="select-kategori-gabung"
                  value={selectedPotensiPendingId ?? ''}
                  onChange={(e) => {
                    setSelectedPotensiPendingId(Number(e.target.value));
                    setServerError(null);
                  }}
                  className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
                >
                  {mergeableCategories.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.nama}
                    </option>
                  ))}
                </select>
                {selectedPotensi && (
                  <p className="text-[11px] text-ink-secondary mt-1">
                    {selectedPotensi.strategi_gabung === 'first_or_highest_tarif' &&
                      'Strategi: utama = kunjungan pertama atau yang bertarif tertinggi (penunjang/tindakan).'}
                    {selectedPotensi.strategi_gabung === 'highest_tarif' &&
                      'Strategi: utama = kunjungan bertarif tertinggi, dipilih PIC.'}
                    {selectedPotensi.strategi_gabung === 'latest_tindakan' &&
                      'Strategi: utama = kunjungan terakhir / hari tindakan.'}
                  </p>
                )}
                {subKategoriNama && (
                  <div className="mt-1.5 flex items-center gap-1.5 text-[11px] text-teal-800 bg-teal-light/40 border border-teal/20 px-2.5 py-1 rounded-control">
                    <span className="font-semibold">Saran sub-kategori:</span>
                    <span>{subKategoriNama}</span>
                  </div>
                )}
              </div>

              {/* Table of selected visits for choosing main visit */}
              <div className="space-y-1.5">
                <label className="block font-semibold text-ink">
                  Kunjungan utama (yang ditagihkan) <span className="text-bad">*</span>
                </label>
                <div className="border border-border rounded-control overflow-hidden">
                  <table className="w-full text-left border-collapse" role="table">
                    <thead>
                      <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase tracking-wider">
                        <th className="py-2.5 px-3 w-10 text-center">Utama</th>
                        <th className="py-2.5 px-3">Tanggal</th>
                        <th className="py-2.5 px-3">Layanan</th>
                        <th className="py-2.5 px-3">SEP</th>
                        <th className="py-2.5 px-3">Tarif (Opsional)</th>
                      </tr>
                    </thead>
                    <tbody>
                      {selectedVisits.map((v) => {
                        const isMain = kunjunganUtamaId === v.id;
                        const isFirst = earliestSelectedVisit?.id === v.id;

                        return (
                          <tr
                            key={v.id}
                            onClick={() => setKunjunganUtamaId(v.id)}
                            className={`border-b border-border/60 transition-colors cursor-pointer ${
                              isMain ? 'bg-[#F0FAF7]' : 'hover:bg-surface/50'
                            }`}
                          >
                            <td className="py-2.5 px-3 text-center" onClick={(e) => e.stopPropagation()}>
                              <input
                                type="radio"
                                name="kunjungan_utama"
                                checked={isMain}
                                onChange={() => setKunjunganUtamaId(v.id)}
                                className="text-teal focus:ring-teal cursor-pointer"
                                aria-label={`Pilih utama ${v.tgl_registrasi || '-'}`}
                              />
                            </td>
                            <td className="py-2.5 px-3 font-medium text-ink">
                              <div className="flex items-center gap-1.5">
                                <span>{formatTanggalWaktu(v.tgl_registrasi, false)}</span>
                                {isFirst && (
                                  <Badge variant="ok" className="text-[10px] px-1.5 py-0">
                                    Pertama
                                  </Badge>
                                )}
                              </div>
                            </td>
                            <td className="py-2.5 px-3 text-ink">
                              {v.jenis_layanan || '—'}
                            </td>
                            <td className="py-2.5 px-3 font-mono text-[11px] text-ink">
                              {v.no_sep || '—'}
                            </td>
                            <td className="py-2.5 px-3 text-ink">
                              {v.tarif ? formatRupiah(v.tarif) : '—'}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>

              {/* Alasan Pemilihan Utama */}
              <div className="space-y-1.5">
                <label htmlFor="alasan-utama" className="block font-semibold text-ink">
                  Alasan memilih kunjungan utama{' '}
                  {isAlasanWajib ? (
                    <span className="text-bad font-bold">*wajib</span>
                  ) : (
                    <span className="text-ink-secondary font-normal">(opsional)</span>
                  )}
                </label>
                <textarea
                  id="alasan-utama"
                  rows={2}
                  value={alasanPemilihanUtama}
                  onChange={(e) => {
                    setAlasanPemilihanUtama(e.target.value);
                    setServerError(null);
                  }}
                  placeholder="Kunjungan tgl 24 ada USG, tarif lebih tinggi dari kunjungan pertama..."
                  className="w-full bg-white border border-border rounded-control p-2.5 text-ink text-xs placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal"
                />
                <p className="text-[11px] text-ink-secondary">
                  {isAlasanWajib
                    ? 'Wajib diisi karena kunjungan utama bukan kunjungan pertama. Tercatat di audit log.'
                    : 'Tercatat di audit log bila diisi.'}
                </p>
              </div>

              {/* Catatan Opsional */}
              <div className="space-y-1">
                <label htmlFor="catatan-kelompok" className="block font-semibold text-ink">
                  Catatan kelompok (opsional)
                </label>
                <input
                  id="catatan-kelompok"
                  type="text"
                  value={catatan}
                  onChange={(e) => setCatatan(e.target.value)}
                  placeholder="Catatan tambahan internal PIC..."
                  className="w-full bg-white border border-border rounded-control px-3 py-2 text-ink text-xs placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal"
                />
              </div>

              {/* Info Konflik Prioritas Banner */}
              <div className="bg-[#FCEBC8] border border-[#E9C77B] text-[#7A4A04] p-3 rounded-card text-xs flex items-start gap-2">
                <Info className="w-4 h-4 shrink-0 mt-0.5 text-[#7A4A04]" />
                <span>
                  Kunjungan lain berkategori prioritas lebih tinggi (mis. Laporan Tindakan) akan
                  ditolak: lengkapi dan ajukan sendiri.
                </span>
              </div>
            </div>
          )}

          {/* ================= STEP 3: KONFIRMASI ================= */}
          {step === 3 && (
            <div className="space-y-4">
              <div className="bg-surface p-4 rounded-card border border-border space-y-2">
                <div className="text-xs text-ink-secondary uppercase tracking-wider font-semibold">
                  Ringkasan Penggabungan Tagihan
                </div>
                <div className="grid grid-cols-2 gap-2 text-xs pt-1">
                  <div>
                    <span className="text-ink-secondary">Kategori Kelompok:</span>{' '}
                    <span className="font-semibold text-ink">
                      {selectedPotensi?.nama || '—'}
                    </span>
                  </div>
                  <div>
                    <span className="text-ink-secondary">Strategi:</span>{' '}
                    <span className="font-mono text-ink">
                      {selectedPotensi?.strategi_gabung || '—'}
                    </span>
                  </div>
                </div>
              </div>

              <div className="space-y-2">
                <div className="font-semibold text-ink">Daftar Anggota Tagihan:</div>
                <div className="border border-border rounded-control overflow-hidden">
                  <table className="w-full text-left border-collapse text-xs" role="table">
                    <thead>
                      <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase">
                        <th className="py-2 px-3">Peran</th>
                        <th className="py-2 px-3">Tanggal</th>
                        <th className="py-2 px-3">Layanan</th>
                        <th className="py-2 px-3">SEP</th>
                        <th className="py-2 px-3">Status Klaim Akhir</th>
                      </tr>
                    </thead>
                    <tbody>
                      {selectedVisits.map((v) => {
                        const isMain = v.id === kunjunganUtamaId;
                        return (
                          <tr key={v.id} className="border-b border-border/60">
                            <td className="py-2 px-3">
                              {isMain ? (
                                <Badge variant="blue">Utama</Badge>
                              ) : (
                                <Badge variant="gray">Digabung</Badge>
                              )}
                            </td>
                            <td className="py-2 px-3 font-medium text-ink">
                              {formatTanggalWaktu(v.tgl_registrasi, false)}
                            </td>
                            <td className="py-2 px-3 text-ink">{v.jenis_layanan || '—'}</td>
                            <td className="py-2 px-3 font-mono text-[11px] text-ink">
                              {v.no_sep || '—'}
                            </td>
                            <td className="py-2 px-3 text-ink">
                              {isMain ? 'Tetap / Layak' : 'Digabung (Terkunci)'}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>

              {alasanPemilihanUtama && (
                <div className="p-3 bg-surface rounded-control border border-border/80 text-xs">
                  <span className="font-semibold text-ink">Alasan pemilihan utama:</span>
                  <p className="text-ink italic mt-0.5">&ldquo;{alasanPemilihanUtama}&rdquo;</p>
                </div>
              )}
            </div>
          )}
        </div>

        {/* Footer Actions */}
        <div className="p-5 border-t border-border bg-white flex items-center justify-between gap-3">
          {step > 1 ? (
            <button
              type="button"
              disabled={isSubmitting}
              onClick={() => {
                setServerError(null);
                setStep((step - 1) as 1 | 2);
              }}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors text-xs"
            >
              <ArrowLeft className="w-3.5 h-3.5" />
              Kembali
            </button>
          ) : (
            <button
              type="button"
              onClick={onClose}
              disabled={isSubmitting}
              className="px-4 py-2 bg-white border border-border hover:bg-surface text-ink font-medium rounded-control transition-colors text-xs"
            >
              Batal
            </button>
          )}

          <div className="flex items-center gap-2">
            {step === 1 && (
              <button
                type="button"
                disabled={selectedVisitIds.length < 2}
                onClick={handleNextToStep2}
                className="px-4 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white font-medium rounded-control shadow-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed text-xs"
              >
                Lanjut ke Kategori ({selectedVisitIds.length})
              </button>
            )}

            {step === 2 && (
              <button
                type="button"
                onClick={handleNextToStep3}
                className="px-4 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white font-medium rounded-control shadow-sm transition-colors text-xs"
              >
                Gabungkan {selectedVisits.length} kunjungan
              </button>
            )}

            {step === 3 && (
              <button
                type="button"
                disabled={isSubmitting}
                onClick={handleConfirmMerge}
                className="inline-flex items-center gap-1.5 px-4 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white font-medium rounded-control shadow-sm transition-colors disabled:opacity-60 disabled:cursor-not-allowed text-xs"
              >
                {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                Konfirmasi penggabungan
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
