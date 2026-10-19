import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { GabungTagihanDialog } from '../GabungTagihanDialog';
import { ToastProvider } from '@/components/ui/Toast';
import { RiwayatPasienResponse, MasterItem } from '@/api/types';

const mockRiwayatPasien: RiwayatPasienResponse = {
  no_rm: '000000123',
  nama_pasien: 'Pasien Contoh Sintetis',
  data: [
    {
      id: 101,
      tgl_registrasi: '2026-10-02 10:05',
      jenis_layanan: 'Saraf',
      no_sep: '0205R0121026V000101',
      sep_jenis: 'valid',
      sep_efektif: 'valid',
      status_klaim: 'Tahan',
      kelompok_id: null,
      tarif: 150000,
    },
    {
      id: 102,
      tgl_registrasi: '2026-10-06 17:35',
      jenis_layanan: 'Kulit dan Kelamin',
      no_sep: '0205R0121026V000102',
      sep_jenis: 'valid',
      sep_efektif: 'valid',
      status_klaim: 'Tahan',
      kelompok_id: null,
      tarif: 300000,
    },
    {
      id: 103,
      tgl_registrasi: '2026-10-08 09:00',
      jenis_layanan: 'THT',
      no_sep: '0205R0121026V000103',
      sep_jenis: 'valid',
      sep_efektif: 'valid',
      status_klaim: 'Digabung',
      kelompok_id: 88,
      tarif: null,
    },
    {
      id: 104,
      tgl_registrasi: '2026-10-10 11:00',
      jenis_layanan: 'Bedah',
      no_sep: 'PASIENRAWATINAP123',
      sep_jenis: 'rawat_inap',
      sep_efektif: 'rawat_inap',
      status_klaim: 'Tahan',
      kelompok_id: null,
      tarif: 500000,
    },
    {
      id: 105,
      tgl_registrasi: '2026-10-12 14:00',
      jenis_layanan: 'Mata',
      no_sep: '0205R0121026V000101', // Sama dengan kunjungan 101
      sep_jenis: 'valid',
      sep_efektif: 'valid',
      status_klaim: 'Tahan',
      kelompok_id: null,
      tarif: 200000,
    },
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
  {
    id: 3,
    nama: 'Pre Operasi',
    aktif: true,
    is_system: true,
    ada_gabung: true,
    strategi_gabung: 'latest_tindakan',
    prioritas: 1,
  },
  {
    id: 4,
    nama: 'Maladministrasi',
    aktif: true,
    is_system: true,
    ada_gabung: false,
    strategi_gabung: null,
    prioritas: 5,
  },
];

const renderDialog = (props: {
  initialVisitId?: number;
  initialSelectedIds?: number[];
  initialKategoriId?: number;
  onSuccess?: (id: number) => void;
  onClose?: () => void;
} = {}) => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <GabungTagihanDialog
          isOpen={true}
          onClose={props.onClose || vi.fn()}
          initialVisitId={props.initialVisitId ?? 101}
          initialSelectedIds={props.initialSelectedIds}
          initialKategoriId={props.initialKategoriId}
          onSuccess={props.onSuccess}
        />
      </ToastProvider>
    </QueryClientProvider>
  );
};

