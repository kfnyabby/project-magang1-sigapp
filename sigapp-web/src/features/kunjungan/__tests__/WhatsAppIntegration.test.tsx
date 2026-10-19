import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { TabelKasusPage } from '../TabelKasusPage';
import { EditKasusDrawer } from '../EditKasusDrawer';
import { UserDialog } from '@/features/admin/components/UserDialog';
import { AuthProvider } from '@/context/AuthContext';
import { ToastProvider } from '@/components/ui/Toast';
import { setToken, setStoredUser } from '@/lib/auth';
import { buildWhatsAppUrl, buildPicMessage } from '@/lib/whatsapp';
import { Kunjungan } from '@/api/types';

describe('TAHAP F8: WhatsApp Integration & Privacy Tests', () => {
  let queryClient: QueryClient;

  beforeEach(() => {
    queryClient = new QueryClient({
      defaultOptions: {
        queries: { retry: false, gcTime: 0 },
      },
    });

    setToken('token-f8-test');
    setStoredUser({
      id: 1,
      name: 'Rima PIC',
      role: 'admin_pic',
    });
  });

  const renderWithProviders = (ui: React.ReactElement) => {
    return render(
      <QueryClientProvider client={queryClient}>
        <AuthProvider>
          <ToastProvider>
            <MemoryRouter initialEntries={['/kasus']}>{ui}</MemoryRouter>
          </ToastProvider>
        </AuthProvider>
      </QueryClientProvider>
    );
  };

  it('1. buildWhatsAppUrl dan buildPicMessage membentuk tautan wa.me dan pesan tanpa data pasien', () => {
    const namaPic = 'Budi';
    const namaPengirim = 'Rima';

    const pesan = buildPicMessage(namaPic, namaPengirim);
    expect(pesan).toBe(
      'Halo Budi, saya Rima dari SIGAPP. Mohon dibantu tindak lanjut kasus potensi pending yang tercatat atas nama Anda.'
    );

    // Pastikan tidak ada data pasien
    expect(pesan).not.toContain('RM');
    expect(pesan).not.toContain('SEP');
    expect(pesan).not.toContain('Pasien');

    const url = buildWhatsAppUrl('6281234567890', pesan);
    expect(url).toBe(
      `https://wa.me/6281234567890?text=${encodeURIComponent(pesan)}`
    );

    // Pembersihan nomor non-digit
    const urlFromFormatted = buildWhatsAppUrl('+62 812-3456-7890', pesan);
    expect(urlFromFormatted).toBe(
      `https://wa.me/6281234567890?text=${encodeURIComponent(pesan)}`
    );
  });

  it('2. TabelKasusPage: render tautan WhatsApp bila PIC punya nomor dan bukan user login; klik tidak membuka drawer', async () => {
    // Current user logged in is ID 1 ('Rima PIC')
    const mockVisits: Kunjungan[] = [
      {
        id: 101,
        id_kunjungan_simrs: 1001,
        tgl_registrasi: '2026-10-10 10:00',
        no_rm: 'RM001',
        nama_pasien: 'Pasien A',
        jenis_layanan: { id: 1, nama: 'Poli Gigi', exclude_fragmentasi: false },
        no_sep: '0205R0121026V000101',
        sep_valid: true,
        sep_jenis: 'valid',
        sep_override: null,
        sep_bersama: { jumlah_kunjungan: 1 },
        potensi_pending: null,
        sub_kategori: null,
        kendala: null,
        tindak_lanjut: null,
        status_kendala: null,
        status_klaim: null,
        pic: { id: 2, name: 'Budi PIC', no_whatsapp: '6281299887766' },
        kelompok_id: null,
        peran_gabung: null,
        tarif: null,
        version: 1,
      },
      {
        id: 102,
        id_kunjungan_simrs: 1002,
        tgl_registrasi: '2026-10-10 11:00',
        no_rm: 'RM002',
        nama_pasien: 'Pasien B',
        jenis_layanan: { id: 2, nama: 'Poli Mata', exclude_fragmentasi: false },
        no_sep: '0205R0121026V000102',
        sep_valid: true,
        sep_jenis: 'valid',
        sep_override: null,
        sep_bersama: { jumlah_kunjungan: 1 },
        potensi_pending: null,
        sub_kategori: null,
        kendala: null,
        tindak_lanjut: null,
        status_kendala: null,
        status_klaim: null,
        pic: { id: 3, name: 'Siti PIC', no_whatsapp: null },
        kelompok_id: null,
        peran_gabung: null,
        tarif: null,
        version: 1,
      },
      {
        id: 103,
        id_kunjungan_simrs: 1003,
        tgl_registrasi: '2026-10-10 12:00',
        no_rm: 'RM003',
        nama_pasien: 'Pasien C',
        jenis_layanan: { id: 1, nama: 'Poli Gigi', exclude_fragmentasi: false },
        no_sep: '0205R0121026V000103',
        sep_valid: true,
        sep_jenis: 'valid',
        sep_override: null,
        sep_bersama: { jumlah_kunjungan: 1 },
        potensi_pending: null,
        sub_kategori: null,
        kendala: null,
        tindak_lanjut: null,
        status_kendala: null,
        status_klaim: null,
        pic: { id: 1, name: 'Rima PIC', no_whatsapp: '628111222333' },
        kelompok_id: null,
        peran_gabung: null,
        tarif: null,
        version: 1,
      },
    ];

    server.use(
      http.get('*/api/kunjungan', () => {
        return HttpResponse.json({
          data: mockVisits,
          meta: { current_page: 1, per_page: 50, total: 3 },
        });
      }),
      http.get('*/api/master/jenis-layanan', () => HttpResponse.json({ data: [] })),
      http.get('*/api/master/potensi-pending', () => HttpResponse.json({ data: [] })),
      http.get('*/api/master/sub-kategori', () => HttpResponse.json({ data: [] })),
      http.get('*/api/master/status-klaim', () => HttpResponse.json({ data: [] })),
      http.get('*/api/master/status-kendala', () => HttpResponse.json({ data: [] })),
      http.get('*/api/users/options', () => HttpResponse.json({ data: [] }))
    );

    renderWithProviders(<TabelKasusPage />);

    // 1. Baris 1: PIC Budi (nomor ada, bukan user sendiri) -> ada tautan <a>
    const waLinkBudi = await screen.findByRole('link', { name: /Chat WhatsApp Budi PIC/i });
    expect(waLinkBudi).toBeInTheDocument();
    expect(waLinkBudi).toHaveAttribute('target', '_blank');
    expect(waLinkBudi).toHaveAttribute('rel', 'noopener noreferrer');
    expect(waLinkBudi.getAttribute('href')).toContain('https://wa.me/6281299887766?text=');

    // 2. Baris 2: PIC Siti (nomor null) -> teks biasa dengan title
    const sitiText = screen.getByText('Siti PIC');
    expect(sitiText.tagName.toLowerCase()).toBe('span');
    expect(sitiText).toHaveAttribute('title', 'Nomor WhatsApp belum diisi');

    // 3. Baris 3: PIC Rima (user login sendiri) -> teks biasa tanpa tautan WA
    const rimaTexts = screen.getAllByText('Rima PIC');
    const rimaPicCell = rimaTexts.find((el) => el.closest('td'));
    expect(rimaPicCell).toBeDefined();
    expect(rimaPicCell?.tagName.toLowerCase()).toBe('span');
    expect(rimaPicCell?.closest('a')).toBeNull();

    // 4. Klik link WA tidak boleh membuka drawer edit (stopPropagation)
    await userEvent.click(waLinkBudi);
    expect(screen.queryByText(/Edit Kunjungan Pasien/i)).not.toBeInTheDocument();
  });

  it('3. EditKasusDrawer: menampilkan tautan Chat WhatsApp di bawah pilihan PIC', async () => {
    const mockKunjunganDetail: Kunjungan = {
      id: 201,
      id_kunjungan_simrs: 2001,
      tgl_registrasi: '2026-10-12 08:30',
      no_rm: 'RM201',
      nama_pasien: 'Pasien Detail',
      jenis_layanan: { id: 1, nama: 'Poli Umum', exclude_fragmentasi: false },
      no_sep: '0205R0121026V000201',
      sep_valid: true,
      sep_jenis: 'valid',
      sep_override: null,
      sep_bersama: { jumlah_kunjungan: 1 },
      potensi_pending: null,
      sub_kategori: null,
      kendala: null,
      tindak_lanjut: null,
      status_kendala: null,
      status_klaim: null,
      pic: { id: 2, name: 'Budi PIC', no_whatsapp: '6281299887766' },
      kelompok_id: null,
      peran_gabung: null,
      tarif: null,
      version: 1,
    };

    server.use(
      http.get('*/api/kunjungan/201', () => HttpResponse.json(mockKunjunganDetail)),
      http.get('*/api/master/potensi-pending', () => HttpResponse.json({ data: [] })),
      http.get('*/api/master/sub-kategori', () => HttpResponse.json({ data: [] })),
      http.get('*/api/master/status-klaim', () => HttpResponse.json({ data: [] })),
      http.get('*/api/master/status-kendala', () => HttpResponse.json({ data: [] })),
      http.get('*/api/users/options', () =>
        HttpResponse.json({
          data: [
            { id: 1, name: 'Rima PIC', no_whatsapp: '628111222333' },
            { id: 2, name: 'Budi PIC', no_whatsapp: '6281299887766' },
          ],
        })
      )
    );

    renderWithProviders(
      <EditKasusDrawer
        isOpen={true}
        onClose={vi.fn()}
        kunjunganId={201}
      />
    );

    const drawerWaLink = await screen.findByRole('link', { name: /Chat WhatsApp Budi PIC/i });
    expect(drawerWaLink).toBeInTheDocument();
    expect(drawerWaLink).toHaveAttribute('target', '_blank');
    expect(drawerWaLink).toHaveAttribute('rel', 'noopener noreferrer');
    expect(drawerWaLink.getAttribute('href')).toContain('https://wa.me/6281299887766?text=');
  });

  it('4. UserDialog: field No. WhatsApp memiliki helper text dan memetakan error 422', async () => {
    renderWithProviders(
      <UserDialog
        isOpen={true}
        onClose={vi.fn()}
        userToEdit={null}
        onSuccess={vi.fn()}
      />
    );

    // Cek label dan helper text
    expect(screen.getByLabelText(/No\. WhatsApp/i)).toBeInTheDocument();
    expect(
      screen.getByText(
        'Contoh: 0812-3456-7890. Dipakai agar rekan dapat menghubungi PIC lewat tombol nama.'
      )
    ).toBeInTheDocument();

    // Mock penolakan 422 dari backend
    server.use(
      http.post('*/api/users', () => {
        return HttpResponse.json(
          {
            message: 'The given data was invalid.',
            errors: {
              no_whatsapp: ['Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890'],
            },
          },
          { status: 422 }
        );
      })
    );

    await userEvent.type(screen.getByLabelText(/Nama Lengkap/i), 'Dokter Test');
    await userEvent.type(screen.getByLabelText(/Username Login/i), 'doktest');
    await userEvent.type(screen.getByLabelText(/Password/i), 'secret123');
    await userEvent.type(screen.getByLabelText(/No\. WhatsApp/i), '021123456');

    await userEvent.click(screen.getByRole('button', { name: /Buat Akun/i }));

    expect(
      await screen.findByText('Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890')
    ).toBeInTheDocument();
  });
});
