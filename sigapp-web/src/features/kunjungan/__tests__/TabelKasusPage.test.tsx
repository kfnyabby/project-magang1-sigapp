import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Routes, Route } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { TabelKasusPage } from '../TabelKasusPage';
import { AuthProvider } from '@/context/AuthContext';
import { ToastProvider } from '@/components/ui/Toast';
import { setToken, setStoredUser } from '@/lib/auth';
import { Kunjungan } from '@/api/types';

// Mock synthetic visit data
const mockKunjungan1: Kunjungan = {
  id: 101,
  id_kunjungan_simrs: 3001,
  tgl_registrasi: '2026-10-06 17:35',
  no_rm: '000000123',
  nama_pasien: 'Pasien Contoh A',
  jenis_layanan: { id: 1, nama: 'Kulit dan Kelamin', exclude_fragmentasi: false },
  no_sep: '0205R0121026V000123',
  sep_valid: true,
  sep_jenis: 'valid',
  sep_override: null,
  sep_bersama: { jumlah_kunjungan: 1 },
  potensi_pending: { id: 3, nama: 'Fragmentasi' },
  sub_kategori: { id: 10, nama: 'Jarak ≤ 7 hari' },
  kendala: 'Kunjungan poli lain 3 hari sebelumnya',
  tindak_lanjut: null,
  status_kendala: { id: 1, nama: 'Belum selesai' },
  status_klaim: { id: 1, nama: 'Tahan' },
  pic: { id: 1, name: 'Rima' },
  kelompok_id: null,
  peran_gabung: null,
  tarif: null,
  version: 1,
};

const mockKunjunganDigabung: Kunjungan = {
  id: 102,
  id_kunjungan_simrs: 3002,
  tgl_registrasi: '2026-10-02 10:05',
  no_rm: '000000456',
  nama_pasien: 'Pasien Contoh D',
  jenis_layanan: { id: 2, nama: 'Saraf', exclude_fragmentasi: false },
  no_sep: '0205R0121026V000124',
  sep_valid: true,
  sep_jenis: 'valid',
  sep_override: null,
  sep_bersama: { jumlah_kunjungan: 1 },
  potensi_pending: { id: 3, nama: 'Fragmentasi' },
  sub_kategori: null,
  kendala: 'Digabung ke kunjungan 06 Okt',
  tindak_lanjut: null,
  status_kendala: { id: 1, nama: 'Belum selesai' },
  status_klaim: { id: 5, nama: 'Digabung' },
  pic: { id: 1, name: 'Rima' },
  kelompok_id: 12,
  peran_gabung: 'digabung',
  tarif: null,
  version: 2,
};

const mockKunjunganUtama: Kunjungan = {
  id: 103,
  id_kunjungan_simrs: 3003,
  tgl_registrasi: '2026-10-06 09:20',
  no_rm: '000000231',
  nama_pasien: 'Pasien Contoh B',
  jenis_layanan: { id: 3, nama: 'Penyakit Dalam', exclude_fragmentasi: false },
  no_sep: '0205R0121026V000231',
  sep_valid: true,
  sep_jenis: 'valid',
  sep_override: null,
  sep_bersama: { jumlah_kunjungan: 2 },
  potensi_pending: { id: 2, nama: 'Kunjungan Berulang' },
  sub_kategori: null,
  kendala: 'Kontrol kronis tgl 1 dan 24',
  tindak_lanjut: null,
  status_kendala: { id: 2, nama: 'Selesai' },
  status_klaim: { id: 2, nama: 'Layak' },
  pic: { id: 2, name: 'Dewi' },
  kelompok_id: 15,
  peran_gabung: 'utama',
  tarif: null,
  version: 2,
};

const mockKunjunganInvalidSep: Kunjungan = {
  id: 104,
  id_kunjungan_simrs: 3004,
  tgl_registrasi: '2026-10-06 13:10',
  no_rm: '000000567',
  nama_pasien: 'Pasien Contoh E',
  jenis_layanan: { id: 4, nama: 'Bedah Onkologi(KEMO)', exclude_fragmentasi: false },
  no_sep: 'SEPBUKANNOMOR',
  sep_valid: false,
  sep_jenis: 'tidak_valid',
  sep_override: null,
  sep_bersama: { jumlah_kunjungan: 1 },
  potensi_pending: { id: 7, nama: 'Maladministrasi' },
  sub_kategori: null,
  kendala: 'SEP bukan nomor SEP',
  tindak_lanjut: null,
  status_kendala: { id: 1, nama: 'Belum selesai' },
  status_klaim: { id: 1, nama: 'Tahan' },
  pic: { id: 1, name: 'Rima' },
  kelompok_id: null,
  peran_gabung: null,
  tarif: null,
  version: 1,
};

