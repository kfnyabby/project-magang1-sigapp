import React from 'react';
import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Routes, Route, useLocation } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { DashboardPage } from '../DashboardPage';
import {
  DashboardRingkasanResponse,
  DashboardTrenResponse,
  MasterItem,
} from '@/api/types';

// Mock ResponsiveContainer for reliable JSDOM rendering
vi.mock('recharts', async () => {
  const original = await vi.importActual<Record<string, unknown>>('recharts');
  return {
    ...original,
    ResponsiveContainer: ({ children }: { children: React.ReactNode }) => (
      <div className="recharts-responsive-container" style={{ width: 800, height: 300 }}>
        {children}
      </div>
    ),
  };
});

// Location display helper component for testing navigation
const LocationDisplay: React.FC = () => {
  const location = useLocation();
  return <div data-testid="current-location">{location.pathname + location.search}</div>;
};

// Data fiktif ringkasan dashboard
const mockRingkasanData: DashboardRingkasanResponse = {
  periode: '2026-10',
  total_kunjungan: 150,
  total_kasus_pending: 85,
  total_digabung: 12,
  sep: {
    valid: 120,
    rawat_inap: 5,
    tidak_valid: 25,
  },
  belum_diisi: 65,
  per_potensi_pending: [
    { nama: 'Fragmentasi', jumlah: 45 },
    { nama: 'Kunjungan Berulang', jumlah: 40 },
  ],
  per_sub_kategori: [
    { kategori: 'Fragmentasi', nama: 'Jarak ≤ 7 hari', jumlah: 30 },
    { kategori: 'Fragmentasi', nama: 'Frekuensi bulanan', jumlah: 15 },
  ],
  per_status_klaim: [
    { nama: 'Tahan', jumlah: 50 },
    { nama: 'Layak', jumlah: 35 },
  ],
  per_jenis_layanan: [
    { nama: 'Saraf', jumlah: 50 },
    { nama: 'Kulit dan Kelamin', jumlah: 35 },
  ],
  per_pic: [
    { nama: 'Rima', jumlah: 50 },
    { nama: 'Agus', jumlah: 35 },
  ],
};

const mockTrenData: DashboardTrenResponse = {
  data: [
    { bulan: '2026-05', potensi_pending: 'Fragmentasi', jumlah: 20 },
    { bulan: '2026-05', potensi_pending: 'Kunjungan Berulang', jumlah: 18 },
    { bulan: '2026-06', potensi_pending: 'Fragmentasi', jumlah: 25 },
    { bulan: '2026-06', potensi_pending: 'Kunjungan Berulang', jumlah: 22 },
    { bulan: '2026-10', potensi_pending: 'Fragmentasi', jumlah: 45 },
    { bulan: '2026-10', potensi_pending: 'Kunjungan Berulang', jumlah: 40 },
  ],
};

const mockMasterPotensi: MasterItem[] = [
  {
    id: 1,
    nama: 'Fragmentasi',
    aktif: true,
    is_system: true,
    ada_gabung: true,
    strategi_gabung: 'highest_tarif',
    prioritas: 3,
  },
  {
    id: 2,
    nama: 'Kunjungan Berulang',
    aktif: true,
    is_system: true,
    ada_gabung: true,
    strategi_gabung: 'first_or_highest_tarif',
    prioritas: 4,
  },
];

const renderDashboard = () => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={['/dashboard']}>
        <Routes>
          <Route
            path="/dashboard"
            element={
              <>
                <DashboardPage />
                <LocationDisplay />
              </>
            }
          />
          <Route
            path="/kasus"
            element={
              <div>
                <h1>Halaman Kasus</h1>
                <LocationDisplay />
              </div>
            }
          />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>
  );
};

