import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { DetailKelompokDialog } from '../DetailKelompokDialog';
import { ToastProvider } from '@/components/ui/Toast';
import { KelompokTagihanDetail } from '@/api/types';

const mockKelompokDetail: KelompokTagihanDetail = {
  id: 12,
  potensi_pending: 'Fragmentasi',
  potensi_pending_id: 1,
  strategi_gabung: 'highest_tarif',
  penjelasan_strategi: 'Kunjungan utama adalah kunjungan bertarif tertinggi; alasan pemilihan wajib diisi.',
  kunjungan_utama_id: 101,
  alasan_pemilihan_utama: 'Tarif lebih tinggi.',
  catatan: 'Catatan internal PIC',
  dibuat_oleh: 'Rima',
  created_at: '2026-10-22 10:00:00',
  updated_at: '2026-10-22 10:00:00',
  jumlah_anggota: 2,
  tanggal_awal: '2026-10-02',
  tanggal_akhir: '2026-10-06',
  kelompok: {
    id: 12,
    potensi_pending: {
      id: 1,
      nama: 'Fragmentasi',
      prioritas: 3,
    },
    strategi_gabung: 'highest_tarif',
    penjelasan_strategi: 'Kunjungan utama adalah kunjungan bertarif tertinggi; alasan pemilihan wajib diisi.',
    kunjungan_utama_id: 101,
    alasan_pemilihan_utama: 'Tarif lebih tinggi.',
    catatan: 'Catatan internal PIC',
    dibuat_oleh: 'Rima',
    created_at: '2026-10-22 10:00:00',
    updated_at: '2026-10-22 10:00:00',
    jumlah_anggota: 2,
    tanggal_awal: '2026-10-02',
    tanggal_akhir: '2026-10-06',
  },
  anggota: [
    {
      id: 101,
      peran_gabung: 'utama',
      no_rm: 'RM100101',
      nama_pasien: 'Pasien Contoh A',
      jenis_layanan: 'Saraf',
      dpjp: 'dr. Budi Sp.S',
      no_sep: '0123R0012345V000101',
      sep_efektif: 'valid',
      tarif: 500000,
      tgl_registrasi: '2026-10-02 10:05',
      status_klaim: 'Tahan',
      status_klaim_sebelum: 'Belum diverifikasi',
      potensi_pending_sebelum: 'Fragmentasi',
      pic: { id: 2, name: 'Rima' },
    },
    {
      id: 102,
      peran_gabung: 'digabung',
      no_rm: 'RM100101',
      nama_pasien: 'Pasien Contoh A',
      jenis_layanan: 'Kulit dan Kelamin',
      dpjp: 'dr. Ani Sp.KK',
      no_sep: '0123R0012345V000102',
      sep_efektif: 'valid',
      tarif: 250000,
      tgl_registrasi: '2026-10-06 17:35',
      status_klaim: 'Digabung',
      status_klaim_sebelum: 'Tahan',
      potensi_pending_sebelum: 'Fragmentasi',
      pic: { id: 2, name: 'Rima' },
    },
  ],
  riwayat: [
    {
      aksi: 'create',
      user: 'Rima',
      waktu: '2026-10-22 10:00:00',
    },
  ],
};

const renderDetailDialog = (props: {
  kelompokId?: number;
  isOpen?: boolean;
  onClose?: () => void;
  onDissolved?: () => void;
  onUpdated?: () => void;
  onSelectKasus?: (kunjunganId: number) => void;
} = {}) => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>
        <ToastProvider>
          <DetailKelompokDialog
            isOpen={props.isOpen ?? true}
            onClose={props.onClose || vi.fn()}
            kelompokId={props.kelompokId ?? 12}
            onDissolved={props.onDissolved}
            onUpdated={props.onUpdated}
            onSelectKasus={props.onSelectKasus}
          />
        </ToastProvider>
      </MemoryRouter>
    </QueryClientProvider>
  );
};

