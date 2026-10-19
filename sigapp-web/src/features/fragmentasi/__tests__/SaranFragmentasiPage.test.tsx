import { describe, it, expect, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { SaranFragmentasiPage } from '../SaranFragmentasiPage';
import { ToastProvider } from '@/components/ui/Toast';
import { SaranFragmentasiResponse, MasterItem } from '@/api/types';

const mockSaranResponse: SaranFragmentasiResponse = {
  data: [
    {
      no_rm: '000000123',
      nama_pasien: 'Pasien Contoh A',
      jenis: 'jarak_7_hari',
      sub_kategori_saran: {
        id: 10,
        nama: 'Jarak ≤ 7 hari',
      },
      kunjungan: [
        {
          id: 11,
          tgl_registrasi: '2026-10-02 10:05',
          jenis_layanan: 'Saraf',
          no_sep: '0205R0121026V000401',
          tarif: null,
        },
        {
          id: 12,
          tgl_registrasi: '2026-10-06 17:35',
          jenis_layanan: 'Kulit dan Kelamin',
          no_sep: '0205R0121026V000561',
          tarif: null,
        },
      ],
    },
    {
      no_rm: '000000812',
      nama_pasien: 'Pasien Contoh H',
      jenis: 'frekuensi_bulanan',
      sub_kategori_saran: {
        id: 11,
        nama: 'Frekuensi bulanan',
      },
      kunjungan_ke_3_dst: [33],
      kunjungan: [
        {
          id: 31,
          tgl_registrasi: '2026-10-04 09:00',
          jenis_layanan: 'THT',
          no_sep: '0205R0121026V000610',
          tarif: null,
        },
        {
          id: 32,
          tgl_registrasi: '2026-10-11 09:30',
          jenis_layanan: 'THT',
          no_sep: '0205R0121026V000744',
          tarif: null,
        },
        {
          id: 33,
          tgl_registrasi: '2026-10-25 10:10',
          jenis_layanan: 'Mata',
          no_sep: '0205R0121026V000920',
          tarif: null,
        },
      ],
    },
  ],
  dikecualikan: {
    jenis_layanan: 201,
    sep_sama: 0,
    rawat_inap: 0,
    sudah_tergabung: 0,
  },
};

const mockMasterPotensi: MasterItem[] = [
  {
    id: 3,
    nama: 'Fragmentasi',
    aktif: true,
    is_system: true,
    ada_gabung: true,
    strategi_gabung: 'highest_tarif',
    prioritas: 3,
  },
];

const renderSaranPage = () => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <SaranFragmentasiPage />
      </ToastProvider>
    </QueryClientProvider>
  );
};

