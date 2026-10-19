import React from 'react';
import { Link } from 'react-router-dom';
import { ShieldAlert, ArrowLeft } from 'lucide-react';

export const ForbiddenPage: React.FC = () => {
  return (
    <div className="min-h-[70vh] flex flex-col items-center justify-center p-6 text-center">
      <div className="w-14 h-14 rounded-full bg-badge-bad-bg flex items-center justify-center text-badge-bad-text mb-4">
        <ShieldAlert className="w-8 h-8" />
      </div>
      <h1 className="text-xl font-bold text-ink">Tidak Punya Akses</h1>
      <p className="text-xs text-ink-secondary mt-1.5 max-w-sm">
        Halaman ini hanya dapat diakses oleh peran Admin PIC. Hubungi administrator bila Anda memerlukan akses ke halaman ini.
      </p>
      <Link
        to="/"
        className="mt-5 inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-border hover:bg-surface text-ink rounded-control text-xs font-medium shadow-sm transition-colors"
      >
        <ArrowLeft className="w-4 h-4" />
        Kembali ke Tabel Kasus
      </Link>
    </div>
  );
};
