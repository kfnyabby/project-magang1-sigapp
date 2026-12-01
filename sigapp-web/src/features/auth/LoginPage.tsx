import React, { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useNavigate, useLocation } from 'react-router-dom';
import { useAuth } from '@/context/AuthContext';
import { ValidationError, TooManyRequestsError, ApiError, NetworkError } from '@/api/client';
import { AlertCircle, Lock, User as UserIcon } from 'lucide-react';

const loginSchema = z.object({
  username: z.string().min(1, 'Username wajib diisi.'),
  password: z.string().min(1, 'Password wajib diisi.'),
});

type LoginFormValues = z.infer<typeof loginSchema>;

export const LoginPage: React.FC = () => {
  const { login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [generalError, setGeneralError] = useState<string | null>(null);

  const from = (location.state as { from?: { pathname: string } })?.from?.pathname || '/';

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: {
      username: '',
      password: '',
    },
  });

  const onSubmit = async (values: LoginFormValues) => {
    setGeneralError(null);
    try {
      await login(values);
      navigate(from, { replace: true });
    } catch (err) {
      if (err instanceof ValidationError) {
        if (err.errors && Object.keys(err.errors).length > 0) {
          if (err.errors.username) {
            setError('username', { message: err.errors.username[0] });
          }
          if (err.errors.password) {
            setError('password', { message: err.errors.password[0] });
          }
        } else {
          setGeneralError(err.message || 'Data yang dimasukkan tidak valid.');
        }
      } else if (err instanceof TooManyRequestsError) {
        setGeneralError('Terlalu banyak percobaan login. Silakan tunggu beberapa saat.');
      } else if (err instanceof ApiError) {
        setGeneralError(err.message || 'Username atau password salah.');
      } else if (err instanceof NetworkError) {
        setGeneralError(err.message || 'Koneksi ke backend gagal. Pastikan server Laravel sedang berjalan.');
      } else {
        setGeneralError('Terjadi kesalahan saat masuk. Silakan coba lagi.');
      }
    }
  };

  return (
    <div
      data-testid="login-page-container"
      className="relative min-h-screen bg-sidebar bg-cover bg-center bg-no-repeat flex flex-col justify-center items-center px-4 py-12"
      style={{ backgroundImage: "url('/gedung-rssg.svg')" }}
    >
      <div
        aria-hidden="true"
        className="absolute inset-0 bg-gradient-to-b from-sidebar/45 via-sidebar/55 to-sidebar/70"
      />

      <div className="relative z-10 w-full max-w-sm bg-white/95 backdrop-blur-sm rounded-card border border-border shadow-lg p-8">
        <div className="text-center mb-6">
          <div className="inline-flex items-center justify-center w-12 h-12 rounded-card bg-sidebar text-white mb-3 shadow-sm">
            <span className="font-bold text-lg tracking-wider">SG</span>
          </div>
          <h1 className="text-xl font-bold text-ink">SIGAPP</h1>
          <p className="text-xs text-ink-secondary mt-1">
            Sistem Garap Potensi Pending · RS Semen Gresik
          </p>
        </div>

        {generalError && (
          <div
            role="alert"
            className="mb-5 flex items-start gap-2.5 p-3 rounded-control bg-badge-bad-bg/60 border border-badge-bad-text/30 text-badge-bad-text text-xs"
          >
            <AlertCircle className="w-4 h-4 flex-shrink-0 mt-0.5" />
            <span className="leading-snug">{generalError}</span>
          </div>
        )}

        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
          <div>
            <label
              htmlFor="username"
              className="block text-xs font-medium text-ink mb-1.5"
            >
              Username
            </label>
            <div className="relative">
              <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-ink-secondary">
                <UserIcon className="w-4 h-4" />
              </div>
              <input
                id="username"
                type="text"
                autoComplete="username"
                placeholder="Masukkan username"
                className="w-full pl-9 pr-3 py-2 text-xs bg-white border border-border rounded-control text-ink placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal focus:border-teal transition-colors"
                {...register('username')}
              />
            </div>
            {errors.username && (
              <p
                role="alert"
                className="mt-1 text-xs text-badge-bad-text font-normal"
              >
                {errors.username.message}
              </p>
            )}
          </div>

          <div>
            <label
              htmlFor="password"
              className="block text-xs font-medium text-ink mb-1.5"
            >
              Password
            </label>
            <div className="relative">
              <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-ink-secondary">
                <Lock className="w-4 h-4" />
              </div>
              <input
                id="password"
                type="password"
                autoComplete="current-password"
                placeholder="Masukkan password"
                className="w-full pl-9 pr-3 py-2 text-xs bg-white border border-border rounded-control text-ink placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal focus:border-teal transition-colors"
                {...register('password')}
              />
            </div>
            {errors.password && (
              <p
                role="alert"
                className="mt-1 text-xs text-badge-bad-text font-normal"
              >
                {errors.password.message}
              </p>
            )}
          </div>

          <button
            type="submit"
            disabled={isSubmitting}
            className="w-full mt-2 py-2.5 px-4 bg-teal hover:bg-teal-hover active:bg-teal text-white rounded-control font-medium text-xs shadow-sm transition-colors focus:outline-none focus:ring-2 focus:ring-teal focus:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed flex items-center justify-center gap-2"
          >
            {isSubmitting ? 'Memproses...' : 'Masuk'}
          </button>
        </form>
      </div>

      <p className="relative z-10 mt-6 text-center text-xs text-white/90 drop-shadow-sm">
        Jaringan Internal RS Semen Gresik
      </p>
    </div>
  );
};