describe('GabungTagihanDialog', () => {
  beforeEach(() => {
    server.use(
      http.get('*/kunjungan/:id/riwayat-pasien', () => {
        return HttpResponse.json(mockRiwayatPasien);
      }),
      http.get('*/master/potensi-pending', () => {
        return HttpResponse.json({
          data: mockMasterPotensi,
        });
      })
    );
  });

  it('Langkah 1: menonaktifkan kunjungan ber-kelompok, ber-SEP rawat inap, atau SEP valid sama dengan alasan jelas', async () => {
    const user = userEvent.setup();
    renderDialog({ initialVisitId: 101 });

    // Tunggu data riwayat pasien tampil
    await waitFor(() => {
      expect(screen.getByText('Pasien Contoh Sintetis')).toBeInTheDocument();
    });

    // Kunjungan 103 (sudah tergabung di kelompok #88)
    expect(
      screen.getByText(/sudah tergabung di kelompok #88/i)
    ).toBeInTheDocument();

    // Kunjungan 104 (SEP Rawat Inap)
    expect(
      screen.getByText(/SEP Rawat Inap/i)
    ).toBeInTheDocument();

    // Kunjungan 101 terpilih secara default karena merupakan initialVisitId
    // Kunjungan 105 berbagi SEP valid yang sama dengan 101 ('0205R0121026V000101')
    expect(
      screen.getByText(/No\. SEP sama.*dengan kunjungan terpilih/i)
    ).toBeInTheDocument();

    // Tombol Lanjut dinonaktifkan bila belum memilih minimal 2 kunjungan
    const nextBtn = screen.getByRole('button', { name: /Lanjut ke Kategori/i });
    expect(nextBtn).toBeDisabled();

    // Pilih kunjungan 102
    const checkbox102 = screen.getByLabelText(/Pilih kunjungan tanggal 2026-10-06 17:35/i);
    await user.click(checkbox102);

    // Sekarang 2 kunjungan terpilih, tombol Lanjut aktif
    expect(nextBtn).not.toBeDisabled();
  });

  it('Langkah 2: validasi alasan pemilihan utama sesuai strategi kategori (first_or_highest_tarif & highest_tarif)', async () => {
    const user = userEvent.setup();
    renderDialog({
      initialVisitId: 101,
      initialSelectedIds: [101, 102],
    });

    await waitFor(() => {
      expect(screen.getByText('Pasien Contoh Sintetis')).toBeInTheDocument();
    });

    // Pindah ke Langkah 2
    const nextBtnStep1 = screen.getByRole('button', { name: /Lanjut ke Kategori/i });
    await user.click(nextBtnStep1);

    // Langkah 2 terbuka
    expect(screen.getByText(/Kunjungan utama \(yang ditagihkan\)/i)).toBeInTheDocument();

    // 1. Pilih kategori Kunjungan Berulang (first_or_highest_tarif)
    const categorySelect = screen.getByLabelText(/Kategori/i);
    await user.selectOptions(categorySelect, '2'); // Kunjungan Berulang

    expect(
      screen.getByText(/Strategi: utama = kunjungan pertama atau yang bertarif tertinggi/i)
    ).toBeInTheDocument();

    // Secara default, kunjungan pertama (101 - 02 Okt) terpilih dan berlabel "Pertama"
    expect(screen.getByText('Pertama')).toBeInTheDocument();
    // Pada kunjungan pertama, alasan adalah opsional
    expect(screen.getByText('(opsional)')).toBeInTheDocument();

    // Pilih kunjungan 102 (bukan yang pertama)
    const radio102 = screen.getByLabelText(/Pilih utama 2026-10-06 17:35/i);
    await user.click(radio102);

    // Alasan sekarang menjadi *wajib
    expect(screen.getByText('*wajib')).toBeInTheDocument();

    // Coba klik tombol "Lanjut ke Konfirmasi" tanpa mengisi alasan
    const nextBtnStep2 = screen.getByRole('button', { name: /Gabungkan.*kunjungan/i });
    await user.click(nextBtnStep2);

    // Harus muncul pesan validasi
    expect(
      screen.getByText(/Alasan pemilihan kunjungan utama wajib diisi/i)
    ).toBeInTheDocument();

    // Isi alasan kurang dari 5 karakter
    const alasanInput = screen.getByLabelText(/Alasan memilih kunjungan utama/i);
    await user.type(alasanInput, 'test');
    await user.click(nextBtnStep2);
    expect(screen.getByText(/minimal 5 karakter/i)).toBeInTheDocument();

    // Isi alasan valid
    await user.clear(alasanInput);
    await user.type(alasanInput, 'Tarif tindakan USG lebih tinggi dari kunjungan pertama.');
    await user.click(nextBtnStep2);

    // Berhasil maju ke Langkah 3 Konfirmasi
    expect(screen.getByText(/Ringkasan Penggabungan Tagihan/i)).toBeInTheDocument();
  });

  it('Langkah 3: menangani penolakan 409 (sudah tergabung) dan 422 (konflik prioritas)', async () => {
    const user = userEvent.setup();

    // Simulasikan 409 conflict dari backend
    server.use(
      http.post('*/kelompok-tagihan', () => {
        return HttpResponse.json(
          { message: 'Kunjungan 102 sudah tergabung di kelompok lain.' },
          { status: 409 }
        );
      })
    );

    renderDialog({
      initialVisitId: 101,
      initialSelectedIds: [101, 102],
      initialKategoriId: 2, // Kunjungan Berulang
    });

    await waitFor(() => {
      expect(screen.getByText('Pasien Contoh Sintetis')).toBeInTheDocument();
    });

    // Langkah 1 -> Langkah 2
    await user.click(screen.getByRole('button', { name: /Lanjut ke Kategori/i }));

    // Langkah 2 (101 adalah pertama, alasan opsional) -> Langkah 3
    await user.click(screen.getByRole('button', { name: /Gabungkan.*kunjungan/i }));

    // Langkah 3: Klik Konfirmasi penggabungan
    const submitBtn = screen.getByRole('button', { name: /Konfirmasi penggabungan/i });
    await user.click(submitBtn);

    // Pesan error 409 harus dipetakan ke banner
    await waitFor(() => {
      expect(
        screen.getByText('Kunjungan 102 sudah tergabung di kelompok lain.')
      ).toBeInTheDocument();
    });

    // Simulasikan 422 conflict prioritas dari backend
    server.use(
      http.post('*/kelompok-tagihan', () => {
        return HttpResponse.json(
          {
            message:
              'Kunjungan 102 berkategori Pre Operasi (prioritas lebih tinggi). Lengkapi dan ajukan sendiri.',
          },
          { status: 422 }
        );
      })
    );

    await user.click(submitBtn);

    await waitFor(() => {
      expect(
        screen.getByText(/prioritas lebih tinggi.*Lengkapi dan ajukan sendiri/i)
      ).toBeInTheDocument();
    });
  });

  it('Langkah 3: sukses POST /kelompok-tagihan memanggil onSuccess', async () => {
    const user = userEvent.setup();
    const onSuccess = vi.fn();

    server.use(
      http.post('*/kelompok-tagihan', () => {
        return HttpResponse.json(
          {
            id: 99,
            potensi_pending: 'Kunjungan Berulang',
            kunjungan_utama_id: 101,
            anggota: [
              { id: 101, peran_gabung: 'utama' },
              { id: 102, peran_gabung: 'digabung' },
            ],
          },
          { status: 201 }
        );
      })
    );

    renderDialog({
      initialVisitId: 101,
      initialSelectedIds: [101, 102],
      initialKategoriId: 2,
      onSuccess,
    });

    await waitFor(() => {
      expect(screen.getByText('Pasien Contoh Sintetis')).toBeInTheDocument();
    });

    await user.click(screen.getByRole('button', { name: /Lanjut ke Kategori/i }));
    await user.click(screen.getByRole('button', { name: /Gabungkan.*kunjungan/i }));
    await user.click(screen.getByRole('button', { name: /Konfirmasi penggabungan/i }));

    await waitFor(() => {
      expect(onSuccess).toHaveBeenCalledWith(99);
    });
  });
});
