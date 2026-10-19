import React, { useState, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { importApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import {
  ImportPreviewResponse,
  ImportConfirmResponse,
} from '@/api/types';
import { Badge } from '@/components/ui/Badge';
import { useToast } from '@/components/ui/Toast';
import { formatTanggalWaktu, formatAngka } from '@/lib/format';
import {
  UploadCloud,
  FileSpreadsheet,
  AlertCircle,
  CheckCircle2,
  Clock,
  ArrowRight,
  RefreshCw,
  RotateCcw,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { GoneError, ForbiddenError, ValidationError } from '@/api/client';

type ImportStep = 1 | 2 | 3;

export const ImportPage: React.FC = () => {
  const navigate = useNavigate();
  const toast = useToast();
  const queryClient = useQueryClient();
  const fileInputRef = useRef<HTMLInputElement>(null);

  const [step, setStep] = useState<ImportStep>(1);
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [dragOver, setDragOver] = useState<boolean>(false);
  const [clientError, setClientError] = useState<string | null>(null);
  const [kolomHilang, setKolomHilang] = useState<string[]>([]);

  // Preview & Confirm state
  const [previewData, setPreviewData] = useState<ImportPreviewResponse | null>(null);
  const [confirmResult, setConfirmResult] = useState<ImportConfirmResponse | null>(null);

  // Import History Query
  const { data: history = [], isLoading: isLoadingHistory } = useQuery({
    queryKey: queryKeys.imports.history,
    queryFn: importApi.history,
  });

  // Mutation: Upload & Preview
  const previewMutation = useMutation({
    mutationFn: (file: File) => importApi.preview(file),
    onSuccess: (data) => {
      setPreviewData(data);
      setStep(2);
      setClientError(null);
      setKolomHilang([]);
    },
    onError: (err: unknown) => {
      if (err instanceof ValidationError) {
        // Backend returns error message and optionally missing columns
        const errPayload = err.errors as Record<string, string[]>;
        const rawMsg = err.message || 'File tidak valid.';
        if (rawMsg.includes('Kolom file tidak sesuai:')) {
          const cols = rawMsg
            .replace('Kolom file tidak sesuai:', '')
            .split(',')
            .map((c) => c.trim())
            .filter(Boolean);
          setKolomHilang(cols);
          setClientError('File ini bukan Data Pasien NUHA yang valid.');
        } else if (errPayload && errPayload.file) {
          setClientError(errPayload.file[0]);
        } else {
          setClientError(rawMsg);
        }
      } else {
        setClientError('Terjadi kesalahan saat memproses file import.');
      }
    },
  });

  // Mutation: Confirm
  const confirmMutation = useMutation({
    mutationFn: (token: string) => importApi.confirm(token),
    onSuccess: (result) => {
      setConfirmResult(result);
      setStep(3);
      queryClient.invalidateQueries({ queryKey: queryKeys.imports.history });
      queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
      toast.success(
        `${result.baris_diimport} baris baru berhasil diimport ke sistem.`,
        'Import Berhasil'
      );
    },
    onError: (err: unknown) => {
      if (err instanceof GoneError) {
        toast.error(
          'Pratinjau import telah kedaluwarsa. Silakan upload ulang file.',
          'Pratinjau Kedaluwarsa'
        );
        handleReset();
      } else if (err instanceof ForbiddenError) {
        toast.error('Pratinjau ini milik pengguna lain.', 'Akses Ditolak');
      } else if (err instanceof ValidationError) {
        toast.error(err.message, 'Validasi Gagal');
      } else {
        toast.error('Gagal mengonfirmasi import data.', 'Kesalahan');
      }
    },
  });

  const validateAndUpload = (file: File) => {
    setClientError(null);
    setKolomHilang([]);

    // Validasi ekstensi
    const validExts = ['.xlsx', '.xls', '.csv'];
    const fileName = file.name.toLowerCase();
    const isValidExt = validExts.some((ext) => fileName.endsWith(ext));

    if (!isValidExt) {
      setClientError('Format file harus berupa .xlsx, .xls, atau .csv.');
      return;
    }

    // Validasi ukuran: maks 10 MB (10 * 1024 * 1024 byte)
    if (file.size > 10 * 1024 * 1024) {
      setClientError('Ukuran file melebihi batas maksimal 10 MB.');
      return;
    }

    setSelectedFile(file);
    previewMutation.mutate(file);
  };

  const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    if (e.target.files && e.target.files[0]) {
      validateAndUpload(e.target.files[0]);
    }
  };

  const handleDrop = (e: React.DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    setDragOver(false);
    if (e.dataTransfer.files && e.dataTransfer.files[0]) {
      validateAndUpload(e.dataTransfer.files[0]);
    }
  };

  const handleReset = () => {
    setStep(1);
    setSelectedFile(null);
    setPreviewData(null);
    setConfirmResult(null);
    setClientError(null);
    setKolomHilang([]);
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  };

  const handleConfirm = () => {
    if (previewData?.preview_token) {
      confirmMutation.mutate(previewData.preview_token);
    }
  };

  return (
    <div className="p-8 space-y-6 max-w-6xl">
      {/* Title */}
      <div>
        <h1 className="text-xl font-bold text-ink">Import NUHA</h1>
        <p className="text-xs text-ink-secondary mt-0.5">
          Unggah file export kunjungan SIMRS untuk memperbarui data potensi pending rawat jalan.
        </p>
      </div>

      {/* Step Indicators persis seperti mockup 4 */}
      <div className="grid grid-cols-3 gap-2 bg-surface-tableHeader p-1.5 rounded-control border border-border select-none text-xs font-medium">
        <div
          className={cn(
            'flex items-center justify-center py-2 px-3 rounded-control transition-colors',
            step === 1 && 'bg-teal text-white shadow-sm',
            step > 1 && 'bg-[#DCF3E8] text-[#0B5A3A]'
          )}
        >
          1 · Unggah file {step > 1 && '✓'}
        </div>
        <div
          className={cn(
            'flex items-center justify-center py-2 px-3 rounded-control transition-colors',
            step === 2 && 'bg-teal text-white shadow-sm',
            step < 2 && 'text-ink-secondary',
            step > 2 && 'bg-[#DCF3E8] text-[#0B5A3A]'
          )}
        >
          2 · Pratinjau {step > 2 && '✓'}
        </div>
        <div
          className={cn(
            'flex items-center justify-center py-2 px-3 rounded-control transition-colors',
            step === 3 && 'bg-teal text-white shadow-sm',
            step < 3 && 'text-ink-secondary'
          )}
        >
          3 · Selesai
        </div>
      </div>

      {/* Error Alert Box */}
      {clientError && (
        <div
          role="alert"
          className="p-4 rounded-card bg-badge-bad-bg/60 border border-badge-bad-text/30 text-badge-bad-text text-xs space-y-1.5"
        >
          <div className="flex items-center gap-2 font-semibold">
            <AlertCircle className="w-4 h-4 flex-shrink-0" />
            <span>{clientError}</span>
          </div>
          {kolomHilang.length > 0 && (
            <div className="pl-6 text-[11px] text-ink-secondary space-y-0.5">
              <p>Kolom wajib yang tidak ditemukan dalam file:</p>
              <div className="flex flex-wrap gap-1 mt-1">
                {kolomHilang.map((col, idx) => (
                  <span
                    key={idx}
                    className="px-2 py-0.5 bg-white border border-border rounded text-ink font-mono text-[11px]"
                  >
                    {col}
                  </span>
                ))}
              </div>
            </div>
          )}
        </div>
      )}

      {/* LANGKAH 1: Unggah File */}
      {step === 1 && (
        <div className="bg-white rounded-card border border-border p-8 shadow-sm">
          <input
            type="file"
            ref={fileInputRef}
            onChange={handleFileChange}
            accept=".xlsx,.xls,.csv"
            className="hidden"
            id="file-upload"
          />

          <div
            onDragOver={(e) => {
              e.preventDefault();
              setDragOver(true);
            }}
            onDragLeave={() => setDragOver(false)}
            onDrop={handleDrop}
            onClick={() => fileInputRef.current?.click()}
            className={cn(
              'border-2 border-dashed rounded-card p-10 flex flex-col items-center justify-center cursor-pointer transition-colors text-center',
              dragOver
                ? 'border-teal bg-teal/5'
                : 'border-border hover:border-teal/60 hover:bg-surface/50',
              previewMutation.isPending && 'pointer-events-none opacity-60'
            )}
          >
            {previewMutation.isPending ? (
              <div className="flex flex-col items-center gap-3">
                <RefreshCw className="w-10 h-10 text-teal animate-spin" />
                <p className="text-sm font-semibold text-ink">
                  Menganalisis data file...
                </p>
                <p className="text-xs text-ink-secondary">
                  Memeriksa duplikasi, klasifikasi SEP, dan memetakan poliklinik.
                </p>
              </div>
            ) : (
              <>
                <div className="w-14 h-14 rounded-full bg-surface-tableHeader text-teal flex items-center justify-center mb-3">
                  <UploadCloud className="w-8 h-8" />
                </div>
                <p className="text-sm font-semibold text-ink">
                  Tarik dan lepas file di sini atau klik untuk memilih file
                </p>
                <p className="text-xs text-ink-secondary mt-1">
                  Mendukung format .xlsx, .xls, .csv hingga maksimal 10 MB
                </p>
              </>
            )}
          </div>
        </div>
      )}

      {/* LANGKAH 2: Pratinjau (Persis Mockup 4) */}
      {step === 2 && previewData && (
        <div className="space-y-4">
          {/* File bar */}
          <div className="bg-white rounded-card border border-border px-5 py-3 flex items-center justify-between shadow-sm text-xs">
            <div className="flex items-center gap-2 font-medium text-ink">
              <FileSpreadsheet className="w-4 h-4 text-teal" />
              <span className="font-semibold">{selectedFile?.name || 'File Data Pasien'}</span>
              <span className="text-ink-secondary">·</span>
              <span className="text-ink-secondary">
                {formatAngka(previewData.total_baris)} baris terbaca
              </span>
            </div>
            <button
              type="button"
              onClick={handleReset}
              className="text-teal hover:text-teal-hover font-semibold hover:underline"
            >
              Ganti file
            </button>
          </div>

          {/* 5 Kartu Angka Metrik persis mockup 4 */}
          <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(previewData.baris_baru)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">Baris baru</div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(previewData.baris_sudah_ada)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">
                Sudah ada (dilewati)
              </div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(previewData.duplikat_dalam_file)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">
                ID dobel dalam file
              </div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(previewData.baris_error)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">Baris error</div>
            </div>

            <div className="bg-white rounded-card border border-border p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {formatAngka(previewData.baris_bukan_bpjs)}
              </div>
              <div className="text-xs text-ink-secondary mt-1">Bukan BPJS</div>
            </div>
          </div>

          {/* Klasifikasi SEP & Jenis Layanan Baru */}
          <div className="bg-white rounded-card border border-border p-5 shadow-sm space-y-3.5 text-xs">
            {/* Rincian SEP */}
            <div className="flex flex-wrap items-center gap-2">
              <span className="font-semibold text-ink">Klasifikasi SEP:</span>
              <Badge variant="ok">Valid {formatAngka(previewData.sep.valid)}</Badge>
              <Badge variant="inap">
                Rawat inap {formatAngka(previewData.sep.rawat_inap)}
              </Badge>
              <Badge variant="bad">
                Tidak valid {formatAngka(previewData.sep.tidak_valid)}
              </Badge>
              <span className="text-ink-secondary mx-1">·</span>
              <Badge variant="blue">
                SEP bersama: {formatAngka(previewData.sep_bersama.jumlah_sep)} SEP (
                {formatAngka(previewData.sep_bersama.jumlah_kunjungan)} kunjungan)
              </Badge>
            </div>

            {/* Jenis Layanan Baru */}
            <div>
              <div className="font-semibold text-ink mb-1.5">
                Jenis layanan baru yang akan dibuat ({previewData.jenis_layanan_baru.length})
              </div>
              {previewData.jenis_layanan_baru.length > 0 ? (
                <div className="flex flex-wrap items-center gap-1.5">
                  {previewData.jenis_layanan_baru.slice(0, 6).map((poli, idx) => (
                    <span
                      key={idx}
                      className="px-2.5 py-0.5 rounded-full text-xs font-medium bg-surface border border-border text-ink"
                    >
                      {poli}
                    </span>
                  ))}
                  {previewData.jenis_layanan_baru.length > 6 && (
                    <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-surface text-ink-secondary">
                      +{previewData.jenis_layanan_baru.length - 6} lainnya
                    </span>
                  )}
                </div>
              ) : (
                <span className="text-xs text-ink-secondary italic">
                  Tidak ada jenis layanan baru yang perlu ditambahkan.
                </span>
              )}
            </div>
          </div>

          {/* Contoh Baris Table */}
          <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden">
            <div className="px-5 py-3 border-b border-border text-xs font-semibold text-ink">
              Contoh Data Kunjungan (10 Baris Pertama)
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse text-xs">
                <thead>
                  <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase">
                    <th className="py-2.5 px-4">ID SIMRS</th>
                    <th className="py-2.5 px-4">TANGGAL</th>
                    <th className="py-2.5 px-4">NO. RM</th>
                    <th className="py-2.5 px-4">JENIS LAYANAN</th>
                    <th className="py-2.5 px-4">SEP</th>
                  </tr>
                </thead>
                <tbody>
                  {previewData.contoh_baris.map((row, idx) => {
                    let badgeVar: 'ok' | 'inap' | 'bad' = 'bad';
                    let badgeTxt = 'Tidak valid';
                    if (row.sep_jenis === 'valid') {
                      badgeVar = 'ok';
                      badgeTxt = 'Valid';
                    } else if (row.sep_jenis === 'rawat_inap') {
                      badgeVar = 'inap';
                      badgeTxt = 'Rawat inap';
                    }

                    return (
                      <tr key={idx} className="border-b border-border/50 hover:bg-surface/40">
                        <td className="py-2.5 px-4 font-mono">{row.id_kunjungan_simrs}</td>
                        <td className="py-2.5 px-4">{row.tgl_registrasi}</td>
                        <td className="py-2.5 px-4 font-mono">{row.no_rm}</td>
                        <td className="py-2.5 px-4">{row.jenis_layanan}</td>
                        <td className="py-2.5 px-4">
                          <Badge variant={badgeVar}>{badgeTxt}</Badge>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>

          {/* Bottom Bar persis mockup 4 */}
          <div className="flex flex-wrap items-center justify-between gap-4 pt-2">
            <p className="text-xs text-ink-secondary">
              Pratinjau berlaku 60 menit dan hanya dapat dikonfirmasi oleh Anda.
            </p>

            <div className="flex items-center gap-2.5">
              <button
                type="button"
                onClick={handleReset}
                className="px-4 py-2 bg-white border border-border hover:bg-surface text-ink text-xs font-medium rounded-control shadow-sm transition-colors"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={handleConfirm}
                disabled={previewData.baris_baru === 0 || confirmMutation.isPending}
                className="px-5 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white text-xs font-semibold rounded-control shadow-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1.5"
              >
                {confirmMutation.isPending && (
                  <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                )}
                Konfirmasi import
              </button>
            </div>
          </div>
        </div>
      )}

      {/* LANGKAH 3: Selesai */}
      {step === 3 && confirmResult && (
        <div className="bg-white rounded-card border border-border p-8 shadow-sm text-center max-w-md mx-auto space-y-5">
          <div className="w-16 h-16 rounded-full bg-[#DCF3E8] text-[#0B5A3A] flex items-center justify-center mx-auto">
            <CheckCircle2 className="w-10 h-10" />
          </div>

          <div>
            <h2 className="text-lg font-bold text-ink">Import Berhasil Diselesaikan</h2>
            <p className="text-xs text-ink-secondary mt-1">
              Data kunjungan dari SIMRS NUHA telah berhasil disimpan ke database.
            </p>
          </div>

          <div className="bg-surface rounded-control p-4 border border-border text-xs space-y-2 text-left">
            <div className="flex justify-between">
              <span className="text-ink-secondary">Baris baru diimport:</span>
              <span className="font-semibold text-ink">
                {formatAngka(confirmResult.baris_diimport)} baris
              </span>
            </div>
            <div className="flex justify-between">
              <span className="text-ink-secondary">Sudah ada (dilewati):</span>
              <span className="font-semibold text-ink">
                {formatAngka(confirmResult.baris_dilewati)} baris
              </span>
            </div>
            <div className="flex justify-between border-t border-border pt-2">
              <span className="text-ink-secondary">Total baris diproses:</span>
              <span className="font-semibold text-ink">
                {formatAngka(confirmResult.total_baris)} baris
              </span>
            </div>
          </div>

          <div className="flex items-center justify-center gap-3 pt-2">
            <button
              type="button"
              onClick={handleReset}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-border hover:bg-surface text-ink text-xs font-medium rounded-control shadow-sm"
            >
              <RotateCcw className="w-3.5 h-3.5" />
              Import File Lain
            </button>
            <button
              type="button"
              onClick={() => navigate('/kasus')}
              className="inline-flex items-center gap-1.5 px-4 py-2 bg-teal hover:bg-teal-hover active:bg-teal text-white text-xs font-semibold rounded-control shadow-sm"
            >
              Lihat Tabel Kasus
              <ArrowRight className="w-3.5 h-3.5" />
            </button>
          </div>
        </div>
      )}

      {/* PANEL RIWAYAT IMPORT (GET /imports) */}
      <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden mt-8">
        <div className="px-5 py-3.5 border-b border-border flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Clock className="w-4 h-4 text-teal" />
            <span className="text-xs font-semibold text-ink">
              Riwayat Batch Import Terakhir
            </span>
          </div>
        </div>

        {isLoadingHistory ? (
          <div className="p-4 text-xs text-ink-secondary animate-pulse">
            Memuat riwayat import...
          </div>
        ) : history.length > 0 ? (
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse text-xs">
              <thead>
                <tr className="bg-surface-tableHeader border-b border-border text-[11px] font-semibold text-ink-secondary uppercase">
                  <th className="py-2.5 px-4">NAMA FILE</th>
                  <th className="py-2.5 px-4">BARIS BARU</th>
                  <th className="py-2.5 px-4">DILEWATI</th>
                  <th className="py-2.5 px-4">DIIMPORT OLEH</th>
                  <th className="py-2.5 px-4">TANGGAL</th>
                </tr>
              </thead>
              <tbody>
                {history.slice(0, 5).map((batch) => (
                  <tr key={batch.id} className="border-b border-border/50 hover:bg-surface/30">
                    <td className="py-2.5 px-4 font-medium text-ink">
                      {batch.nama_file}
                    </td>
                    <td className="py-2.5 px-4 font-semibold text-teal">
                      +{formatAngka(batch.jumlah_baru)}
                    </td>
                    <td className="py-2.5 px-4 text-ink-secondary">
                      {formatAngka(batch.jumlah_dilewati)}
                    </td>
                    <td className="py-2.5 px-4">{batch.diimport_oleh || '—'}</td>
                    <td className="py-2.5 px-4 text-ink-secondary">
                      {formatTanggalWaktu(batch.created_at)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="p-6 text-center text-xs text-ink-secondary">
            Belum ada riwayat batch import yang tersimpan.
          </div>
        )}
      </div>
    </div>
  );
};
