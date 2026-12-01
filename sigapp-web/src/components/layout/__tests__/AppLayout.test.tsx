import { describe, it, expect } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AppLayout } from '../AppLayout';
import { AuthProvider } from '@/context/AuthContext';
import { ToastProvider } from '@/components/ui/Toast';
import { setToken, setStoredUser, getToken } from '@/lib/auth';

const renderLayout = (user: { id: number; name: string; role: 'pic' | 'admin_pic' }) => {
  setToken('token-uji');
  setStoredUser(user);

  const queryClient = new QueryClient({
    defaultOptions: {
      queries: {
        retry: false,
        staleTime: Infinity,
      },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={['/']}>
        <AuthProvider>
          <ToastProvider>
            <AppLayout />
          </ToastProvider>
        </AuthProvider>
      </MemoryRouter>
    </QueryClientProvider>
  );
};

describe('AppLayout Sidebar', () => {
  it('menampilkan menu umum dan menyembunyikan grup admin untuk peran pic', () => {
    renderLayout({ id: 1, name: 'Rima PIC', role: 'pic' });

    const logo = screen.getByAltText('Logo RS Semen Gresik');
    expect(logo).toBeInTheDocument();
    expect(logo).toHaveAttribute('src', '/logo-rssg.webp');
    expect(screen.getByText('SIGAPP')).toBeInTheDocument();
    expect(screen.getByText('RS Semen Gresik')).toBeInTheDocument();

    expect(screen.getByText('Tabel Kasus')).toBeInTheDocument();
    expect(screen.getByText('Import NUHA')).toBeInTheDocument();
    expect(screen.getByText('Saran Fragmentasi')).toBeInTheDocument();
    expect(screen.getByText('Dashboard')).toBeInTheDocument();
    expect(screen.getByText('Pemberitahuan')).toBeInTheDocument();

    // Menu admin tidak boleh ada
    expect(screen.queryByTestId('admin-nav-group')).not.toBeInTheDocument();
    expect(screen.queryByText('Master Data')).not.toBeInTheDocument();
    expect(screen.queryByText('Akun PIC')).not.toBeInTheDocument();
    expect(screen.queryByText('Audit Log')).not.toBeInTheDocument();

    // User card
    expect(screen.getByText('Rima PIC')).toBeInTheDocument();
    expect(screen.getByText('PIC')).toBeInTheDocument();
  });

  it('menampilkan grup admin (Master Data, Akun PIC, Audit Log) untuk peran admin_pic', () => {
    renderLayout({ id: 2, name: 'Admin RS', role: 'admin_pic' });

    expect(screen.getByTestId('admin-nav-group')).toBeInTheDocument();
    expect(screen.getByText('ADMIN')).toBeInTheDocument();
    expect(screen.getByText('Master Data')).toBeInTheDocument();
    expect(screen.getByText('Akun PIC')).toBeInTheDocument();
    expect(screen.getByText('Audit Log')).toBeInTheDocument();

    expect(screen.getByText('Admin RS')).toBeInTheDocument();
    expect(screen.getByText('Admin PIC')).toBeInTheDocument();
  });

  it('tombol Keluar menghapus token dan memicu logout', async () => {
    renderLayout({ id: 1, name: 'Rima PIC', role: 'pic' });

    const logoutBtn = screen.getByRole('button', { name: /keluar/i });
    expect(logoutBtn).toBeInTheDocument();

    await userEvent.click(logoutBtn);

    await waitFor(() => {
      expect(getToken()).toBeNull();
    });
  });
});