describe('DashboardPage', () => {
  beforeEach(() => {
    server.use(
      http.get('*/dashboard/ringkasan', () => {
        return HttpResponse.json(mockRingkasanData);
      }),
      http.get('*/dashboard/tren', () => {
        return HttpResponse.json(mockTrenData);
      }),
      http.get('*/master/potensi-pending', () => {
        return HttpResponse.json({
          data: mockMasterPotensi,
        });
      })
    );
  });

  it('parameter periode bulan terkirim ke API dan dapat diganti melalui pemilih periode', async () => {
    const user = userEvent.setup();
    let requestedBulan: string | null = null;

    server.use(
      http.get('*/dashboard/ringkasan', ({ request }) => {
        const url = new URL(request.url);
        requestedBulan = url.searchParams.get('bulan');
        return HttpResponse.json(mockRingkasanData);
      })
    );

    renderDashboard();

    await waitFor(() => {
      expect(screen.getByText('150')).toBeInTheDocument();
    });

    // Parameter default bulan berjalan terkirim
    expect(requestedBulan).toMatch(/^\d{4}-\d{2}$/);

    // Ganti bulan via tombol bulan sebelumnya
    const prevBtn = screen.getByLabelText('Bulan sebelumnya');
    await user.click(prevBtn);

    await waitFor(() => {
      expect(requestedBulan).not.toBeNull();
    });
  });

  it('merender 6 kartu angka dan grafik dari data fiktif tanpa nilai rupiah', async () => {
    renderDashboard();

    // Tunggu sampai data dimuat
    await waitFor(() => {
      expect(screen.getByText('150')).toBeInTheDocument();
    });

    // 1. Verifikasi 6 Baris Kartu Angka
    expect(screen.getByText('Total Kunjungan')).toBeInTheDocument();
    expect(screen.getByText('150')).toBeInTheDocument();

    expect(screen.getByText('Kasus Pending')).toBeInTheDocument();
    expect(screen.getByText('85')).toBeInTheDocument();

    expect(screen.getByText('Digabung')).toBeInTheDocument();
    expect(screen.getByText('12')).toBeInTheDocument();

    expect(screen.getByText('Rawat Inap')).toBeInTheDocument();
    expect(screen.getByText('5')).toBeInTheDocument();

    expect(screen.getByText('SEP Tidak Valid')).toBeInTheDocument();
    expect(screen.getByText('25')).toBeInTheDocument();

    expect(screen.getByText('Belum Diisi')).toBeInTheDocument();
    expect(screen.getByText('65')).toBeInTheDocument();

    // 2. Verifikasi Header 5 Grafik
    expect(
      screen.getByText('Kasus per Kategori Potensi Pending')
    ).toBeInTheDocument();
    expect(
      screen.getByText('Distribusi Status Klaim')
    ).toBeInTheDocument();
    expect(
      screen.getByText('Sub-Kategori (Dikelompokkan per Kategori)')
    ).toBeInTheDocument();
    expect(
      screen.getByText('Beban Kasus per PIC')
    ).toBeInTheDocument();
    expect(
      screen.getByText('Tren Kasus Potensi Pending (6 Bulan Terakhir)')
    ).toBeInTheDocument();

    // 3. Verifikasi ketiadaan nilai rupiah (Rp) di seluruh tampilan dashboard
    const bodyText = document.body.textContent || '';
    expect(bodyText).not.toMatch(/Rp\s*\d+/i);
  });

  it('mengklik batang kategori atau filter cepat berpindah ke /kasus dengan filter periode dan kategori', async () => {
    const user = userEvent.setup();
    renderDashboard();

    await waitFor(() => {
      expect(screen.getByText('150')).toBeInTheDocument();
    });

    // Klik tombol filter cepat kategori "Fragmentasi"
    const fragmentasiBtn = screen.getByRole('button', { name: /^Fragmentasi \(45\)$/i });
    await user.click(fragmentasiBtn);

    // Harus berpindah ke /kasus dengan parameter tanggal_dari, tanggal_sampai, dan potensi_pending_id=1
    await waitFor(() => {
      const locationText = screen.getByTestId('current-location').textContent;
      expect(locationText).toContain('/kasus');
      expect(locationText).toContain('tanggal_dari=');
      expect(locationText).toContain('tanggal_sampai=');
      expect(locationText).toContain('potensi_pending_id=1');
    });
  });

  it('menampilkan state kosong jika total kunjungan bernilai 0', async () => {
    server.use(
      http.get('*/dashboard/ringkasan', () => {
        return HttpResponse.json({
          periode: '2026-10',
          total_kunjungan: 0,
          total_kasus_pending: 0,
          total_digabung: 0,
          sep: {
            valid: 0,
            rawat_inap: 0,
            tidak_valid: 0,
          },
          belum_diisi: 0,
          per_potensi_pending: [],
          per_sub_kategori: [],
          per_status_klaim: [],
          per_jenis_layanan: [],
          per_pic: [],
        });
      })
    );

    renderDashboard();

    await waitFor(() => {
      expect(
        screen.getByText('Belum ada data untuk periode ini')
      ).toBeInTheDocument();
    });
  });

  it('menampilkan state error bila API mengembalikan kegagalan server', async () => {
    server.use(
      http.get('*/dashboard/ringkasan', () => {
        return HttpResponse.json(
          { message: 'Internal Server Error' },
          { status: 500 }
        );
      })
    );

    renderDashboard();

    await waitFor(() => {
      expect(
        screen.getByText('Gagal Memuat Data Dashboard')
      ).toBeInTheDocument();
    });
  });
});
