import React, { Suspense, lazy } from 'react';
import { Routes, Route, Navigate } from 'react-router-dom';
import { AppLayout } from '@/components/layout/AppLayout';
import { PrivateRoute, AdminRoute } from '@/components/layout/RouteGuards';

const LoginPage = lazy(() =>
  import('@/features/auth/LoginPage').then((m) => ({ default: m.LoginPage }))
);
const TabelKasusPage = lazy(() =>
  import('@/features/kunjungan/TabelKasusPage').then((m) => ({
    default: m.TabelKasusPage,
  }))
);
const ImportPage = lazy(() =>
  import('@/features/imports/ImportPage').then((m) => ({ default: m.ImportPage }))
);
const SaranFragmentasiPage = lazy(() =>
  import('@/features/fragmentasi/SaranFragmentasiPage').then((m) => ({
    default: m.SaranFragmentasiPage,
  }))
);
const DashboardPage = lazy(() =>
  import('@/features/dashboard/DashboardPage').then((m) => ({
    default: m.DashboardPage,
  }))
);
const PemberitahuanPage = lazy(() =>
  import('@/features/pemberitahuan/PemberitahuanPage').then((m) => ({
    default: m.PemberitahuanPage,
  }))
);
const MasterDataPage = lazy(() =>
  import('@/features/admin/MasterDataPage').then((m) => ({
    default: m.MasterDataPage,
  }))
);
const UsersPage = lazy(() =>
  import('@/features/admin/UsersPage').then((m) => ({ default: m.UsersPage }))
);
const AuditLogPage = lazy(() =>
  import('@/features/admin/AuditLogPage').then((m) => ({
    default: m.AuditLogPage,
  }))
);
const NotFoundPage = lazy(() =>
  import('@/features/misc/NotFoundPage').then((m) => ({
    default: m.NotFoundPage,
  }))
);

const PageLoadingFallback: React.FC = () => (
  <div className="min-h-[50vh] flex flex-col items-center justify-center gap-2 p-8">
    <div className="w-6 h-6 border-2 border-teal border-t-transparent rounded-full animate-spin" />
    <span className="text-xs text-ink-secondary font-medium">
      Memuat halaman...
    </span>
  </div>
);

export const AppRoutes: React.FC = () => {
  return (
    <Suspense fallback={<PageLoadingFallback />}>
      <Routes>
        {/* Public Route */}
        <Route path="/login" element={<LoginPage />} />

        {/* Protected Routes */}
        <Route element={<PrivateRoute />}>
          <Route element={<AppLayout />}>
            <Route path="/" element={<TabelKasusPage />} />
            <Route path="/kasus" element={<TabelKasusPage />} />
            <Route path="/kunjungan" element={<Navigate to="/kasus" replace />} />
            <Route path="/import" element={<ImportPage />} />
            <Route path="/imports" element={<ImportPage />} />
            <Route path="/saran-fragmentasi" element={<SaranFragmentasiPage />} />
            <Route path="/dashboard" element={<DashboardPage />} />
            <Route path="/pemberitahuan" element={<PemberitahuanPage />} />

            {/* Admin Protected Routes */}
            <Route element={<AdminRoute />}>
              <Route path="/admin/master-data" element={<MasterDataPage />} />
              <Route path="/admin/master" element={<MasterDataPage />} />
              <Route path="/admin/users" element={<UsersPage />} />
              <Route path="/admin/audit-log" element={<AuditLogPage />} />
              <Route path="/admin/audit" element={<AuditLogPage />} />
            </Route>
          </Route>
        </Route>

        {/* Fallback */}
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </Suspense>
  );
};
