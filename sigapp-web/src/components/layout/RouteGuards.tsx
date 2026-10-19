import React from 'react';
import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '@/context/AuthContext';
import { getToken } from '@/lib/auth';
import { ForbiddenPage } from '@/features/misc/ForbiddenPage';

export const PrivateRoute: React.FC = () => {
  const { token, isLoading } = useAuth();
  const location = useLocation();

  const hasToken = token || getToken();

  if (isLoading) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-surface">
        <div className="flex flex-col items-center gap-2">
          <div className="w-6 h-6 border-2 border-teal border-t-transparent rounded-full animate-spin" />
          <span className="text-xs text-ink-secondary">Memuat...</span>
        </div>
      </div>
    );
  }

  if (!hasToken) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  return <Outlet />;
};

export const AdminRoute: React.FC = () => {
  const { user, isLoading } = useAuth();

  if (isLoading) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-surface">
        <div className="flex flex-col items-center gap-2">
          <div className="w-6 h-6 border-2 border-teal border-t-transparent rounded-full animate-spin" />
          <span className="text-xs text-ink-secondary">Memeriksa hak akses...</span>
        </div>
      </div>
    );
  }

  if (user?.role !== 'admin_pic') {
    return <ForbiddenPage />;
  }

  return <Outlet />;
};
