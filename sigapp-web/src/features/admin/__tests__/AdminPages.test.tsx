import { describe, it, expect, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Routes, Route } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { AuthProvider } from '@/context/AuthContext';
import { ToastProvider } from '@/components/ui/Toast';
import { AdminRoute } from '@/components/layout/RouteGuards';
import { MasterDataPage } from '../MasterDataPage';
import { UsersPage } from '../UsersPage';
import { AuditLogPage } from '../AuditLogPage';
import { setToken, setStoredUser } from '@/lib/auth';
import {
  MasterItem,
  UserAccount,
  AuditLogListResponse,
  UserOption,
} from '@/api/types';

const mockPotensiList: MasterItem[] = [
  {
    id: 1,
    nama: 'Fragmentasi',
    prioritas: 3,
    ada_gabung: true,
    strategi_gabung: 'highest_tarif',
    is_active: true,
  },
  {
    id: 2,
    nama: 'Kunjungan Berulang',
    prioritas: 4,
    ada_gabung: true,
    strategi_gabung: 'first_or_highest_tarif',
    is_active: true,
  },
  {
    id: 3,
    nama: 'Maladministrasi',
    prioritas: 6,
    ada_gabung: false,
    strategi_gabung: null,
    is_active: false,
  },
];

const mockJenisLayananList: MasterItem[] = [
  {
    id: 10,
    nama: 'Fisioterapi',
    is_kemo: false,
    exclude_fragmentasi: true,
    is_active: true,
  },
  {
    id: 11,
    nama: 'Kemoterapi Dewasa',
    is_kemo: true,
    exclude_fragmentasi: false,
    is_active: true,
  },
];

const mockStatusKlaimList: MasterItem[] = [
  {
    id: 20,
    nama: 'Digabung',
    is_system: true,
    is_active: true,
    warna: '#4B2E9A',
  },
  {
    id: 21,
    nama: 'Layak',
    is_system: false,
    is_active: true,
    warna: '#0F766E',
  },
];

const mockSubKategoriList: MasterItem[] = [
  {
    id: 30,
    nama: 'Jarak ≤ 7 hari',
    potensi_pending_id: 1,
    potensi_pending: { id: 1, nama: 'Fragmentasi' },
    is_active: true,
  },
];

const mockUsersList: UserAccount[] = [
  {
    id: 1,
    name: 'Admin Rima',
    username: 'adminrima',
    role: 'admin_pic',
    is_active: true,
  },
  {
    id: 2,
    name: 'Budi Verifikator',
    username: 'budi',
    role: 'pic',
    is_active: true,
  },
];

const mockUserOptions: UserOption[] = [
  { id: 1, name: 'Admin Rima' },
  { id: 2, name: 'Budi Verifikator' },
];

const mockAuditLogResponse: AuditLogListResponse = {
  data: [
    {
      id: 101,
      user: 'Admin Rima',
      entitas: 'kunjungan',
      entitas_id: 45,
      aksi: 'update',
      nilai_lama: { status_klaim: 'Tahan', kendala: 'Berkas belum ada' },
      nilai_baru: { status_klaim: 'Layak', kendala: 'Berkas lengkap' },
      created_at: '2026-10-19 09:30:00',
    },
    {
      id: 102,
      user: 'Budi Verifikator',
      entitas: 'kelompok-tagihan',
      entitas_id: 12,
      aksi: 'merge',
      nilai_lama: null,
      nilai_baru: { kunjungan_utama_id: 45, anggota: [45, 46] },
      created_at: '2026-10-19 09:35:00',
    },
  ],
  meta: {
    current_page: 1,
    per_page: 50,
    total: 2,
  },
};