describe('SaranFragmentasiPage', () => {
  beforeEach(() => {
    server.use(
      http.get('*/master/potensi-pending', () => {
        return HttpResponse.json({
          data: mockMasterPotensi,
        });
      })
    );
  });

  it('saran tanpa tanggal tidak memanggil API dan menampilkan pesan validasi', async () => {
    const user = userEvent.setup();
    let apiCalled = false;

    server.use(
      http.get('*/saran-fragmentasi', () => {
        apiCalled = true;
        return HttpResponse.json(mockSaranResponse);
      })
    );

    renderSaranPage();

    // Halaman awal dalam keadaan belum dicari
    expect(screen.getByText('Cari Saran Fragmentasi')).toBeInTheDocument();
    expect(
      screen.getByText(/Hanya saran: PIC yang memutuskan. Rentang tanggal wajib diisi./i)
    ).toBeInTheDocument();

    // Klik tombol "Cari saran" tanpa mengisi tanggal
    const searchBtn = screen.getByRole('button', { name: /Cari saran/i });
    await user.click(searchBtn);

    // API tidak boleh dipanggil dan pesan validasi tanggal muncul
    expect(apiCalled).toBe(false);
    expect(screen.getByText('Rentang tanggal wajib diisi.')).toBeInTheDocument();
  });

  it('menampilkan pesan penolakan batas 422 bila rentang tanggal melebihi batas backend', async () => {
    const user = userEvent.setup();

    server.use(
      http.get('*/saran-fragmentasi', () => {
        return HttpResponse.json(
          {
            message: 'Rentang tanggal maksimal 92 hari.',
            errors: {
              tanggal_sampai: ['Rentang tanggal maksimal 92 hari.'],
            },
          },
          { status: 422 }
        );
      })
    );

    renderSaranPage();

    // Isi tanggal dengan rentang besar
    const inputDari = screen.getByLabelText('Tanggal Dari');
    const inputSampai = screen.getByLabelText('Tanggal Sampai');
    await user.type(inputDari, '2026-01-01');
    await user.type(inputSampai, '2026-06-01');

    await user.click(screen.getByRole('button', { name: /Cari saran/i }));

    // Tampilkan pesan error batas dari backend
    await waitFor(() => {
      expect(
        screen.getByText('Rentang tanggal maksimal 92 hari.')
      ).toBeInTheDocument();
    });
  });

  it('berhasil memuat saran fragmentasi: metrik dikecualikan, kartu pasien, badge, dan tanda frekuensi ke-3', async () => {
    const user = userEvent.setup();

    server.use(
      http.get('*/saran-fragmentasi', () => {
        return HttpResponse.json(mockSaranResponse);
      })
    );

    renderSaranPage();

    const inputDari = screen.getByLabelText('Tanggal Dari');
    const inputSampai = screen.getByLabelText('Tanggal Sampai');
    await user.type(inputDari, '2026-10-01');
    await user.type(inputSampai, '2026-10-31');

    await user.click(screen.getByRole('button', { name: /Cari saran/i }));

    // Tunggu hasil tampil
    await waitFor(() => {
      expect(screen.getByText('Pasien Contoh A')).toBeInTheDocument();
    });

    // 1. Ringkasan dikecualikan
    expect(screen.getByText(/Poli rutin\/rehab dikecualikan: 201/i)).toBeInTheDocument();
    expect(screen.getByText(/SEP sama: 0/i)).toBeInTheDocument();
    expect(screen.getByText(/Rawat inap: 0/i)).toBeInTheDocument();
    expect(screen.getByText(/Sudah tergabung: 0/i)).toBeInTheDocument();

    // 2. Pasien Contoh A (Jarak <= 7 hari)
    expect(screen.getByText('Jarak ≤ 7 hari')).toBeInTheDocument();
    expect(screen.getByText('000000123')).toBeInTheDocument();
    expect(screen.getByText('Saraf')).toBeInTheDocument();
    expect(screen.getByText('Kulit dan Kelamin')).toBeInTheDocument();

    // 3. Pasien Contoh H (Frekuensi bulanan)
    expect(screen.getByText('Pasien Contoh H')).toBeInTheDocument();
    expect(screen.getByText('Frekuensi bulanan · kunjungan ke-3')).toBeInTheDocument();
    // Kunjungan ke-3 ditandai (ke-3)
    expect(screen.getByText('(ke-3)')).toBeInTheDocument();
  });

  it('tombol "Buat kelompok" pada kartu membuka dialog gabung dengan kunjungan terpilih dan kategori Fragmentasi terisi', async () => {
    const user = userEvent.setup();

    server.use(
      http.get('*/saran-fragmentasi', () => {
        return HttpResponse.json(mockSaranResponse);
      }),
      http.get('*/kunjungan/11/riwayat-pasien', () => {
        return HttpResponse.json({
          no_rm: '000000123',
          nama_pasien: 'Pasien Contoh A',
          data: [
            {
              id: 11,
              tgl_registrasi: '2026-10-02 10:05',
              jenis_layanan: 'Saraf',
              no_sep: '0205R0121026V000401',
              sep_jenis: 'valid',
              sep_efektif: 'valid',
              status_klaim: 'Tahan',
              kelompok_id: null,
            },
            {
              id: 12,
              tgl_registrasi: '2026-10-06 17:35',
              jenis_layanan: 'Kulit dan Kelamin',
              no_sep: '0205R0121026V000561',
              sep_jenis: 'valid',
              sep_efektif: 'valid',
              status_klaim: 'Tahan',
              kelompok_id: null,
            },
          ],
        });
      })
    );

    renderSaranPage();

    const inputDari = screen.getByLabelText('Tanggal Dari');
    const inputSampai = screen.getByLabelText('Tanggal Sampai');
    await user.type(inputDari, '2026-10-01');
    await user.type(inputSampai, '2026-10-31');

    await user.click(screen.getByRole('button', { name: /Cari saran/i }));

    await waitFor(() => {
      expect(screen.getByText('Pasien Contoh A')).toBeInTheDocument();
    });

    // Klik tombol "Buat kelompok" pada kartu Pasien Contoh A
    const buatKelompokButtons = screen.getAllByRole('button', { name: /Buat kelompok/i });
    await user.click(buatKelompokButtons[0]);

    // Dialog Gabung Tagihan terbuka
    await waitFor(() => {
      expect(screen.getByText('Gabungkan tagihan')).toBeInTheDocument();
    });

    // Kunjungan 11 dan 12 terpilih secara otomatis
    expect(screen.getByText('2 terpilih')).toBeInTheDocument();

    // Maju ke Langkah 2
    const nextBtn = screen.getByRole('button', { name: /Lanjut ke Kategori/i });
    await user.click(nextBtn);

    // Kategori "Fragmentasi" terisi secara otomatis dan hint sub-kategori muncul
    const kategoriSelect = screen.getByLabelText(/Kategori/i) as HTMLSelectElement;
    expect(kategoriSelect.value).toBe('3'); // Fragmentasi id = 3
    expect(screen.getByText('Jarak ≤ 7 hari')).toBeInTheDocument();
  });
});
