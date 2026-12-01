import { describe, it, expect, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Routes, Route } from 'react-router-dom';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { LoginPage } from '../LoginPage';
import { AuthProvider } from '@/context/AuthContext';
import { getToken } from '@/lib/auth';

const renderLoginPage = () => {
  return render(
    <MemoryRouter initialEntries={['/login']}>
      <AuthProvider>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/" element={<div>Halaman Utama</div>} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>
  );
};

describe('LoginPage', () => {
  beforeEach(() => {
    sessionStorage.clear();
  });

  it('menampilkan gambar gedung dan logo RS Semen Gresik di halaman login', () => {
    renderLoginPage();

    const container = screen.getByTestId('login-page-container');
    expect(container).toHaveStyle({
      backgroundImage: "url('/gedung-rssg.svg')",
    });

    const logo = screen.getByAltText('Logo RS Semen Gresik');
    expect(logo).toBeInTheDocument();
    expect(logo).toHaveAttribute('src', '/logo-rssg.webp');
  });

  it('menampilkan validasi saat field kosong disubmit', async () => {
    renderLoginPage();

    const submitBtn = screen.getByRole('button', { name: /masuk/i });
    await userEvent.click(submitBtn);

    expect(await screen.findByText('Username wajib diisi.')).toBeInTheDocument();
    expect(await screen.findByText('Password wajib diisi.')).toBeInTheDocument();
  });

  it('menampilkan pesan error 422 pada field yang sesuai', async () => {
    server.use(
      http.post('*/auth/login', () => {
        return HttpResponse.json(
          {
            message: 'Validasi gagal.',
            errors: {
              username: ['Username tidak terdaftar di sistem.'],
            },
          },
          { status: 422 }
        );
      })
    );

    renderLoginPage();

    const userInput = screen.getByLabelText(/username/i);
    const passInput = screen.getByLabelText(/password/i);
    const submitBtn = screen.getByRole('button', { name: /masuk/i });

    await userEvent.type(userInput, 'unknown_user');
    await userEvent.type(passInput, 'password123');
    await userEvent.click(submitBtn);

    expect(
      await screen.findByText('Username tidak terdaftar di sistem.')
    ).toBeInTheDocument();
  });

  it('menampilkan pesan tunggu saat menerima error 429', async () => {
    server.use(
      http.post('*/auth/login', () => {
        return HttpResponse.json(
          { message: 'Too many attempts.' },
          { status: 429 }
        );
      })
    );

    renderLoginPage();

    const userInput = screen.getByLabelText(/username/i);
    const passInput = screen.getByLabelText(/password/i);
    const submitBtn = screen.getByRole('button', { name: /masuk/i });

    await userEvent.type(userInput, 'rima');
    await userEvent.type(passInput, 'password123');
    await userEvent.click(submitBtn);

    expect(
      await screen.findByText(
        'Terlalu banyak percobaan login. Silakan tunggu beberapa saat.'
      )
    ).toBeInTheDocument();
  });

  it('berhasil login, mengambil profil /auth/me, dan berpindah halaman', async () => {
    server.use(
      http.post('*/auth/login', () => {
        return HttpResponse.json({
          token: 'token-baru-login-123',
          user: { id: 1, name: 'Rima PIC', role: 'pic' },
        });
      }),
      http.get('*/auth/me', () => {
        return HttpResponse.json({
          user: { id: 1, name: 'Rima PIC', role: 'pic' },
        });
      })
    );

    renderLoginPage();

    const userInput = screen.getByLabelText(/username/i);
    const passInput = screen.getByLabelText(/password/i);
    const submitBtn = screen.getByRole('button', { name: /masuk/i });

    await userEvent.type(userInput, 'rima');
    await userEvent.type(passInput, 'password123');
    await userEvent.click(submitBtn);

    await waitFor(() => {
      expect(screen.getByText('Halaman Utama')).toBeInTheDocument();
      expect(getToken()).toBe('token-baru-login-123');
    });
  });
});
