import { describe, it, expect, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Routes, Route } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { ImportPage } from '../ImportPage';
import { AuthProvider } from '@/context/AuthContext';
import { ToastProvider } from '@/components/ui/Toast';
import { setToken, setStoredUser } from '@/lib/auth';
import { ImportPreviewResponse } from '@/api/types';

const mockPreviewResponse: ImportPreviewResponse = {
  preview_token: 'pv_sampletoken12345678901234567890123456',
  total_baris: 670,
  baris_baru: 670,
  baris_sudah_ada: 0,
  baris_bukan_bpjs: 0,
  duplikat_dalam_file: 0,
  baris_error: 0,
  sep: {
    valid: 667,
    rawat_inap: 2,
    tidak_valid: 1,
  },
  sep_bersama: {
    jumlah_sep: 31,
    jumlah_kunjungan: 62,
  },
  jenis_layanan_baru: [
    'Hemodialisa',
    'Saraf',
    'Penyakit Dalam',
    'Bedah Onkologi(KEMO)',
    'Fisioterapi',
    'Terapi Wicara',
    'Rehab Medik',
  ],
  contoh_baris: [
    {
      id_kunjungan_simrs: 305424,
      tgl_registrasi: '06 Okt 10:57',
      no_rm: '000000345',
      jenis_layanan: 'Terapi Wicara',
      sep_jenis: 'valid',
    },
    {
      id_kunjungan_simrs: 305502,
      tgl_registrasi: '06 Okt 08:41',
      no_rm: '000000456',
      jenis_layanan: 'Hemodialisa',
      sep_jenis: 'rawat_inap',
    },
  ],
};

const renderImportPage = () => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: {
        retry: false,
      },
    },
  });

  setToken('token-uji');
  setStoredUser({ id: 1, name: 'Rima', role: 'pic' });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={['/imports']}>
        <AuthProvider>
          <ToastProvider>
            <Routes>
              <Route path="/imports" element={<ImportPage />} />
              <Route path="/kasus" element={<div>Halaman Tabel Kasus</div>} />
            </Routes>
          </ToastProvider>
        </AuthProvider>
      </MemoryRouter>
    </QueryClientProvider>
  );
};

