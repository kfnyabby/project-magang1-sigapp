import React from 'react';
import { NavLink, Outlet, useNavigate, useLocation } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useAuth } from '@/context/AuthContext';
import { cn } from '@/lib/utils';
import { useToast } from '@/components/ui/Toast';
import { ErrorBoundary } from './ErrorBoundary';
import { NetworkStatusBanner } from './NetworkStatusBanner';
import { pemberitahuanApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';

interface NavItemConfig {
  label: string;
  to: string;
}

const mainNavItems: NavItemConfig[] = [
  { label: 'Tabel Kasus', to: '/' },
  { label: 'Pemberitahuan', to: '/pemberitahuan' },
  { label: 'Import NUHA', to: '/imports' },
  { label: 'Saran Fragmentasi', to: '/saran-fragmentasi' },
  { label: 'Dashboard', to: '/dashboard' },
];

const adminNavItems: NavItemConfig[] = [
  { label: 'Master Data', to: '/admin/master-data' },
  { label: 'Akun PIC', to: '/admin/users' },
  { label: 'Audit Log', to: '/admin/audit-log' },
];

export const AppLayout: React.FC = () => {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const toast = useToast();

  const handleLogout = async () => {
    try {
      await logout();
      toast.info('Anda telah keluar dari aplikasi.');
      navigate('/login', { replace: true });
    } catch {
      navigate('/login', { replace: true });
    }
  };

  const roleLabel = user?.role === 'admin_pic' ? 'Admin PIC' : 'PIC';

  const { data: ringkasanData } = useQuery({
    queryKey: queryKeys.pemberitahuan.ringkasan(),
    queryFn: () => pemberitahuanApi.ringkasan(),
    refetchInterval: 60_000,
    enabled: !!user,
  });
  const jumlahBaru = ringkasanData?.jumlah_baru ?? 0;

  return (
    <div className="flex min-h-screen bg-surface">
      {/* Sidebar — fixed, tidak ikut scroll */}
      <aside
        className="fixed top-0 left-0 w-56 h-screen bg-sidebar text-[#D5DDDB] flex flex-col flex-shrink-0 select-none border-r border-[#13393A] overflow-y-auto z-30"
        aria-label="Navigasi Utama"
      >
        {/* Header Logo */}
        <div className="px-5 pt-6 pb-5 flex items-center gap-3">
          <img
            src="/logo-rssg.webp"
            alt="Logo RS Semen Gresik"
            className="w-9 h-9 object-contain flex-shrink-0"
          />
          <div className="min-w-0">
            <h1 className="text-white font-bold text-base tracking-wide leading-none">
              SIGAPP
            </h1>
            <p className="text-[#8FA5A4] text-xs mt-1.5 font-normal truncate">
              RS Semen Gresik
            </p>
          </div>
        </div>

        {/* Menu Items */}
        <nav className="flex-1 px-3 space-y-1">
          {mainNavItems.map((item) => {
            const isItemActive =
              item.to === '/'
                ? location.pathname === '/' || location.pathname === '/kasus'
                : item.to === '/imports'
                ? location.pathname === '/import' || location.pathname === '/imports'
                : location.pathname === item.to;

            return (
              <NavLink
                key={item.to}
                to={item.to}
                className={cn(
                  'flex items-center justify-between px-3.5 py-2 rounded-control text-xs font-medium transition-colors',
                  isItemActive
                    ? 'bg-teal text-white shadow-sm'
                    : 'text-[#D5DDDB] hover:bg-sidebar-hover hover:text-white'
                )}
              >
                <span>{item.label}</span>
                {item.to === '/pemberitahuan' && jumlahBaru > 0 && (
                  <span
                    data-testid="pemberitahuan-badge"
                    className="ml-auto inline-flex items-center justify-center px-1.5 py-0.5 min-w-[18px] text-[10px] font-bold rounded-full bg-[#FCEBC8] text-[#7A4A04]"
                  >
                    {jumlahBaru}
                  </span>
                )}
              </NavLink>
            );
          })}

          {/* Admin Group - Hanya untuk role admin_pic */}
          {user?.role === 'admin_pic' && (
            <div className="pt-4" data-testid="admin-nav-group">
              <div className="px-3.5 pb-1.5 text-[10px] font-semibold text-[#8FA5A4] tracking-wider uppercase">
                ADMIN
              </div>
              <div className="space-y-1">
                {adminNavItems.map((item) => {
                  const isItemActive =
                    item.to === '/admin/master-data'
                      ? location.pathname === '/admin/master-data' || location.pathname === '/admin/master'
                      : item.to === '/admin/audit-log'
                      ? location.pathname === '/admin/audit-log' || location.pathname === '/admin/audit'
                      : location.pathname === item.to;

                  return (
                    <NavLink
                      key={item.to}
                      to={item.to}
                      className={cn(
                        'block px-3.5 py-2 rounded-control text-xs font-medium transition-colors',
                        isItemActive
                          ? 'bg-teal text-white shadow-sm'
                          : 'text-[#D5DDDB] hover:bg-sidebar-hover hover:text-white'
                      )}
                    >
                      {item.label}
                    </NavLink>
                  );
                })}
              </div>
            </div>
          )}
        </nav>

        {/* Bottom User Card */}
        <div className="p-4 border-t border-[#13393A] mt-auto">
          <div className="text-white font-semibold text-xs truncate">
            {user?.name || 'Pengguna'}
          </div>
          <div className="text-[#8FA5A4] text-xs mt-0.5 flex items-center gap-1.5">
            <span>{roleLabel}</span>
            <span>·</span>
            <button
              type="button"
              onClick={handleLogout}
              className="text-[#8FA5A4] hover:text-white transition-colors underline-offset-2 hover:underline focus:outline-none focus:text-white"
            >
              Keluar
            </button>
          </div>
        </div>
      </aside>

      {/* Main Content Area — scroll independen */}
      <main className="ml-56 flex-1 min-h-screen overflow-y-auto bg-surface flex flex-col">
        <NetworkStatusBanner />
        <div className="flex-1">
          <ErrorBoundary>
            <Outlet />
          </ErrorBoundary>
        </div>
      </main>
    </div>
  );
};