const renderWithAdminContext = (
  initialRoute = '/admin/master',
  userRole: 'admin_pic' | 'pic' = 'admin_pic'
) => {
  sessionStorage.clear();
  setToken('dummy-admin-token');
  setStoredUser({ id: 1, name: 'Admin Rima', role: userRole });

  server.use(
    http.get('*/api/auth/me', () => {
      return HttpResponse.json({
        user: { id: 1, name: 'Admin Rima', role: userRole },
      });
    }),
    http.get('*/auth/me', () => {
      return HttpResponse.json({
        user: { id: 1, name: 'Admin Rima', role: userRole },
      });
    })
  );

  const queryClient = new QueryClient({
    defaultOptions: {
      queries: {
        retry: false,
      },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[initialRoute]}>
        <AuthProvider>
          <ToastProvider>
            <Routes>
              <Route path="/login" element={<div>Halaman Login</div>} />
              <Route element={<AdminRoute />}>
                <Route path="/admin/master" element={<MasterDataPage />} />
                <Route path="/admin/master-data" element={<MasterDataPage />} />
                <Route path="/admin/users" element={<UsersPage />} />
                <Route path="/admin/audit" element={<AuditLogPage />} />
                <Route path="/admin/audit-log" element={<AuditLogPage />} />
              </Route>
            </Routes>
          </ToastProvider>
        </AuthProvider>
      </MemoryRouter>
    </QueryClientProvider>
  );
};

describe('Admin Feature Test Suite', () => {
  beforeEach(() => {
    // Default handlers
    server.use(
      http.get('*/api/master/jenis-layanan', () => {
        return HttpResponse.json({ data: mockJenisLayananList });
      }),
      http.get('*/api/master/potensi-pending', () => {
        return HttpResponse.json({ data: mockPotensiList });
      }),
      http.get('*/api/master/status-klaim', () => {
        return HttpResponse.json({ data: mockStatusKlaimList });
      }),
      http.get('*/api/master/sub-kategori', () => {
        return HttpResponse.json({ data: mockSubKategoriList });
      }),
      http.get('*/api/users', () => {
        return HttpResponse.json({ data: mockUsersList });
      }),
      http.get('*/api/users/options', () => {
        return HttpResponse.json({ data: mockUserOptions });
      }),
      http.get('*/api/audit-log', () => {
        return HttpResponse.json(mockAuditLogResponse);
      })
    );
  });

  it('guard role admin: menolak peran pic dengan halaman Forbidden dan mengizinkan admin_pic', async () => {
    // Attempt with pic role
    const { unmount } = renderWithAdminContext('/admin/master', 'pic');
    expect(await screen.findByText('Tidak Punya Akses')).toBeInTheDocument();
    expect(screen.queryByText('Master Data')).not.toBeInTheDocument();
    unmount();

    // Now attempt with admin_pic
    renderWithAdminContext('/admin/master', 'admin_pic');
    expect(await screen.findByRole('heading', { name: 'Master Data' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Tambah Jenis Layanan' })).toBeInTheDocument();
  });

  it('validasi form master per resource: strategi_gabung wajib diisi bila ada_gabung bernilai true', async () => {
    const user = userEvent.setup();
    let postBody: Record<string, unknown> | null = null;

    server.use(
      http.post('*/api/master/potensi-pending', async ({ request }) => {
        postBody = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json({ id: 99, ...postBody }, { status: 201 });
      })
    );

    renderWithAdminContext('/admin/master', 'admin_pic');

    // Switch to Potensi Pending tab
    const potensiTab = await screen.findByRole('button', { name: 'Potensi Pending' });
    await user.click(potensiTab);

    // Click "Tambah Potensi Pending"
    const addBtn = await screen.findByRole('button', { name: 'Tambah Potensi Pending' });
    await user.click(addBtn);

    expect(await screen.findByRole('dialog')).toBeInTheDocument();

    // Fill form without checking ada_gabung first
    const namaInput = screen.getByLabelText(/Nama Potensi Pending/i);
    await user.type(namaInput, 'Kategori Baru');

    const prioritasInput = screen.getByLabelText(/Prioritas/i);
    await user.clear(prioritasInput);
    await user.type(prioritasInput, '5');

    // Tick "Mengizinkan Gabung Tagihan"
    const adaGabungCheckbox = screen.getByRole('checkbox', {
      name: /Mengizinkan Gabung Tagihan/i,
    });
    await user.click(adaGabungCheckbox);

    // Submit while strategi_gabung is still empty
    const submitBtn = screen.getByRole('button', { name: 'Tambah' });
    await user.click(submitBtn);

    // Client-side Zod validation error must appear
    expect(
      await screen.findByText(/Strategi gabung wajib diisi bila ada gabung aktif/i)
    ).toBeInTheDocument();
    expect(postBody).toBeNull();

    // Select strategi gabung
    const strategiSelect = screen.getByLabelText(/Strategi Gabung Tagihan/i);
    await user.selectOptions(strategiSelect, 'highest_tarif');

    // Submit again
    await user.click(submitBtn);

    await waitFor(() => {
      expect(postBody).not.toBeNull();
      expect(postBody).toEqual(
        expect.objectContaining({
          nama: 'Kategori Baru',
          prioritas: 5,
          ada_gabung: true,
          strategi_gabung: 'highest_tarif',
          is_active: true,
        })
      );
    });
  });

  it('item is_system pada status klaim terkunci: tombol nonaktif dan ubah nama dinonaktifkan', async () => {
    const user = userEvent.setup();
    renderWithAdminContext('/admin/master', 'admin_pic');

    // Switch to Status Klaim tab
    const statusKlaimTab = await screen.findByRole('button', { name: 'Status Klaim' });
    await user.click(statusKlaimTab);

    // "Digabung" is system item, "Layak" is custom item
    expect(await screen.findByText('Digabung')).toBeInTheDocument();
    expect(screen.getByText('Layak')).toBeInTheDocument();

    // System badge must be visible for Digabung
    expect(screen.getByText('Sistem')).toBeInTheDocument();

    // The row for Digabung should have disabled Ubah and Nonaktifkan buttons
    const ubahButtons = screen.getAllByRole('button', { name: 'Ubah' });
    // First row is Digabung (is_system: true) -> Ubah button disabled
    expect(ubahButtons[0]).toBeDisabled();
    expect(ubahButtons[0]).toHaveAttribute('title', 'Item sistem tidak dapat diubah');

    // Second row is Layak (is_system: false) -> Ubah button enabled
    expect(ubahButtons[1]).not.toBeDisabled();

    // Nonaktifkan button for Digabung should be disabled
    const nonaktifButtons = screen.getAllByRole('button', { name: 'Nonaktifkan' });
    expect(nonaktifButtons[0]).toBeDisabled();
    expect(nonaktifButtons[0]).toHaveAttribute('title', 'Item sistem tidak dapat dinonaktifkan');
    expect(nonaktifButtons[1]).not.toBeDisabled();
  });

  it('nonaktifkan item kustom memanggil PATCH is_active', async () => {
    const user = userEvent.setup();
    let patchCalledWith: Record<string, unknown> | null = null;
    let patchId: string | null = null;

    server.use(
      http.patch('*/api/master/jenis-layanan/:id', async ({ params, request }) => {
        patchId = String(params.id);
        patchCalledWith = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json({
          id: Number(params.id),
          is_active: patchCalledWith.is_active,
        });
      })
    );

    renderWithAdminContext('/admin/master', 'admin_pic');

    // Default tab is jenis-layanan, Fisioterapi is active
    expect(await screen.findByText('Fisioterapi')).toBeInTheDocument();

    const nonaktifButtons = screen.getAllByRole('button', { name: 'Nonaktifkan' });
    // Click Nonaktifkan on Fisioterapi (id 10)
    await user.click(nonaktifButtons[0]);

    await waitFor(() => {
      expect(patchId).toBe('10');
      expect(patchCalledWith).toEqual({ is_active: false });
    });
  });

  it('akun PIC: mencegah menonaktifkan akun sendiri di UI dan dapat menambah akun baru', async () => {
    const user = userEvent.setup();
    let postUserBody: Record<string, unknown> | null = null;

    server.use(
      http.post('*/api/users', async ({ request }) => {
        postUserBody = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json(
          {
            id: 3,
            name: postUserBody.name,
            username: postUserBody.username,
            role: postUserBody.role,
            is_active: true,
          },
          { status: 201 }
        );
      })
    );

    renderWithAdminContext('/admin/users', 'admin_pic');

    // Current user is Admin Rima (id: 1)
    expect(await screen.findByText('Admin Rima')).toBeInTheDocument();
    expect(screen.getByText('Akun Anda')).toBeInTheDocument();

    const nonaktifButtons = screen.getAllByRole('button', { name: 'Nonaktifkan' });
    // Admin Rima's nonaktifkan button must be disabled
    expect(nonaktifButtons[0]).toBeDisabled();
    expect(nonaktifButtons[0]).toHaveAttribute(
      'title',
      'Tidak dapat menonaktifkan akun sendiri'
    );

    // Budi Verifikator's nonaktifkan button is enabled
    expect(nonaktifButtons[1]).not.toBeDisabled();

    // Test add new user
    const addBtn = screen.getByRole('button', { name: 'Tambah Pengguna' });
    await user.click(addBtn);

    expect(await screen.findByRole('dialog')).toBeInTheDocument();

    await user.type(screen.getByLabelText(/Nama Lengkap/i), 'Siti Verifikator');
    await user.type(screen.getByLabelText(/Username Login/i), 'siti');
    await user.type(screen.getByLabelText(/Password/i), 'rahasia123');
    await user.selectOptions(screen.getByLabelText(/Peran Akun/i), 'pic');

    await user.click(screen.getByRole('button', { name: 'Buat Akun' }));

    await waitFor(() => {
      expect(postUserBody).not.toBeNull();
      expect(postUserBody).toEqual({
        name: 'Siti Verifikator',
        username: 'siti',
        password: 'rahasia123',
        role: 'pic',
      });
    });
  });

  it('filter audit log: parameter filter membentuk query yang benar dan baris dapat dibuka untuk melihat diff', async () => {
    const user = userEvent.setup();
    let capturedQuery: URLSearchParams | null = null;

    server.use(
      http.get('*/api/audit-log', ({ request }) => {
        const url = new URL(request.url);
        capturedQuery = url.searchParams;
        return HttpResponse.json(mockAuditLogResponse);
      })
    );

    renderWithAdminContext('/admin/audit', 'admin_pic');

    expect(await screen.findByRole('heading', { name: 'Audit Log' })).toBeInTheDocument();
    expect(await screen.findByText('kunjungan')).toBeInTheDocument();
    expect(await screen.findByText('#45')).toBeInTheDocument();

    // Select Entitas filter
    const entitasSelect = screen.getByLabelText(/Entitas/i);
    await user.selectOptions(entitasSelect, 'kunjungan');

    // Select Aksi filter
    const aksiSelect = screen.getByLabelText(/Aksi/i);
    await user.selectOptions(aksiSelect, 'update');

    // Select User filter
    const userSelect = screen.getByLabelText(/Pengguna \(PIC\)/i);
    await user.selectOptions(userSelect, '1');

    // Date inputs
    const dariInput = screen.getByLabelText(/Dari Tanggal/i);
    await user.type(dariInput, '2026-10-01');

    const sampaiInput = screen.getByLabelText(/Sampai Tanggal/i);
    await user.type(sampaiInput, '2026-10-19');

    await waitFor(() => {
      expect(capturedQuery).not.toBeNull();
      expect(capturedQuery?.get('entitas')).toBe('kunjungan');
      expect(capturedQuery?.get('aksi')).toBe('update');
      expect(capturedQuery?.get('user_id')).toBe('1');
      expect(capturedQuery?.get('dari')).toBe('2026-10-01');
      expect(capturedQuery?.get('sampai')).toBe('2026-10-19');
    });

    // Expand row to view diff
    const row = screen.getByText('#45');
    await user.click(row);

    // Diff details should appear
    expect(
      await screen.findByText(/Perbandingan Nilai Lama vs Nilai Baru/i)
    ).toBeInTheDocument();
    expect(screen.getByText('status_klaim')).toBeInTheDocument();
    expect(screen.getByText('Berkas belum ada')).toBeInTheDocument();
    expect(screen.getByText('Berkas lengkap')).toBeInTheDocument();
  });
});
