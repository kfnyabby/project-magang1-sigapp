import React, { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { X, Loader2 } from 'lucide-react';
import { MasterItem } from '@/api/types';
import { adminMasterApi } from '@/api/endpoints';
import { useToast } from '@/components/ui/Toast';
import { ValidationError, ApiError } from '@/api/client';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';

export type MasterResourceSlug =
  | 'jenis-layanan'
  | 'potensi-pending'
  | 'sub-kategori'
  | 'status-kendala'
  | 'status-klaim';

interface MasterItemDialogProps {
  isOpen: boolean;
  onClose: () => void;
  resource: MasterResourceSlug;
  itemToEdit: MasterItem | null;
  potensiList: MasterItem[];
  onSuccess: () => void;
}

const masterFormSchema = z
  .object({
    nama: z.string().trim().min(1, 'Nama wajib diisi'),
    is_kemo: z.boolean().optional(),
    exclude_fragmentasi: z.boolean().optional(),
    prioritas: z.number().int().min(1, 'Prioritas minimal 1').optional(),
    ada_gabung: z.boolean().optional(),
    strategi_gabung: z.string().optional().nullable(),
    butuh_tanggal_rencana: z.boolean().optional(),
    label_tanggal_rencana: z.string().optional().nullable(),
    potensi_pending_id: z.number().int().optional().nullable(),
    warna: z.string().optional().nullable(),
    is_active: z.boolean().optional(),
  })
  .superRefine((data, ctx) => {
    if (data.ada_gabung) {
      if (!data.strategi_gabung || data.strategi_gabung.trim() === '') {
        ctx.addIssue({
          code: z.ZodIssueCode.custom,
          message: 'Strategi gabung wajib diisi bila ada gabung aktif',
          path: ['strategi_gabung'],
        });
      }
    }
  });

type MasterFormData = z.infer<typeof masterFormSchema>;

export const MasterItemDialog: React.FC<MasterItemDialogProps> = ({
  isOpen,
  onClose,
  resource,
  itemToEdit,
  potensiList,
  onSuccess,
}) => {
  const { success, error } = useToast();

  const isEdit = !!itemToEdit;
  const isSystemItem = Boolean(itemToEdit?.is_system);

  const {
    register,
    handleSubmit,
    reset,
    watch,
    setValue,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<MasterFormData>({
    resolver: zodResolver(masterFormSchema),
    defaultValues: {
      nama: '',
      is_kemo: false,
      exclude_fragmentasi: false,
      prioritas: 1,
      ada_gabung: false,
      strategi_gabung: '',
      butuh_tanggal_rencana: false,
      label_tanggal_rencana: '',
      potensi_pending_id: potensiList[0]?.id || undefined,
      warna: '',
      is_active: true,
    },
  });

  const watchAdaGabung = watch('ada_gabung');
  const watchButuhTanggal = watch('butuh_tanggal_rencana');

  useEffect(() => {
    if (!isOpen) {
      return;
    }

    if (itemToEdit) {
      reset({
        nama: itemToEdit.nama || '',
        is_kemo: Boolean(itemToEdit.is_kemo),
        exclude_fragmentasi: Boolean(itemToEdit.exclude_fragmentasi),
        prioritas: itemToEdit.prioritas ?? 1,
        ada_gabung: Boolean(itemToEdit.ada_gabung),
        strategi_gabung: itemToEdit.strategi_gabung || '',
        butuh_tanggal_rencana: Boolean(itemToEdit.butuh_tanggal_rencana),
        label_tanggal_rencana: itemToEdit.label_tanggal_rencana || '',
        potensi_pending_id: itemToEdit.potensi_pending_id ?? (potensiList[0]?.id || undefined),
        warna: itemToEdit.warna || '',
        is_active: itemToEdit.is_active ?? true,
      });
    } else {
      reset({
        nama: '',
        is_kemo: false,
        exclude_fragmentasi: false,
        prioritas: 1,
        ada_gabung: false,
        strategi_gabung: '',
        butuh_tanggal_rencana: false,
        label_tanggal_rencana: '',
        potensi_pending_id: potensiList[0]?.id || undefined,
        warna: '',
        is_active: true,
      });
    }
  }, [isOpen, itemToEdit, potensiList, reset]);

  // When ada_gabung is unticked, clear strategi_gabung
  useEffect(() => {
    if (!watchAdaGabung && resource === 'potensi-pending') {
      setValue('strategi_gabung', '');
    }
  }, [watchAdaGabung, resource, setValue]);

  // When butuh_tanggal_rencana is unticked, clear label_tanggal_rencana
  useEffect(() => {
    if (!watchButuhTanggal && resource === 'potensi-pending') {
      setValue('label_tanggal_rencana', '');
    }
  }, [watchButuhTanggal, resource, setValue]);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen) return null;

  const resourceTitleMap: Record<MasterResourceSlug, string> = {
    'jenis-layanan': 'Jenis Layanan',
    'potensi-pending': 'Potensi Pending',
    'sub-kategori': 'Sub-kategori',
    'status-kendala': 'Status Kendala',
    'status-klaim': 'Status Klaim',
  };

  const onSubmit = async (data: MasterFormData) => {
    try {
      const payload: Record<string, unknown> = {
        nama: data.nama.trim(),
        is_active: data.is_active ?? true,
      };

      if (resource === 'jenis-layanan') {
        payload.is_kemo = Boolean(data.is_kemo);
        payload.exclude_fragmentasi = Boolean(data.exclude_fragmentasi);
      } else if (resource === 'potensi-pending') {
        payload.prioritas = Number(data.prioritas);
        payload.ada_gabung = Boolean(data.ada_gabung);
        payload.strategi_gabung = data.ada_gabung ? data.strategi_gabung : null;
        payload.butuh_tanggal_rencana = Boolean(data.butuh_tanggal_rencana);
        payload.label_tanggal_rencana = data.butuh_tanggal_rencana
          ? data.label_tanggal_rencana?.trim() || null
          : null;
      } else if (resource === 'sub-kategori') {
        if (!data.potensi_pending_id) {
          setError('potensi_pending_id', {
            message: 'Kategori induk wajib dipilih',
          });
          return;
        }
        payload.potensi_pending_id = Number(data.potensi_pending_id);
      } else if (resource === 'status-kendala' || resource === 'status-klaim') {
        payload.warna = data.warna?.trim() || null;
      }

      if (isEdit && itemToEdit) {
        await adminMasterApi.update(resource, itemToEdit.id, payload);
        success(`${resourceTitleMap[resource]} berhasil diperbarui.`);
      } else {
        await adminMasterApi.create(resource, payload);
        success(`${resourceTitleMap[resource]} berhasil ditambahkan.`);
      }

      onSuccess();
      onClose();
    } catch (err: unknown) {
      if (err instanceof ValidationError) {
        if (err.errors) {
          Object.entries(err.errors).forEach(([field, msgs]) => {
            if (field in data) {
              setError(field as keyof MasterFormData, {
                message: msgs[0] || 'Field tidak valid',
              });
            }
          });
        }
        error(err.message || 'Validasi data gagal.');
      } else if (err instanceof ApiError) {
        error(err.message || 'Terjadi kesalahan pada server.');
      } else {
        error('Gagal menyimpan data master.');
      }
    }
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="master-dialog-title"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div className="bg-white rounded-card shadow-lg border border-border w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh]">
        {/* Header */}
        <div className="flex items-center justify-between px-6 py-4 border-b border-border bg-[#F8FAFA]">
          <div>
            <h2 id="master-dialog-title" className="text-sm font-semibold text-ink">
              {isEdit ? 'Ubah' : 'Tambah'} {resourceTitleMap[resource]}
            </h2>
            <p className="text-xs text-ink-secondary mt-0.5">
              {isEdit
                ? 'Perbarui rincian data master'
                : 'Lengkapi formulir untuk menambahkan data baru'}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1 text-ink-secondary hover:text-ink rounded hover:bg-slate-100 transition-colors"
            aria-label="Tutup dialog"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Content Form */}
        <form onSubmit={handleSubmit(onSubmit)} className="p-6 space-y-4 overflow-y-auto flex-1">
          {/* Info locked item */}
          {isSystemItem && (
            <div className="p-3 bg-[#FCEBC8] border border-[#E0CF9D] rounded-control text-xs text-[#7A4A04]">
              <strong>Perhatian:</strong> Item ini adalah item sistem bawaan. Nama tidak dapat diubah
              dan item tidak dapat dinonaktifkan.
            </div>
          )}

          {/* Sub-kategori: Kategori Induk */}
          {resource === 'sub-kategori' && (
            <div>
              <label
                htmlFor="master-potensi-id"
                className="block text-xs font-medium text-ink mb-1"
              >
                Kategori Induk <span className="text-bad">*</span>
              </label>
              <select
                id="master-potensi-id"
                {...register('potensi_pending_id', { valueAsNumber: true })}
                className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
              >
                <option value="">-- Pilih Kategori --</option>
                {potensiList.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.nama}
                  </option>
                ))}
              </select>
              {errors.potensi_pending_id && (
                <p className="text-[11px] text-bad mt-1">
                  {errors.potensi_pending_id.message}
                </p>
              )}
            </div>
          )}

          {/* Nama */}
          <div>
            <label htmlFor="master-nama" className="block text-xs font-medium text-ink mb-1">
              Nama {resourceTitleMap[resource]} <span className="text-bad">*</span>
            </label>
            <input
              id="master-nama"
              type="text"
              disabled={isSystemItem}
              {...register('nama')}
              placeholder={`Masukkan nama ${resourceTitleMap[resource].toLowerCase()}`}
              className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal disabled:bg-slate-100 disabled:text-ink-secondary"
            />
            {errors.nama && (
              <p className="text-[11px] text-bad mt-1">{errors.nama.message}</p>
            )}
          </div>

          {/* Jenis Layanan Extras */}
          {resource === 'jenis-layanan' && (
            <div className="space-y-3 pt-1">
              <label className="flex items-center gap-2 cursor-pointer select-none">
                <input
                  type="checkbox"
                  {...register('is_kemo')}
                  className="rounded border-border text-teal focus:ring-teal"
                />
                <span className="text-xs text-ink font-normal">
                  Layanan Kemoterapi (<code className="text-[11px]">is_kemo</code>)
                </span>
              </label>
              <label className="flex items-center gap-2 cursor-pointer select-none">
                <input
                  type="checkbox"
                  {...register('exclude_fragmentasi')}
                  className="rounded border-border text-teal focus:ring-teal"
                />
                <span className="text-xs text-ink font-normal">
                  Kecualikan dari Rekomendasi Fragmentasi (<code className="text-[11px]">exclude_fragmentasi</code>)
                </span>
              </label>
            </div>
          )}

          {/* Potensi Pending Extras */}
          {resource === 'potensi-pending' && (
            <div className="space-y-3 pt-1">
              <div>
                <label
                  htmlFor="master-prioritas"
                  className="block text-xs font-medium text-ink mb-1"
                >
                  Prioritas (Angka &ge; 1, angka kecil = prioritas tinggi){' '}
                  <span className="text-bad">*</span>
                </label>
                <input
                  id="master-prioritas"
                  type="number"
                  min={1}
                  {...register('prioritas', { valueAsNumber: true })}
                  className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
                />
                {errors.prioritas && (
                  <p className="text-[11px] text-bad mt-1">{errors.prioritas.message}</p>
                )}
              </div>

              <div className="pt-1">
                <label className="flex items-center gap-2 cursor-pointer select-none">
                  <input
                    type="checkbox"
                    {...register('ada_gabung')}
                    className="rounded border-border text-teal focus:ring-teal"
                  />
                  <span className="text-xs font-medium text-ink">
                    Mengizinkan Gabung Tagihan (<code className="text-[11px]">ada_gabung</code>)
                  </span>
                </label>
              </div>

              <div>
                <label
                  htmlFor="master-strategi"
                  className="block text-xs font-medium text-ink mb-1"
                >
                  Strategi Gabung Tagihan{' '}
                  {watchAdaGabung && <span className="text-bad">*</span>}
                </label>
                <select
                  id="master-strategi"
                  disabled={!watchAdaGabung}
                  {...register('strategi_gabung')}
                  className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal disabled:bg-slate-100 disabled:text-ink-secondary"
                >
                  <option value="">-- Pilih Strategi Gabung --</option>
                  <option value="first_or_highest_tarif">
                    first_or_highest_tarif (Pertama atau Bertarif Tertinggi)
                  </option>
                  <option value="highest_tarif">
                    highest_tarif (Bertarif Tertinggi)
                  </option>
                  <option value="latest_tindakan">
                    latest_tindakan (Kunjungan Terakhir / Tindakan)
                  </option>
                </select>
                {errors.strategi_gabung && (
                  <p className="text-[11px] text-bad mt-1">
                    {errors.strategi_gabung.message}
                  </p>
                )}
                {!watchAdaGabung && (
                  <p className="text-[11px] text-ink-secondary mt-1">
                    Nonaktif karena fitur gabung tagihan tidak dicentang.
                  </p>
                )}
              </div>

              {/* Pakai Tanggal Rencana */}
              <div className="pt-2 border-t border-border">
                <label className="flex items-center gap-2 cursor-pointer select-none">
                  <input
                    type="checkbox"
                    {...register('butuh_tanggal_rencana')}
                    className="rounded border-border text-teal focus:ring-teal"
                  />
                  <span className="text-xs font-medium text-ink">
                    Pakai tanggal rencana (<code className="text-[11px]">butuh_tanggal_rencana</code>)
                  </span>
                </label>
              </div>

              {watchButuhTanggal && (
                <div>
                  <label
                    htmlFor="master-label-rencana"
                    className="block text-xs font-medium text-ink mb-1"
                  >
                    Label tanggal rencana
                  </label>
                  <input
                    id="master-label-rencana"
                    type="text"
                    {...register('label_tanggal_rencana')}
                    placeholder="Mis. Tanggal rencana kemoterapi / kontrol"
                    className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
                  />
                  <p className="text-[11px] text-ink-secondary mt-1">
                    Label kolom tanggal yang akan ditampilkan di drawer edit kasus.
                  </p>
                </div>
              )}
            </div>
          )}

          {/* Status Kendala & Status Klaim: Warna */}
          {(resource === 'status-kendala' || resource === 'status-klaim') && (
            <div>
              <label htmlFor="master-warna" className="block text-xs font-medium text-ink mb-1">
                Kode Warna / Label Warna (Opsional)
              </label>
              <input
                id="master-warna"
                type="text"
                {...register('warna')}
                placeholder="Mis. #0F766E atau teal"
                className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
              />
              {errors.warna && (
                <p className="text-[11px] text-bad mt-1">{errors.warna.message}</p>
              )}
            </div>
          )}

          {/* Status Aktif */}
          <div className="pt-2 border-t border-border">
            <label className="flex items-center gap-2 cursor-pointer select-none">
              <input
                type="checkbox"
                disabled={isSystemItem}
                {...register('is_active')}
                className="rounded border-border text-teal focus:ring-teal disabled:opacity-50"
              />
              <span className="text-xs text-ink font-normal">
                Status Aktif (dapat digunakan di aplikasi)
              </span>
            </label>
            {isSystemItem && (
              <p className="text-[11px] text-ink-secondary mt-1 ml-5">
                Item sistem tidak dapat dinonaktifkan.
              </p>
            )}
          </div>

          {/* Footer Buttons */}
          <div className="flex items-center justify-end gap-2 pt-4 border-t border-border mt-4">
            <button
              type="button"
              onClick={onClose}
              disabled={isSubmitting}
              className="px-3.5 py-2 text-xs font-medium text-ink-secondary bg-white border border-border rounded-control hover:bg-slate-50 transition-colors"
            >
              Batal
            </button>
            <button
              type="submit"
              disabled={isSubmitting}
              className="flex items-center gap-1.5 px-4 py-2 text-xs font-medium text-white bg-teal hover:bg-teal/90 rounded-control shadow-sm transition-colors disabled:opacity-50"
            >
              {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
              <span>{isEdit ? 'Simpan Perubahan' : 'Tambah'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