describe('DetailKelompokDialog', () => {
  beforeEach(() => {
    server.use(
      http.get('*/kelompok-tagihan/12', () => {
        return HttpResponse.json(mockKelompokDetail);
      })
    );
  });

  it('menampilkan ringkasan kelompok lengkap, tabel anggota lengkap, dan riwayat perubahan', async () => {
    renderDetailDialog({ kelompokId: 12 });

    await screen.findByText('Ringkasan Kelompok Tagihan');

    // 1. Ringkasan Kelompok
    expect(screen.getAllByText(/Fragmentasi/i).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Prioritas 3/i).length).toBeGreaterThan(0);
    expect(screen.getByText(/highest_tarif/i)).toBeInTheDocument();
    expect(screen.getByText(/Kunjungan utama adalah kunjungan bertarif tertinggi/i)).toBeInTheDocument();
    expect(screen.getAllByText(/Tarif lebih tinggi\./i).length).toBeGreaterThan(0);
    expect(screen.getByText(/Catatan internal PIC/i)).toBeInTheDocument();
    expect(screen.getAllByText(/2 kunjungan/i).length).toBeGreaterThan(0);

    // 2. Tabel Anggota
    expect(screen.getAllByText('Pasien Contoh A').length).toBe(2);
    expect(screen.getAllByText('RM100101').length).toBe(2);
    expect(screen.getByText('Saraf')).toBeInTheDocument();
    expect(screen.getByText('dr. Budi Sp.S')).toBeInTheDocument();
    expect(screen.getByText('0123R0012345V000101')).toBeInTheDocument();
    expect(screen.getByText('Kulit dan Kelamin')).toBeInTheDocument();
    expect(screen.getAllByText('Utama').length).toBeGreaterThanOrEqual(1);
    expect(screen.getAllByText('Digabung').length).toBeGreaterThanOrEqual(1);

    // Status klaim sebelum
    expect(screen.getByText(/sebelum: Belum diverifikasi/i)).toBeInTheDocument();

    // 3. Riwayat Perubahan
    expect(screen.getByText('Riwayat Perubahan')).toBeInTheDocument();
    expect(screen.getByText('create')).toBeInTheDocument();

    // 4. Tombol Lihat Kasus
    const lihatKasusBtns = screen.getAllByRole('button', { name: /Lihat kasus/i });
    expect(lihatKasusBtns.length).toBe(2);
  });

  it('mengklik tombol "Lihat kasus" memanggil callback onSelectKasus', async () => {
    const user = userEvent.setup();
    const onSelectKasus = vi.fn();

    renderDetailDialog({ kelompokId: 12, onSelectKasus });

    await screen.findByText('Ringkasan Kelompok Tagihan');

    const lihatKasusBtns = screen.getAllByRole('button', { name: /Lihat kasus/i });
    await user.click(lihatKasusBtns[0]);

    expect(onSelectKasus).toHaveBeenCalledWith(101);
  });

  it('mengubah kunjungan utama memanggil PATCH /kelompok-tagihan/{id}', async () => {
    const user = userEvent.setup();
    const onUpdated = vi.fn();
    let patchPayload: unknown = null;

    server.use(
      http.patch('*/kelompok-tagihan/12', async ({ request }) => {
        patchPayload = await request.json();
        return HttpResponse.json({
          id: 12,
          kunjungan_utama_id: 102,
        });
      })
    );

    renderDetailDialog({ kelompokId: 12, onUpdated });

    await screen.findByText('Ringkasan Kelompok Tagihan');

    // Pilih radio untuk kunjungan 102 sebagai kunjungan utama baru
    const radio102 = screen.getByLabelText(/Pilih utama ID 102/i);
    await user.click(radio102);

    // Tombol simpan perubahan utama muncul
    const saveBtn = screen.getByRole('button', { name: /Simpan perubahan utama/i });
    expect(saveBtn).toBeInTheDocument();

    await user.click(saveBtn);

    await waitFor(() => {
      expect(patchPayload).toEqual({
        kunjungan_utama_id: 102,
        kunjungan_ids: [101, 102],
        alasan_pemilihan_utama: 'Tarif lebih tinggi.',
      });
      expect(onUpdated).toHaveBeenCalled();
    });
  });

  it('urai kelompok dengan konfirmasi memanggil DELETE /kelompok-tagihan/{id}', async () => {
    const user = userEvent.setup();
    const onDissolved = vi.fn();
    const onClose = vi.fn();
    let deleteCalled = false;

    server.use(
      http.delete('*/kelompok-tagihan/12', () => {
        deleteCalled = true;
        return HttpResponse.json({
          message: 'Kelompok tagihan diurai.',
        });
      })
    );

    renderDetailDialog({ kelompokId: 12, onDissolved, onClose });

    await screen.findByText('Ringkasan Kelompok Tagihan');

    // Klik tombol "Urai kelompok" di footer
    const uraiBtn = screen.getByRole('button', { name: /Urai kelompok/i });
    await user.click(uraiBtn);

    // Dialog konfirmasi harus muncul
    expect(
      screen.getByText(/Apakah Anda yakin ingin mengurai kelompok ini\?/i)
    ).toBeInTheDocument();

    // Klik konfirmasi "Ya, urai kelompok"
    const confirmBtn = screen.getByRole('button', { name: /Ya, urai kelompok/i });
    await user.click(confirmBtn);

    await waitFor(() => {
      expect(deleteCalled).toBe(true);
      expect(onDissolved).toHaveBeenCalled();
      expect(onClose).toHaveBeenCalled();
    });
  });
});