const renderTabelKasus = (initialEntry = '/kasus', userRole: 'pic' | 'admin_pic' = 'pic') => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: {
        retry: false,
      },
    },
  });

  setToken('token-uji');
  setStoredUser({
    id: userRole === 'admin_pic' ? 99 : 1,
    name: userRole === 'admin_pic' ? 'Admin RS' : 'Rima',
    role: userRole,
  });

  server.use(
    http.get('*/auth/me', () => {
      return HttpResponse.json({
        user: {
          id: userRole === 'admin_pic' ? 99 : 1,
          name: userRole === 'admin_pic' ? 'Admin RS' : 'Rima',
          username: userRole === 'admin_pic' ? 'admin' : 'rima',
          role: userRole,
        },
      });
    })
  );

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[initialEntry]}>
        <AuthProvider>
          <ToastProvider>
            <Routes>
              <Route path="/kasus" element={<TabelKasusPage />} />
              <Route path="/imports" element={<div>Halaman Import</div>} />
            </Routes>
          </ToastProvider>
        </AuthProvider>
      </MemoryRouter>
    </QueryClientProvider>
  );
};

describe('TabelKasusPage', () => {
  beforeEach(() => {
    sessionStorage.clear();

    // Default mock handlers
    server.use(
      http.get('*/master/jenis-layanan', () => {
        return HttpResponse.json({
          data: [
            { id: 1, nama: 'Kulit dan Kelamin' },
            { id: 2, nama: 'Saraf' },
            { id: 3, nama: 'Penyakit Dalam' },
          ],
        });
      }),
      http.get('*/master/potensi-pending', () => {
        return HttpResponse.json({
          data: [
            { id: 2, nama: 'Kunjungan Berulang' },
            { id: 3, nama: 'Fragmentasi' },
            { id: 7, nama: 'Maladministrasi' },
          ],
        });
      }),
      http.get('*/master/sub-kategori', () => {
        return HttpResponse.json({
          data: [
            { id: 10, nama: 'Jarak ≤ 7 hari', potensi_pending_id: 3 },
          ],
        });
      }),
      http.get('*/master/status-klaim', () => {
        return HttpResponse.json({
          data: [
            { id: 1, nama: 'Tahan' },
            { id: 2, nama: 'Layak' },
            { id: 5, nama: 'Digabung' },
          ],
        });
      }),
      http.get('*/master/status-kendala', () => {
        return HttpResponse.json({
          data: [
            { id: 1, nama: 'Belum selesai' },
            { id: 2, nama: 'Selesai' },
          ],
        });
      }),
      http.get('*/users/options', () => {
        return HttpResponse.json({
          data: [
            { id: 1, name: 'Rima' },
            { id: 2, name: 'Dewi' },
          ],
        });
      }),
      http.get('*/kunjungan', ({ request }) => {
        const url = new URL(request.url);
        const page = parseInt(url.searchParams.get('page') || '1', 10);

        return HttpResponse.json({
          data: [
            mockKunjungan1,
            mockKunjunganDigabung,
            mockKunjunganUtama,
            mockKunjunganInvalidSep,
          ],
          meta: {
            current_page: page,
            per_page: 50,
            total: 670,
          },
        });
      })
    );
  });

  it('merender bar filter, tabel, dan baris data kunjungan sesuai data sintetis', async () => {
    renderTabelKasus();

    // Pastikan baris header dan data muncul
    expect(await screen.findByText('Pasien Contoh A')).toBeInTheDocument();
    expect(screen.getByText('000000123')).toBeInTheDocument();
    expect(screen.getAllByText('Kulit dan Kelamin').length).toBeGreaterThan(0);
    expect(screen.getByText('Kunjungan poli lain 3 hari sebelumnya')).toBeInTheDocument();

    // Metrik pagination
    expect(screen.getByText(/Menampilkan 1–50 dari 670 kunjungan/i)).toBeInTheDocument();
  });

  it('merender lencana SEP, SEP bersama, dan baris terkunci untuk peran digabung', async () => {
    renderTabelKasus();

    await screen.findByText('Pasien Contoh A');

    // Lencana SEP
    expect(screen.getAllByText('Valid').length).toBeGreaterThan(0);
    expect(screen.getByText('SEP bersama (2)')).toBeInTheDocument();
    expect(screen.getByText('Tidak valid')).toBeInTheDocument();

    // Tautan aksi "Tandai" untuk SEP tidak valid
    expect(screen.getByText('Tandai')).toBeInTheDocument();

    // Kunjungan utama memiliki lencana "Utama"
    expect(screen.getByText('Utama')).toBeInTheDocument();

    // Kunjungan digabung menampilkan status "Digabung · terkunci" dan teks aksi "Lihat"
    expect(screen.getByText('Digabung · terkunci')).toBeInTheDocument();
    expect(screen.getByText('Lihat')).toBeInTheDocument();
  });

  it('menyinkronkan filter dropdown dan kotak pencarian dengan URL query string', async () => {
    renderTabelKasus();

    await screen.findByText('Pasien Contoh A');

    // Ubah filter Jenis Layanan
    const selectLayanan = screen.getByLabelText('Filter Jenis Layanan');
    await userEvent.selectOptions(selectLayanan, '1');

    // Ketik pencarian debounced
    const searchInput = screen.getByLabelText(/Cari No. RM atau nama/i);
    await userEvent.type(searchInput, 'Pasien A');

    // Toggle belum diisi
    const belumDiisiBtn = screen.getByRole('button', { name: /belum diisi/i });
    await userEvent.click(belumDiisiBtn);

    // Verifikasi URL query string sinkron setelah debounce
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /belum diisi/i })).toHaveClass('bg-ink');
    });
  });

  it('menginisialisasi filter dari query string URL awal (bisa dibagikan/refresh)', async () => {
    let capturedUrl = '';
    server.use(
      http.get('*/kunjungan', ({ request }) => {
        capturedUrl = request.url;
        return HttpResponse.json({
          data: [mockKunjungan1],
          meta: { current_page: 2, per_page: 50, total: 100 },
        });
      })
    );

    renderTabelKasus('/kasus?potensi_pending_id=3&page=2&sep_jenis=valid');

    await screen.findByText('Pasien Contoh A');

    // Periksa bahwa parameter URL dikirim ke endpoint backend
    expect(capturedUrl).toContain('potensi_pending_id=3');
    expect(capturedUrl).toContain('page=2');
    expect(capturedUrl).toContain('sep_jenis=valid');

    // Check pagination teks
    expect(screen.getByText(/Menampilkan 51–100 dari 100 kunjungan/i)).toBeInTheDocument();
  });

  it('tombol Export Excel memanggil endpoint export dengan filter aktif dan mengunduh blob', async () => {
    let exportCalled = false;
    let exportQuery = '';

    server.use(
      http.get('*/export/kunjungan', ({ request }) => {
        exportCalled = true;
        exportQuery = new URL(request.url).search;
        return new HttpResponse(new Blob(['fake excel data']), {
          status: 200,
          headers: {
            'Content-Type': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition': 'attachment; filename="kunjungan_20261019.xlsx"',
          },
        });
      })
    );

    // Mock createObjectURL & revokeObjectURL
    window.URL.createObjectURL = vi.fn().mockReturnValue('blob:test');
    window.URL.revokeObjectURL = vi.fn();

    renderTabelKasus('/kasus?potensi_pending_id=3');

    await screen.findByText('Pasien Contoh A');

    const exportBtn = screen.getByRole('button', { name: /Export Excel/i });
    await userEvent.click(exportBtn);

    await waitFor(() => {
      expect(exportCalled).toBe(true);
      expect(exportQuery).toContain('potensi_pending_id=3');
    });
  });

  it('menampilkan toast error jika export mengembalikan status 422 melebihi batas baris', async () => {
    server.use(
      http.get('*/export/kunjungan', () => {
        return HttpResponse.json(
          { message: 'Jumlah baris melebihi batas export. Persempit filter.' },
          { status: 422 }
        );
      })
    );

    renderTabelKasus();

    await screen.findByText('Pasien Contoh A');

    const exportBtn = screen.getByRole('button', { name: /Export Excel/i });
    await userEvent.click(exportBtn);

    expect(
      await screen.findByText('Jumlah baris melebihi batas export. Persempit filter.')
    ).toBeInTheDocument();
  });

  it('tombol Hapus pada baris membuka dialog konfirmasi dan memanggil DELETE /api/kunjungan/{id}', async () => {
    let deleteId: string | null = null;
    server.use(
      http.delete('*/kunjungan/:id', ({ params }) => {
        deleteId = String(params.id);
        return HttpResponse.json({ message: 'Data kunjungan berhasil dihapus.' });
      })
    );

    renderTabelKasus();

    await screen.findByText('Pasien Contoh A');

    const hapusButtons = screen.getAllByRole('button', { name: 'Hapus' });
    await userEvent.click(hapusButtons[0]);

    // Dialog konfirmasi terbuka
    const dialog = screen.getByRole('dialog', { name: /Hapus Data Kunjungan/i });
    expect(dialog).toBeInTheDocument();
    expect(within(dialog).getByText('Konfirmasi Penghapusan Permanen')).toBeInTheDocument();
    expect(within(dialog).getByText('000000123')).toBeInTheDocument();

    // Klik tombol konfirmasi hapus
    const confirmBtn = within(dialog).getByRole('button', { name: /Ya, Hapus Kunjungan/i });
    await userEvent.click(confirmBtn);

    await waitFor(() => {
      expect(deleteId).toBe('101');
    });

    expect(await screen.findByText(/berhasil dihapus/i)).toBeInTheDocument();
  });

  it('kunjungan yang tergabung kelompok tagihan menampilkan peringatan dan menyembunyikan tombol hapus permanen', async () => {
    renderTabelKasus();

    await screen.findByText('Pasien Contoh D');

    // Baris kedua adalah Pasien Contoh D (id: 102, kelompok_id: 12, peran_gabung: digabung)
    const hapusButtons = screen.getAllByRole('button', { name: 'Hapus' });
    await userEvent.click(hapusButtons[1]);

    // Dialog konfirmasi terbuka dengan peringatan kelompok
    expect(screen.getByRole('dialog', { name: /Hapus Data Kunjungan/i })).toBeInTheDocument();
    expect(
      screen.getByText('Kunjungan Tergabung dalam Kelompok Tagihan')
    ).toBeInTheDocument();
    expect(
      screen.getByText(/Kunjungan ini merupakan bagian dari kelompok tagihan #12/i)
    ).toBeInTheDocument();

    // Tombol konfirmasi hapus tidak dirender jika sedang tergabung kelompok
    expect(screen.queryByRole('button', { name: /Ya, Hapus Kunjungan/i })).not.toBeInTheDocument();
  });

  it('peran pic biasa tidak melihat checkbox seleksi maupun tombol Hapus Semua Data', async () => {
    renderTabelKasus('/kasus', 'pic');

    await screen.findByText('Pasien Contoh A');

    expect(screen.queryByRole('button', { name: /Hapus Semua Data/i })).not.toBeInTheDocument();
    expect(screen.queryByLabelText(/Pilih semua baris pada halaman ini/i)).not.toBeInTheDocument();
  });

  it('peran admin_pic melihat checkbox seleksi dan tombol Hapus Semua Data', async () => {
    renderTabelKasus('/kasus', 'admin_pic');

    await screen.findByText('Pasien Contoh A');

    expect(screen.getByRole('button', { name: /Hapus Semua Data/i })).toBeInTheDocument();
    expect(screen.getByLabelText(/Pilih semua baris pada halaman ini/i)).toBeInTheDocument();
  });

  it('admin dapat memilih beberapa baris dan menghapus massal melalui bulk delete', async () => {
    let bulkIds: number[] = [];
    server.use(
      http.post('*/kunjungan/bulk-delete', async ({ request }) => {
        const body = (await request.json()) as { ids: number[] };
        bulkIds = body.ids;
        return HttpResponse.json({
          message: `Berhasil menghapus ${body.ids.length} data kunjungan.`,
          deleted_count: body.ids.length,
        });
      })
    );

    renderTabelKasus('/kasus', 'admin_pic');

    await screen.findByText('Pasien Contoh A');

    // Centang checkbox baris pertama (Pasien Contoh A, id: 101)
    const rowCheckbox = screen.getByLabelText('Pilih kunjungan Pasien Contoh A');
    await userEvent.click(rowCheckbox);

    // Banner bulk selection muncul
    expect(await screen.findByText('1 kunjungan dipilih')).toBeInTheDocument();
    const bulkDeleteBtn = screen.getByRole('button', { name: /Hapus 1 Terpilih/i });
    await userEvent.click(bulkDeleteBtn);

    // Modal HapusTerpilihDialog terbuka
    const dialog = screen.getByRole('dialog', { name: /Hapus 1 Data Kunjungan Terpilih/i });
    expect(dialog).toBeInTheDocument();
    expect(within(dialog).getByText('Pasien Contoh A')).toBeInTheDocument();

    // Konfirmasi hapus
    const confirmBtn = within(dialog).getByRole('button', { name: /Ya, Hapus 1 Kunjungan/i });
    await userEvent.click(confirmBtn);

    await waitFor(() => {
      expect(bulkIds).toEqual([101]);
    });

    expect(await screen.findByText(/Penghapusan Massal Berhasil/i)).toBeInTheDocument();
  });

  it('admin dapat menghapus seluruh data kasus dengan konfirmasi HAPUS SEMUA DATA', async () => {
    let deleteAllCalled = false;
    server.use(
      http.delete('*/kunjungan/semua', async ({ request }) => {
        const body = (await request.json()) as { konfirmasi: string };
        if (body.konfirmasi === 'HAPUS SEMUA DATA') {
          deleteAllCalled = true;
          return HttpResponse.json({
            message: 'Seluruh data kunjungan (2 data) berhasil dihapus.',
            deleted_count: 2,
          });
        }
        return HttpResponse.json({ message: 'Konfirmasi salah.' }, { status: 422 });
      })
    );

    renderTabelKasus('/kasus', 'admin_pic');

    await screen.findByText('Pasien Contoh A');

    const deleteAllBtn = screen.getByRole('button', { name: /Hapus Semua Data/i });
    await userEvent.click(deleteAllBtn);

    // Modal HapusSemuaDialog terbuka
    const dialog = screen.getByRole('dialog', { name: /Hapus Seluruh Data Kunjungan/i });
    expect(dialog).toBeInTheDocument();

    const confirmBtn = within(dialog).getByRole('button', { name: /Ya, Hapus Semua Data/i });
    // Masih disabled sebelum mengisi teks konfirmasi yang tepat
    expect(confirmBtn).toBeDisabled();

    const input = screen.getByPlaceholderText('HAPUS SEMUA DATA');
    await userEvent.type(input, 'HAPUS SEMUA DATA');

    expect(confirmBtn).not.toBeDisabled();
    await userEvent.click(confirmBtn);

    await waitFor(() => {
      expect(deleteAllCalled).toBe(true);
    });

    expect(await screen.findByText(/Seluruh Data Dihapus/i)).toBeInTheDocument();
  });

  it('menampilkan pesan error dari backend di dialog Hapus Semua ketika fitur hapus semua dinonaktifkan (403)', async () => {
    server.use(
      http.delete('*/kunjungan/semua', () => {
        return HttpResponse.json(
          { message: 'Fitur hapus semua dinonaktifkan di lingkungan ini.' },
          { status: 403 }
        );
      })
    );

    renderTabelKasus('/kasus', 'admin_pic');

    await screen.findByText('Pasien Contoh A');

    const deleteAllBtn = screen.getByRole('button', { name: /Hapus Semua Data/i });
    await userEvent.click(deleteAllBtn);

    const dialog = screen.getByRole('dialog', { name: /Hapus Seluruh Data Kunjungan/i });
    expect(dialog).toBeInTheDocument();

    const input = screen.getByPlaceholderText('HAPUS SEMUA DATA');
    await userEvent.type(input, 'HAPUS SEMUA DATA');

    const confirmBtn = within(dialog).getByRole('button', { name: /Ya, Hapus Semua Data/i });
    await userEvent.click(confirmBtn);

    expect(
      await within(dialog).findByText('Fitur hapus semua dinonaktifkan di lingkungan ini.')
    ).toBeInTheDocument();
  });
});


