import React, { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { X, Loader2 } from 'lucide-react';
import { UserAccount, CreateUserPayload, UpdateUserPayload } from '@/api/types';
import { adminUsersApi } from '@/api/endpoints';
import { useToast } from '@/components/ui/Toast';
import { ValidationError, ApiError } from '@/api/client';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';

interface UserDialogProps {
  isOpen: boolean;
  onClose: () => void;
  userToEdit: UserAccount | null;
  currentUserId?: number;
  onSuccess: () => void;
}

const userFormSchema = z
  .object({
    name: z.string().trim().min(1, 'Nama wajib diisi'),
    username: z.string().trim().optional(),
    password: z.string().optional(),
    no_whatsapp: z.string().optional(),
    role: z.enum(['pic', 'admin_pic'] as const),
  })
  .superRefine((data, ctx) => {
    // If username is provided, must be at least 3 chars
    if (data.username !== undefined && data.username.trim().length < 3) {
      ctx.addIssue({
        code: z.ZodIssueCode.custom,
        message: 'Username minimal 3 karakter',
        path: ['username'],
      });
    }
    // If password is provided, must be at least 6 chars
    if (data.password !== undefined && data.password.length < 6) {
      ctx.addIssue({
        code: z.ZodIssueCode.custom,
        message: 'Password minimal 6 karakter',
        path: ['password'],
      });
    }
  });

type UserFormData = z.infer<typeof userFormSchema>;

export const UserDialog: React.FC<UserDialogProps> = ({
  isOpen,
  onClose,
  userToEdit,
  currentUserId,
  onSuccess,
}) => {
  const { success, error } = useToast();
  const isEdit = !!userToEdit;
  const isSelf = Boolean(userToEdit && currentUserId && userToEdit.id === currentUserId);

  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<UserFormData>({
    resolver: zodResolver(userFormSchema),
    defaultValues: {
      name: '',
      username: '',
      password: '',
      no_whatsapp: '',
      role: 'pic',
    },
  });

  useEffect(() => {
    if (!isOpen) return;

    if (userToEdit) {
      reset({
        name: userToEdit.name || '',
        no_whatsapp: userToEdit.no_whatsapp || '',
        role: userToEdit.role || 'pic',
      });
    } else {
      reset({
        name: '',
        username: '',
        password: '',
        no_whatsapp: '',
        role: 'pic',
      });
    }
  }, [isOpen, userToEdit, reset]);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen) return null;

  const onSubmit = async (data: UserFormData) => {
    try {
      if (isEdit && userToEdit) {
        const updatePayload: UpdateUserPayload = {
          name: data.name.trim(),
          role: isSelf ? userToEdit.role : data.role,
        };
        if (data.no_whatsapp !== undefined) {
          updatePayload.no_whatsapp = data.no_whatsapp.trim() ? data.no_whatsapp.trim() : '';
        }
        await adminUsersApi.update(userToEdit.id, updatePayload);
        success('Data pengguna berhasil diperbarui.');
      } else {
        if (!data.username || !data.password) {
          if (!data.username) setError('username', { message: 'Username wajib diisi' });
          if (!data.password) setError('password', { message: 'Password wajib diisi' });
          return;
        }
        const createPayload: CreateUserPayload = {
          name: data.name.trim(),
          username: data.username.trim(),
          password: data.password,
          role: data.role,
        };
        if (data.no_whatsapp && data.no_whatsapp.trim()) {
          createPayload.no_whatsapp = data.no_whatsapp.trim();
        }
        await adminUsersApi.create(createPayload);
        success('Akun PIC baru berhasil dibuat.');
      }

      onSuccess();
      onClose();
    } catch (err: unknown) {
      if (err instanceof ValidationError) {
        if (err.errors) {
          Object.entries(err.errors).forEach(([field, msgs]) => {
            if (
              field === 'name' ||
              field === 'username' ||
              field === 'password' ||
              field === 'role' ||
              field === 'no_whatsapp'
            ) {
              setError(field as keyof UserFormData, {
                message: msgs[0] || 'Field tidak valid',
              });
            }
          });
        }
        error(err.message || 'Validasi data akun gagal.');
      } else if (err instanceof ApiError) {
        error(err.message || 'Terjadi kesalahan sistem.');
      } else {
        error('Gagal menyimpan data pengguna.');
      }
    }
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="user-dialog-title"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div className="bg-white rounded-card shadow-lg border border-border w-full max-w-md overflow-hidden flex flex-col">
        {/* Header */}
        <div className="flex items-center justify-between px-6 py-4 border-b border-border bg-[#F8FAFA]">
          <div>
            <h2 id="user-dialog-title" className="text-sm font-semibold text-ink">
              {isEdit ? 'Ubah Akun PIC' : 'Tambah Akun PIC'}
            </h2>
            <p className="text-xs text-ink-secondary mt-0.5">
              {isEdit
                ? `Perbarui profil ${userToEdit?.name}`
                : 'Buat akun pengguna PIC baru untuk sistem'}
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
        <form onSubmit={handleSubmit(onSubmit)} className="p-6 space-y-4">
          {/* Self-protection info */}
          {isSelf && (
            <div className="p-2.5 bg-[#DCEBFA] border border-[#BBD8F5] rounded-control text-xs text-[#0B4F8A]">
              Anda sedang mengedit akun sendiri. Peran akun tidak dapat diubah dari sini.
            </div>
          )}

          {/* Nama */}
          <div>
            <label htmlFor="user-name" className="block text-xs font-medium text-ink mb-1">
              Nama Lengkap <span className="text-bad">*</span>
            </label>
            <input
              id="user-name"
              type="text"
              {...register('name')}
              placeholder="Mis. Rima Anggraini"
              className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            />
            {errors.name && (
              <p className="text-[11px] text-bad mt-1">{errors.name.message}</p>
            )}
          </div>

          {/* Username (Hanya saat buat baru) */}
          {!isEdit && (
            <div>
              <label
                htmlFor="user-username"
                className="block text-xs font-medium text-ink mb-1"
              >
                Username Login <span className="text-bad">*</span>
              </label>
              <input
                id="user-username"
                type="text"
                autoComplete="off"
                {...register('username')}
                placeholder="Mis. rima"
                className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
              />
              {errors.username && (
                <p className="text-[11px] text-bad mt-1">{errors.username.message}</p>
              )}
            </div>
          )}

          {/* Password (Hanya saat buat baru) */}
          {!isEdit && (
            <div>
              <label
                htmlFor="user-password"
                className="block text-xs font-medium text-ink mb-1"
              >
                Password <span className="text-bad">*</span>
              </label>
              <input
                id="user-password"
                type="password"
                autoComplete="new-password"
                {...register('password')}
                placeholder="Minimal 6 karakter"
                className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
              />
              {errors.password && (
                <p className="text-[11px] text-bad mt-1">{errors.password.message}</p>
              )}
            </div>
          )}

          {/* No. WhatsApp (opsional) */}
          <div>
            <label
              htmlFor="user-no-whatsapp"
              className="block text-xs font-medium text-ink mb-1"
            >
              No. WhatsApp <span className="text-ink-secondary font-normal">(opsional)</span>
            </label>
            <input
              id="user-no-whatsapp"
              type="text"
              {...register('no_whatsapp')}
              placeholder="Contoh: 0812-3456-7890"
              className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            />
            <p className="text-[11px] text-ink-secondary mt-1">
              Contoh: 0812-3456-7890. Dipakai agar rekan dapat menghubungi PIC lewat tombol nama.
            </p>
            {errors.no_whatsapp && (
              <p className="text-[11px] text-bad mt-1">{errors.no_whatsapp.message}</p>
            )}
          </div>

          {/* Role */}
          <div>
            <label htmlFor="user-role" className="block text-xs font-medium text-ink mb-1">
              Peran Akun <span className="text-bad">*</span>
            </label>
            <select
              id="user-role"
              disabled={isSelf}
              {...register('role')}
              className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal disabled:bg-slate-100 disabled:text-ink-secondary"
            >
              <option value="pic">PIC (Verifikator Klaim)</option>
              <option value="admin_pic">Admin PIC (Akses Penuh Master & Akun)</option>
            </select>
            {errors.role && (
              <p className="text-[11px] text-bad mt-1">{errors.role.message}</p>
            )}
            {isSelf && (
              <p className="text-[11px] text-ink-secondary mt-1">
                Tidak dapat menurunkan atau mengubah peran akun sendiri.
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
              <span>{isEdit ? 'Simpan Perubahan' : 'Buat Akun'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
