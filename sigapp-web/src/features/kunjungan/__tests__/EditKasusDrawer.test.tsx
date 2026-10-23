import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { EditKasusDrawer } from '../EditKasusDrawer';
import { ToastProvider } from '@/components/ui/Toast';
import { Kunjungan } from '@/api/types';

const mockKunjunganDetail: Kunjungan = {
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
  kendala: 'Kunjungan poli lain 3 hari sebelumnya.',
  tindak_lanjut: 'Konfirmasi ke poli terkait.',
  status_kendala: { id: 1, nama: 'Belum selesai' },
  status_klaim: { id: 1, nama: 'Tahan' },
  pic: { id: 1, name: 'Rima' },
  kelompok_id: null,
  peran_gabung: null,
  tarif: 450000,
  version: 1,
};

const renderEditDrawer = (kunjunganId = 101, isOpen = true) => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <EditKasusDrawer
          isOpen={isOpen}
          onClose={vi.fn()}
          kunjunganId={kunjunganId}
        />
      </ToastProvider>
    </QueryClientProvider>
  );
};

describe('EditKasusDrawer & SEP Override', () => {
  beforeEach(() => {
    // Default MSW handlers
    server.use(
      http.get('*/kunjungan/101', () => {
        return HttpResponse.json(mockKunjunganDetail);
      }),
      http.get('*/master/potensi-pending', () => {
        return HttpResponse.json({
          data: [
            { id: 2, nama: 'Kunjungan Berulang' },
            { id: 3, nama: 'Fragmentasi' },
          ],
        });
      }),
      http.get('*/master/sub-kategori', () => {
        return HttpResponse.json({
          data: [
            { id: 10, nama: 'Jarak ≤ 7 hari', potensi_pending_id: 3 },
            { id: 11, nama: 'Beda poli hari sama', potensi_pending_id: 3 },
            { id: 20, nama: 'Kontrol kronis > 2x', potensi_pending_id: 2 },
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
      http.get('*/master/status-klaim', () => {
        return HttpResponse.json({
          data: [
            { id: 1, nama: 'Tahan' },
            { id: 2, nama: 'Layak' },
            { id: 5, nama: 'Digabung' },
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
      })
    );
  });

  it('hanya mengirim field yang BERUBAH + version ke endpoint PATCH', async () => {
    let capturedPatchBody: Record<string, unknown> | null = null;
    server.use(
      http.patch('*/kunjungan/101', async ({ request }) => {
        capturedPatchBody = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json({
          ...mockKunjunganDetail,
          ...capturedPatchBody,
          version: 2,
        });
      })
    );

    renderEditDrawer(101);

    // Tunggu data terisi di form
    expect(await screen.findByDisplayValue('Kunjungan poli lain 3 hari sebelumnya.')).toBeInTheDocument();
    expect(screen.getByDisplayValue('Rp 450.000')).toBeInTheDocument();

    // Ubah HANYA status klaim dari Tahan (1) ke Layak (2)
    const selectStatusKlaim = screen.getByLabelText('Status klaim');
    await userEvent.selectOptions(selectStatusKlaim, '2');

    // Klik simpan perubahan
    const submitBtn = screen.getByRole('button', { name: /Simpan perubahan/i });
    await userEvent.click(submitBtn);

    await waitFor(() => {
      expect(capturedPatchBody).not.toBeNull();
    });

    // Harus HANYA mengirim status_klaim_id dan version
    expect(capturedPatchBody).toEqual({
      status_klaim_id: 2,
      version: 1,
    });
    expect(capturedPatchBody).not.toHaveProperty('kendala');
    expect(capturedPatchBody).not.toHaveProperty('potensi_pending_id');
    expect(capturedPatchBody).not.toHaveProperty('tarif');
  });

  it('menangani konflik 409 (versi) dan mempertahankan isian pengguna saat memuat ulang data', async () => {
    let patchAttempt = 0;
    let finalPatchBody: Record<string, unknown> | null = null;

    server.use(
      http.patch('*/kunjungan/101', async ({ request }) => {
        patchAttempt++;
        if (patchAttempt === 1) {
          // Attempt 1: konflik versi 409
          return HttpResponse.json(
            { message: 'Data sudah diubah pengguna lain. Muat ulang sebelum menyimpan.' },
            { status: 409 }
          );
        }
        // Attempt 2: sukses
        finalPatchBody = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json({
          ...mockKunjunganDetail,
          ...finalPatchBody,
          version: 3,
        });
      }),
      http.get('*/kunjungan/101', () => {
        // Data terbaru dari server setelah konflik (versi 2, status_kendala berubah di server)
        return HttpResponse.json({
          ...mockKunjunganDetail,
          status_kendala: { id: 2, nama: 'Selesai' },
          version: 2,
        });
      })
    );

    renderEditDrawer(101);

    await screen.findByDisplayValue('Kunjungan poli lain 3 hari sebelumnya.');

    // Pengguna mengedit kendala
    const kendalaInput = screen.getByLabelText('Kendala');
    await userEvent.clear(kendalaInput);
    await userEvent.type(kendalaInput, 'Catatan baru diisi pengguna');

    // Submit pertama -> menghasilkan 409
    const submitBtn = screen.getByRole('button', { name: /Simpan perubahan/i });
    await userEvent.click(submitBtn);

    // Banner kuning muncul
    expect(await screen.findByText(/Data diubah pengguna lain/i)).toBeInTheDocument();

    // Klik tombol "Muat ulang data"
    const reloadBtn = screen.getByRole('button', { name: /Muat ulang data/i });
    await userEvent.click(reloadBtn);

    // Pastikan isian kendala pengguna TETAP dipertahankan ('Catatan baru diisi pengguna')
    await waitFor(() => {
      expect(screen.getByDisplayValue('Catatan baru diisi pengguna')).toBeInTheDocument();
    });

    // Dan field yang tidak diubah pengguna diperbarui dari server (status kendala -> 2 / Selesai)
    const selectStatusKendala = screen.getByLabelText('Status kendala') as HTMLSelectElement;
    expect(selectStatusKendala.value).toBe('2');

    // Submit ulang sekarang berhasil dengan versi 2
    await userEvent.click(screen.getByRole('button', { name: /Simpan perubahan/i }));

    await waitFor(() => {
      expect(finalPatchBody).not.toBeNull();
    });

    expect(finalPatchBody).toEqual({
      kendala: 'Catatan baru diisi pengguna',
      version: 2,
    });
  });

  it('mengunci kategori, sub-kategori, dan status klaim bila peran_gabung adalah digabung', async () => {
    server.use(
      http.get('*/kunjungan/102', () => {
        return HttpResponse.json({
          ...mockKunjunganDetail,
          id: 102,
          peran_gabung: 'digabung',
          kelompok_id: 12,
        });
      })
    );

    renderEditDrawer(102);

    await screen.findByDisplayValue('Kunjungan poli lain 3 hari sebelumnya.');

    // Kategori, sub-kategori, status klaim harus disabled
    expect(screen.getByLabelText('Kategori')).toBeDisabled();
    expect(screen.getByLabelText('Sub-kategori')).toBeDisabled();
    expect(screen.getByLabelText('Status klaim')).toBeDisabled();

    // Teks keterangan muncul
    expect(screen.getAllByText('Ubah melalui kelompok tagihan').length).toBeGreaterThan(0);

    // Field kendala, PIC, dan tarif tetap dapat diedit
    expect(screen.getByLabelText('Kendala')).not.toBeDisabled();
    expect(screen.getByLabelText('PIC')).not.toBeDisabled();
    expect(screen.getByLabelText('Tarif (opsional)')).not.toBeDisabled();
  });

  it('mengunci kategori dan sub-kategori tetapi status klaim tetap bisa diedit bila peran_gabung adalah utama', async () => {
    server.use(
      http.get('*/kunjungan/103', () => {
        return HttpResponse.json({
          ...mockKunjunganDetail,
          id: 103,
          peran_gabung: 'utama',
          kelompok_id: 15,
        });
      })
    );

    renderEditDrawer(103);

    await screen.findByDisplayValue('Kunjungan poli lain 3 hari sebelumnya.');

    // Kategori & sub-kategori dikunci
    expect(screen.getByLabelText('Kategori')).toBeDisabled();
    expect(screen.getByLabelText('Sub-kategori')).toBeDisabled();
    expect(screen.getAllByText('Terkunci sesuai kelompok tagihan').length).toBeGreaterThan(0);

    // Status klaim TETAP AKTIF untuk kunjungan utama
    expect(screen.getByLabelText('Status klaim')).not.toBeDisabled();
  });

  it('sub-kategori berantai: hanya menampilkan milik kategori terpilih dan mengosongkan bila kategori diganti', async () => {
    renderEditDrawer(101);

    await screen.findByDisplayValue('Kunjungan poli lain 3 hari sebelumnya.');

    // Kategori awal: Fragmentasi (3). Sub-kategori: Jarak <= 7 hari (10).
    const subSelect = screen.getByLabelText('Sub-kategori') as HTMLSelectElement;
    expect(subSelect.value).toBe('10');
    expect(screen.getByRole('option', { name: 'Jarak ≤ 7 hari' })).toBeInTheDocument();
    expect(screen.getByRole('option', { name: 'Beda poli hari sama' })).toBeInTheDocument();
    expect(screen.queryByRole('option', { name: 'Kontrol kronis > 2x' })).not.toBeInTheDocument();

    // Ganti kategori ke Kunjungan Berulang (id: 2)
    const selectKategori = screen.getByLabelText('Kategori');
    await userEvent.selectOptions(selectKategori, '2');

    // Sub-kategori otomatis terkosongkan
    expect(subSelect.value).toBe('');

    // Opsi sub-kategori berganti hanya milik Kunjungan Berulang
    expect(screen.getByRole('option', { name: 'Kontrol kronis > 2x' })).toBeInTheDocument();
    expect(screen.queryByRole('option', { name: 'Jarak ≤ 7 hari' })).not.toBeInTheDocument();
  });

  it('memetakan pesan error validasi 422 dari backend ke field form', async () => {
    server.use(
      http.patch('*/kunjungan/101', () => {
        return HttpResponse.json(
          {
            message: 'Data yang diberikan tidak valid.',
            errors: {
              sub_kategori_id: ['Sub-kategori tidak valid atau nonaktif.'],
            },
          },
          { status: 422 }
        );
      })
    );

    renderEditDrawer(101);

    await screen.findByDisplayValue('Kunjungan poli lain 3 hari sebelumnya.');

    // Ketik kendala baru untuk trigger dirty form
    const kendalaInput = screen.getByLabelText('Kendala');
    await userEvent.type(kendalaInput, ' tambahan');

    const submitBtn = screen.getByRole('button', { name: /Simpan perubahan/i });
    await userEvent.click(submitBtn);

    // Pesan 422 muncul pada field sub_kategori_id
    expect(
      await screen.findByText('Sub-kategori tidak valid atau nonaktif.')
    ).toBeInTheDocument();
  });

  it('alur override SEP: validasi alasan minimal 5 karakter, simpan override, dan pembatalan override', async () => {
    let overrideCalled = false;
    let overridePayload: { status: string; alasan: string; version: number } | null = null;
    let cancelOverrideCalled = false;
    let currentOverride: { status: string; alasan: string; oleh: string; pada: string } | null = null;

    server.use(
      http.get('*/kunjungan/104', () => {
        return HttpResponse.json({
          ...mockKunjunganDetail,
          id: 104,
          sep_jenis: currentOverride ? 'valid' : 'tidak_valid',
          no_sep: 'SEPBUKANNOMOR',
          sep_override: currentOverride,
          version: currentOverride ? 2 : 1,
        });
      }),
      http.post('*/kunjungan/104/sep-override', async ({ request }) => {
        overrideCalled = true;
        overridePayload = (await request.json()) as { status: string; alasan: string; version: number };
        currentOverride = {
          status: overridePayload.status,
          alasan: overridePayload.alasan,
          oleh: 'Rima',
          pada: '2026-10-19 09:00:00',
        };
        return HttpResponse.json({
          id: 104,
          sep_jenis: 'tidak_valid',
          sep_efektif: 'valid',
          sep_ditandai: true,
          sep_override: currentOverride,
          version: 2,
        });
      }),
      http.delete('*/kunjungan/104/sep-override', () => {
        cancelOverrideCalled = true;
        currentOverride = null;
        return HttpResponse.json({
          id: 104,
          sep_jenis: 'tidak_valid',
          sep_efektif: 'tidak_valid',
          sep_ditandai: false,
          sep_override: null,
          version: 3,
        });
      })
    );

    renderEditDrawer(104);

    // Lencana Tidak valid dan tombol "Tandai" muncul
    expect(await screen.findByText('Tidak valid')).toBeInTheDocument();
    const tandaiBtn = screen.getByRole('button', { name: 'Tandai' });
    await userEvent.click(tandaiBtn);

    // Dialog override SEP terbuka
    expect(screen.getByText('Tandai Jenis SEP (Override PIC)')).toBeInTheDocument();

    // Validasi alasan min 5 karakter
    const alasanInput = screen.getByLabelText(/Alasan Override/i);
    await userEvent.type(alasanInput, 'abc'); // 3 huruf
    const simpanOverrideBtn = screen.getByRole('button', { name: 'Simpan override' });
    await userEvent.click(simpanOverrideBtn);

    expect(
      await screen.findByText('Alasan wajib diisi, minimal 5 karakter.')
    ).toBeInTheDocument();
    expect(overrideCalled).toBe(false);

    // Lengkapi alasan valid >= 5 karakter
    await userEvent.type(alasanInput, ' def valid manual');
    await userEvent.click(simpanOverrideBtn);

    await waitFor(() => {
      expect(overrideCalled).toBe(true);
    });

    expect(overridePayload).toEqual({
      status: 'valid_manual',
      alasan: 'abc def valid manual',
      version: 1,
    });

    // Tombol Batalkan override muncul
    const batalOverrideBtn = await screen.findByRole('button', { name: 'Batalkan override' });
    await userEvent.click(batalOverrideBtn);

    await waitFor(() => {
      expect(cancelOverrideCalled).toBe(true);
    });
  });

  it('tombol Hapus kasus di footer drawer membuka dialog konfirmasi dan menghapus kunjungan', async () => {
    let deleteCalled = false;
    server.use(
      http.delete('*/kunjungan/101', () => {
        deleteCalled = true;
        return HttpResponse.json({ message: 'Data kunjungan berhasil dihapus.' });
      })
    );

    renderEditDrawer(101);

    await screen.findByDisplayValue('Kunjungan poli lain 3 hari sebelumnya.');

    const hapusKasusBtn = screen.getByRole('button', { name: /Hapus kasus/i });
    await userEvent.click(hapusKasusBtn);

    // Dialog konfirmasi terbuka
    const dialog = screen.getByRole('dialog', { name: /Hapus Data Kunjungan/i });
    expect(dialog).toBeInTheDocument();
    expect(within(dialog).getByText('Pasien Contoh A')).toBeInTheDocument();

    const confirmBtn = within(dialog).getByRole('button', { name: /Ya, Hapus Kunjungan/i });
    await userEvent.click(confirmBtn);

    await waitFor(() => {
      expect(deleteCalled).toBe(true);
    });

    expect(await screen.findByText(/berhasil dihapus/i)).toBeInTheDocument();
  });
});