describe('ImportPage Flow', () => {
  beforeEach(() => {
    sessionStorage.clear();

    server.use(
      http.get('*/imports', () => {
        return HttpResponse.json({
          data: [
            {
              id: 1,
              nama_file: 'DATA_SEBELUMNYA.xlsx',
              jumlah_baru: 50,
              jumlah_dilewati: 5,
              diimport_oleh: 'Rima',
              created_at: '2026-10-18 14:00',
            },
          ],
        });
      })
    );
  });

  it('menolak file dengan ekstensi atau ukuran yang tidak diizinkan pada validasi klien', async () => {
    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;

    // File .pdf (tidak valid)
    const invalidFile = new File(['content'], 'laporan.pdf', { type: 'application/pdf' });
    fireEvent.change(input, { target: { files: [invalidFile] } });

    expect(
      await screen.findByText('Format file harus berupa .xlsx, .xls, atau .csv.')
    ).toBeInTheDocument();

    // File terlalu besar (> 10MB)
    const largeFile = new File(['x'.repeat(1024)], 'data_besar.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    Object.defineProperty(largeFile, 'size', { value: 11 * 1024 * 1024 });

    fireEvent.change(input, { target: { files: [largeFile] } });

    expect(
      await screen.findByText('Ukuran file melebihi batas maksimal 10 MB.')
    ).toBeInTheDocument();
  });

  it('mengunggah file valid, menampilkan pratinjau (metrik, SEP, chip poli, tabel), dan mengonfirmasi import', async () => {
    let confirmCalled = false;

    server.use(
      http.post('*/imports/preview', () => {
        return HttpResponse.json(mockPreviewResponse);
      }),
      http.post('*/imports', () => {
        confirmCalled = true;
        return HttpResponse.json({
          batch_id: 10,
          baris_diimport: 670,
          baris_dilewati: 0,
          total_baris: 670,
        });
      })
    );

    renderImportPage();

    // Pastikan riwayat import lama tampil di panel bawah
    expect(await screen.findByText('DATA_SEBELUMNYA.xlsx')).toBeInTheDocument();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const validFile = new File(['dummy xlsx content'], 'DATA_POLI_HD_FISIO.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });

    fireEvent.change(input, { target: { files: [validFile] } });

    // Pindah ke Langkah 2: Pratinjau
    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();
    expect(screen.getByText('DATA_POLI_HD_FISIO.xlsx')).toBeInTheDocument();
    expect(screen.getByText(/670 baris terbaca/i)).toBeInTheDocument();

    // 5 Metrik Card
    expect(screen.getByText('Baris baru')).toBeInTheDocument();
    expect(screen.getByText('Sudah ada (dilewati)')).toBeInTheDocument();
    expect(screen.getByText('ID dobel dalam file')).toBeInTheDocument();
    expect(screen.getByText('Baris error')).toBeInTheDocument();
    expect(screen.getByText('Bukan BPJS')).toBeInTheDocument();

    // Rincian SEP
    expect(screen.getByText('Valid 667')).toBeInTheDocument();
    expect(screen.getByText('Rawat inap 2')).toBeInTheDocument();
    expect(screen.getByText('Tidak valid 1')).toBeInTheDocument();
    expect(screen.getByText(/SEP bersama: 31 SEP \(62 kunjungan\)/i)).toBeInTheDocument();

    // Chips jenis layanan baru
    expect(screen.getAllByText('Hemodialisa').length).toBeGreaterThan(0);
    expect(screen.getByText('Fisioterapi')).toBeInTheDocument();
    expect(screen.getByText('+1 lainnya')).toBeInTheDocument();

    // Contoh data tabel
    expect(screen.getByText('305424')).toBeInTheDocument();
    expect(screen.getByText('000000345')).toBeInTheDocument();
    expect(screen.getAllByText('Terapi Wicara').length).toBeGreaterThan(0);

    // Klik tombol Konfirmasi Import
    const confirmBtn = screen.getByRole('button', { name: /Konfirmasi import/i });
    expect(confirmBtn).not.toBeDisabled();
    await userEvent.click(confirmBtn);

    // Pindah ke Langkah 3: Selesai
    expect(await screen.findByText('Import Berhasil Diselesaikan')).toBeInTheDocument();
    expect(confirmCalled).toBe(true);

    // Tombol Lihat Tabel Kasus
    const kasusBtn = screen.getByRole('button', { name: /Lihat Tabel Kasus/i });
    await userEvent.click(kasusBtn);
    expect(await screen.findByText('Halaman Tabel Kasus')).toBeInTheDocument();
  });

  it('menangani error 410 (pratinjau kedaluwarsa) dan meminta unggah ulang', async () => {
    server.use(
      http.post('*/imports/preview', () => {
        return HttpResponse.json(mockPreviewResponse);
      }),
      http.post('*/imports', () => {
        return HttpResponse.json(
          { message: 'Pratinjau import telah kedaluwarsa. Silakan upload ulang.' },
          { status: 410 }
        );
      })
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const validFile = new File(['dummy xlsx'], 'DATA.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [validFile] } });

    const confirmBtn = await screen.findByRole('button', { name: /Konfirmasi import/i });
    await userEvent.click(confirmBtn);

    // Muncul toast dan reset kembali ke langkah 1
    expect(
      await screen.findByText(/Pratinjau import telah kedaluwarsa. Silakan upload ulang file./i)
    ).toBeInTheDocument();
    expect(screen.getByText(/Tarik dan lepas file di sini/i)).toBeInTheDocument();
  });

  it('menampilkan daftar kolom hilang dengan bahasa awam saat 422 format kolom tidak sesuai', async () => {
    server.use(
      http.post('*/imports/preview', () => {
        return HttpResponse.json(
          {
            message: 'Kolom file tidak sesuai: ID KUNJUNGAN, NO RM, NAMA PASIEN',
            kolom_hilang: ['ID KUNJUNGAN', 'NO RM', 'NAMA PASIEN'],
          },
          { status: 422 }
        );
      })
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const invalidFormatFile = new File(['csv content'], 'DATA_SALAH.csv', {
      type: 'text/csv',
    });
    fireEvent.change(input, { target: { files: [invalidFormatFile] } });

    expect(
      await screen.findByText('File ini bukan Data Pasien NUHA yang valid.')
    ).toBeInTheDocument();
    expect(screen.getByText('ID KUNJUNGAN')).toBeInTheDocument();
    expect(screen.getByText('NO RM')).toBeInTheDocument();
    expect(screen.getByText('NAMA PASIEN')).toBeInTheDocument();
  });
});
