import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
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
  kunjungan_utama_id: 101,
  alasan_pemilihan_utama: 'Tarif lebih tinggi.',
  catatan: 'Catatan internal PIC',
  dibuat_oleh: 'Rima',
  anggota: [
    {
      id: 101,
      peran_gabung: 'utama',
      jenis_layanan: 'Saraf',
      tgl_registrasi: '2026-10-02 10:05',
      status_klaim: 'Tahan',
    },
    {
      id: 102,
      peran_gabung: 'digabung',
      jenis_layanan: 'Kulit dan Kelamin',
      tgl_registrasi: '2026-10-06 17:35',
      status_klaim: 'Digabung',
    },
  ],
};

const renderDetailDialog = (props: {
  kelompokId?: number;
  isOpen?: boolean;
  onClose?: () => void;
  onDissolved?: () => void;
  onUpdated?: () => void;
} = {}) => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <DetailKelompokDialog
          isOpen={props.isOpen ?? true}
          onClose={props.onClose || vi.fn()}
          kelompokId={props.kelompokId ?? 12}
          onDissolved={props.onDissolved}
          onUpdated={props.onUpdated}
        />
      </ToastProvider>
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

  it('menampilkan detail kelompok, daftar anggota, kunjungan utama, dan alasan', async () => {
    renderDetailDialog({ kelompokId: 12 });

    await waitFor(() => {
      expect(screen.getByText('Fragmentasi')).toBeInTheDocument();
    });

    // Periksa Kategori
    expect(screen.getByText(/Detail Kelompok Tagihan #12/i)).toBeInTheDocument();
    // Periksa Dibuat oleh
    expect(screen.getByText('Rima')).toBeInTheDocument();
    // Periksa Anggota
    expect(screen.getByText('Saraf')).toBeInTheDocument();
    expect(screen.getByText('Kulit dan Kelamin')).toBeInTheDocument();
    // Periksa badge/label Utama
    expect(screen.getAllByText('Utama').length).toBeGreaterThanOrEqual(1);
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

    await waitFor(() => {
      expect(screen.getByText('Fragmentasi')).toBeInTheDocument();
    });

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

    await waitFor(() => {
      expect(screen.getByText(/Detail Kelompok Tagihan #12/i)).toBeInTheDocument();
    });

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
