import { describe, it, expect } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter, Routes, Route } from 'react-router-dom';
import { PrivateRoute, AdminRoute } from '../RouteGuards';
import { AuthProvider } from '@/context/AuthContext';
import { setToken, setStoredUser } from '@/lib/auth';
import { server } from '@/test/server';
import { http, HttpResponse } from 'msw';

const TestApp: React.FC<{ initialEntries: string[] }> = ({ initialEntries }) => {
  return (
    <MemoryRouter initialEntries={initialEntries}>
      <AuthProvider>
        <Routes>
          <Route path="/login" element={<div>Halaman Login</div>} />

          <Route element={<PrivateRoute />}>
            <Route path="/dashboard" element={<div>Dashboard Kasus</div>} />

            <Route element={<AdminRoute />}>
              <Route path="/admin/users" element={<div>Kelola User Admin</div>} />
            </Route>
          </Route>
        </Routes>
      </AuthProvider>
    </MemoryRouter>
  );
};

describe('RouteGuards', () => {
  it('mengarahkan ke /login bila pengunjung tidak memiliki token', () => {
    sessionStorage.clear();

    render(<TestApp initialEntries={['/dashboard']} />);

    expect(screen.getByText('Halaman Login')).toBeInTheDocument();
    expect(screen.queryByText('Dashboard Kasus')).not.toBeInTheDocument();
  });

  it('mengizinkan akses ke rute privat jika memiliki token', async () => {
    setToken('token-sah');
    setStoredUser({ id: 1, name: 'Rima PIC', role: 'pic' });

    render(<TestApp initialEntries={['/dashboard']} />);

    expect(await screen.findByText('Dashboard Kasus')).toBeInTheDocument();
  });

  it('menampilkan halaman "Tidak Punya Akses" jika pengguna dengan peran pic mengakses rute /admin/*', async () => {
    setToken('token-sah');
    setStoredUser({ id: 1, name: 'Rima PIC', role: 'pic' });

    render(<TestApp initialEntries={['/admin/users']} />);

    expect(await screen.findByText('Tidak Punya Akses')).toBeInTheDocument();
    expect(screen.queryByText('Kelola User Admin')).not.toBeInTheDocument();
  });

  it('mengizinkan akses ke /admin/* jika pengguna memiliki peran admin_pic', async () => {
    server.use(
      http.get('*/auth/me', () => {
        return HttpResponse.json({
          user: { id: 2, name: 'Admin PIC', role: 'admin_pic' },
        });
      })
    );

    setToken('token-sah');
    setStoredUser({ id: 2, name: 'Admin PIC', role: 'admin_pic' });

    render(<TestApp initialEntries={['/admin/users']} />);

    expect(await screen.findByText('Kelola User Admin')).toBeInTheDocument();
    expect(screen.queryByText('Tidak Punya Akses')).not.toBeInTheDocument();
  });
});
