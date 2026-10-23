import { describe, it, expect, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { SepBadge } from '@/components/ui/SepBadge';
import { ToastProvider } from '@/components/ui/Toast';
import { Kunjungan } from '@/api/types';

const renderSepBadge = (props: React.ComponentProps<typeof SepBadge>) => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <SepBadge {...props} />
      </ToastProvider>
    </QueryClientProvider>
  );
};

describe('SepBadge', () => {
  it('merender label "Valid" untuk sep_efektif valid tanpa override', () => {
    const k: Partial<Kunjungan> = {
      id: 1,
      sep_efektif: 'valid',
      sep_ditandai: false,
      sep_override: null,
    };

    renderSepBadge({ kunjungan: k });

    expect(screen.getByText('Valid')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Tandai/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Ubah\/Batalkan/i })).not.toBeInTheDocument();
  });

  it('merender label "Rawat inap" untuk sep_efektif rawat_inap tanpa override', () => {
    const k: Partial<Kunjungan> = {
      id: 2,
      sep_efektif: 'rawat_inap',
      sep_ditandai: false,
      sep_override: null,
    };

    renderSepBadge({ kunjungan: k });

    expect(screen.getByText('Rawat inap')).toBeInTheDocument();
  });

  it('merender label "Batal" untuk sep_efektif batal tanpa override', () => {
    const k: Partial<Kunjungan> = {
      id: 3,
      sep_efektif: 'batal',
      sep_ditandai: false,
      sep_override: null,
    };

    renderSepBadge({ kunjungan: k });

    expect(screen.getByText('Batal')).toBeInTheDocument();
  });

  it('merender label "Tidak valid" dan tautan "Tandai" bila belum ada override', () => {
    const k: Partial<Kunjungan> = {
      id: 4,
      sep_efektif: 'tidak_valid',
      sep_ditandai: false,
      sep_override: null,
    };

    renderSepBadge({ kunjungan: k });

    expect(screen.getByText('Tidak valid')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Tandai/i })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Ubah\/Batalkan/i })).not.toBeInTheDocument();
  });

  it('merender "Valid · manual" dengan tooltip dan tautan "Ubah/Batalkan" untuk override valid_manual', () => {
    const k: Partial<Kunjungan> = {
      id: 5,
      sep_efektif: 'valid',
      sep_ditandai: true,
      sep_override: {
        status: 'valid_manual',
        alasan: 'Surat jaminan diverifikasi manual',
        oleh: 'Rima',
        pada: '2026-10-22 10:00:00',
      },
    };

    renderSepBadge({ kunjungan: k });

    const badge = screen.getByText('Valid · manual');
    expect(badge).toBeInTheDocument();

    // Verifikasi tooltip alasan, oleh, waktu
    const title = badge.getAttribute('title');
    expect(title).toContain('Surat jaminan diverifikasi manual');
    expect(title).toContain('Rima');
    expect(title).toContain('2026');

    // Tautan Ubah/Batalkan harus tampil
    expect(screen.getByRole('button', { name: /Ubah\/Batalkan/i })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Tandai$/i })).not.toBeInTheDocument();
  });

  it('merender "Rawat inap · ditandai" dengan tooltip untuk override rawat_inap_dikecualikan', () => {
    const k: Partial<Kunjungan> = {
      id: 6,
      sep_efektif: 'rawat_inap',
      sep_ditandai: true,
      sep_override: {
        status: 'rawat_inap_dikecualikan',
        alasan: 'Pasien dirawat intensif',
        oleh: 'Budi PIC',
        pada: '2026-10-21 14:30:00',
      },
    };

    renderSepBadge({ kunjungan: k });

    const badge = screen.getByText('Rawat inap · ditandai');
    expect(badge).toBeInTheDocument();

    const title = badge.getAttribute('title');
    expect(title).toContain('Pasien dirawat intensif');
    expect(title).toContain('Budi PIC');

    expect(screen.getByRole('button', { name: /Ubah\/Batalkan/i })).toBeInTheDocument();
  });

  it('klik tautan "Tandai" membuka modal override dan sukses menandai SEP', async () => {
    const user = userEvent.setup();
    const onOverrideSuccess = vi.fn();

    const k: Partial<Kunjungan> = {
      id: 99,
      nama_pasien: 'Pasien Test F11',
      no_rm: 'RM001122',
      no_sep: '0123R0012345V000001',
      sep_efektif: 'tidak_valid',
      sep_ditandai: false,
      sep_override: null,
      version: 1,
    };

    server.use(
      http.post('*/kunjungan/99/sep-override', async () => {
        return HttpResponse.json({
          id: 99,
          sep_jenis: 'tidak_valid',
          sep_efektif: 'valid',
          sep_ditandai: true,
          sep_override: {
            status: 'valid_manual',
            alasan: 'Alasan pengujian manual valid',
            oleh: 'Rima',
            pada: '2026-10-22 12:00:00',
          },
          version: 2,
        });
      })
    );

    renderSepBadge({ kunjungan: k, onOverrideSuccess });

    const tandaiBtn = screen.getByRole('button', { name: /Tandai/i });
    await user.click(tandaiBtn);

    // Modal harus terbuka
    expect(screen.getByText(/Tandai Jenis SEP \(Override PIC\)/i)).toBeInTheDocument();

    // Isi alasan dan submit
    const alasanInput = screen.getByPlaceholderText(/Tuliskan alasan verifikasi manual/i);
    await user.type(alasanInput, 'Alasan pengujian manual valid');

    const submitBtn = screen.getByRole('button', { name: /Simpan override/i });
    await user.click(submitBtn);

    await waitFor(() => {
      expect(onOverrideSuccess).toHaveBeenCalled();
    });
  });

  it('klik tautan "Ubah/Batalkan" membuka modal dan dapat membatalkan override', async () => {
    const user = userEvent.setup();
    const onOverrideSuccess = vi.fn();

    const k: Partial<Kunjungan> = {
      id: 100,
      nama_pasien: 'Pasien Test F11',
      no_rm: 'RM001122',
      no_sep: '0123R0012345V000001',
      sep_efektif: 'valid',
      sep_ditandai: true,
      sep_override: {
        status: 'valid_manual',
        alasan: 'Alasan lama tersimpan',
        oleh: 'Rima',
        pada: '2026-10-22 09:00:00',
      },
      version: 2,
    };

    let cancelCalled = false;
    server.use(
      http.delete('*/kunjungan/100/sep-override', async () => {
        cancelCalled = true;
        return HttpResponse.json({
          id: 100,
          sep_jenis: 'tidak_valid',
          sep_efektif: 'tidak_valid',
          sep_ditandai: false,
          sep_override: null,
          version: 3,
        });
      })
    );

    renderSepBadge({ kunjungan: k, onOverrideSuccess });

    const ubahBtn = screen.getByRole('button', { name: /Ubah\/Batalkan/i });
    await user.click(ubahBtn);

    // Modal terbuka dengan tombol Batalkan override
    expect(screen.getByText(/Ubah \/ Batalkan Tandai SEP/i)).toBeInTheDocument();
    const batalBtn = screen.getByRole('button', { name: /Batalkan override/i });
    expect(batalBtn).toBeInTheDocument();

    await user.click(batalBtn);

    await waitFor(() => {
      expect(cancelCalled).toBe(true);
      expect(onOverrideSuccess).toHaveBeenCalled();
    });
  });

  it('membaca sep_efektif bila ada dan mengabaikan sep_jenis', () => {
    const k: Partial<Kunjungan> = {
      id: 11,
      sep_jenis: 'tidak_valid',
      sep_efektif: 'valid',
      sep_ditandai: true,
      sep_override: {
        status: 'valid_manual',
        alasan: 'Sudah diverifikasi',
        oleh: 'Rima',
        pada: '2026-10-23 10:00:00',
      },
    };

    renderSepBadge({ kunjungan: k });
    expect(screen.getByText('Valid · manual')).toBeInTheDocument();
  });

  it('fallback ke sep_jenis hanya untuk data tanpa sep_efektif (baris pratinjau import)', () => {
    // Data tanpa sep_efektif (seperti baris pratinjau import)
    const kRawatInap: Partial<Kunjungan> = {
      id: 12,
      sep_jenis: 'rawat_inap',
      sep_efektif: undefined,
    };
    renderSepBadge({ kunjungan: kRawatInap });
    expect(screen.getByText('Rawat inap')).toBeInTheDocument();

    const kBatal: Partial<Kunjungan> = {
      id: 13,
      sep_jenis: 'batal',
      sep_efektif: undefined,
    };
    renderSepBadge({ kunjungan: kBatal });
    expect(screen.getByText('Batal')).toBeInTheDocument();
  });
});
