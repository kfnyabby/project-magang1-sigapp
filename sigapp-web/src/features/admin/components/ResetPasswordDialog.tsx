import React, { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { X, Loader2, KeyRound } from 'lucide-react';
import { UserAccount } from '@/api/types';
import { adminUsersApi } from '@/api/endpoints';
import { useToast } from '@/components/ui/Toast';
import { ValidationError, ApiError } from '@/api/client';
import { useDialogAccessibility } from '@/lib/useDialogAccessibility';

interface ResetPasswordDialogProps {
  isOpen: boolean;
  onClose: () => void;
  user: UserAccount | null;
  onSuccess?: () => void;
}

const resetPasswordSchema = z
  .object({
    password: z.string().min(6, 'Password minimal 6 karakter'),
    confirmPassword: z.string().min(1, 'Konfirmasi password wajib diisi'),
  })
  .refine((data) => data.password === data.confirmPassword, {
    message: 'Konfirmasi password tidak cocok',
    path: ['confirmPassword'],
  });

type ResetPasswordFormData = z.infer<typeof resetPasswordSchema>;

export const ResetPasswordDialog: React.FC<ResetPasswordDialogProps> = ({
  isOpen,
  onClose,
  user,
  onSuccess,
}) => {
  const { success, error } = useToast();

  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ResetPasswordFormData>({
    resolver: zodResolver(resetPasswordSchema),
    defaultValues: {
      password: '',
      confirmPassword: '',
    },
  });

  useEffect(() => {
    if (isOpen) {
      reset({
        password: '',
        confirmPassword: '',
      });
    }
  }, [isOpen, reset]);

  useDialogAccessibility({ isOpen, onClose });

  if (!isOpen || !user) return null;

  const onSubmit = async (data: ResetPasswordFormData) => {
    try {
      await adminUsersApi.update(user.id, {
        password: data.password,
      });

      success(`Password pengguna ${user.name} berhasil direset.`);

      if (onSuccess) onSuccess();
      onClose();
    } catch (err: unknown) {
      if (err instanceof ValidationError) {
        if (err.errors) {
          Object.entries(err.errors).forEach(([field, msgs]) => {
            if (field === 'password') {
              setError('password', { message: msgs[0] || 'Password tidak valid' });
            }
          });
        }
        error(err.message || 'Validasi password gagal.');
      } else if (err instanceof ApiError) {
        error(err.message || 'Terjadi kesalahan sistem.');
      } else {
        error('Gagal mereset password pengguna.');
      }
    }
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="reset-password-dialog-title"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div className="bg-white rounded-card shadow-lg border border-border w-full max-w-sm overflow-hidden flex flex-col">
        {/* Header */}
        <div className="flex items-center justify-between px-6 py-4 border-b border-border bg-[#F8FAFA]">
          <div className="flex items-center gap-2">
            <div className="p-1.5 rounded-control bg-teal/10 text-teal">
              <KeyRound className="w-4 h-4" />
            </div>
            <div>
              <h2
                id="reset-password-dialog-title"
                className="text-sm font-semibold text-ink"
              >
                Reset Password
              </h2>
              <p className="text-xs text-ink-secondary">
                Pengguna: <span className="font-medium text-ink">{user.name}</span>
              </p>
            </div>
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

        {/* Form Content */}
        <form onSubmit={handleSubmit(onSubmit)} className="p-6 space-y-4">
          <div>
            <label
              htmlFor="reset-password-input"
              className="block text-xs font-medium text-ink mb-1"
            >
              Password Baru <span className="text-bad">*</span>
            </label>
            <input
              id="reset-password-input"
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

          <div>
            <label
              htmlFor="reset-password-confirm"
              className="block text-xs font-medium text-ink mb-1"
            >
              Konfirmasi Password Baru <span className="text-bad">*</span>
            </label>
            <input
              id="reset-password-confirm"
              type="password"
              autoComplete="new-password"
              {...register('confirmPassword')}
              placeholder="Ketik ulang password baru"
              className="w-full px-3 py-2 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal"
            />
            {errors.confirmPassword && (
              <p className="text-[11px] text-bad mt-1">
                {errors.confirmPassword.message}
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
              <span>Simpan Password</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
