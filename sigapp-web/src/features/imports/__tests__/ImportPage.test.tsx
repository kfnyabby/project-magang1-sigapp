import { describe, it, expect, beforeEach, vi } from 'vitest';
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
import {
  ImportPreviewResponse,
  ImportPreviewBarisItem,
} from '@/api/types';

const mockPreviewResponseRJ: ImportPreviewResponse = {
  preview_token: 'pv_sampletoken_rj_12345678901234567890',
  jenis_sumber: 'rawat_jalan',
  total_baris: 670,
  baris_baru: 670,
  baris_sudah_ada: 0,
  baris_bukan_bpjs: 0,
  baris_ditolak_asuransi: 0,
  duplikat_dalam_file: 0,
  baris_error: 0,
  sep: {
    valid: 664,
    rawat_inap: 2,
    tidak_valid: 1,
    batal: 3,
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
  contoh_baris: [],
};

const mockPreviewResponseIGD: ImportPreviewResponse = {
  preview_token: 'pv_sampletoken_igd_1234567890123456789',
  jenis_sumber: 'igd',
  total_baris: 120,
  baris_baru: 100,
  baris_sudah_ada: 20,
  baris_bukan_bpjs: 0,
  baris_ditolak_asuransi: 0,
  duplikat_dalam_file: 0,
  baris_error: 0,
  sep: {
    valid: 110,
    rawat_inap: 5,
    tidak_valid: 5,
    batal: 0,
  },
  sep_bersama: {
    jumlah_sep: 5,
    jumlah_kunjungan: 10,
  },
  jenis_layanan_baru: [],
  contoh_baris: [],
};

const mockBarisList: ImportPreviewBarisItem[] = [
  {
    nomor_baris: 1,
    id_kunjungan_simrs: 305424,
    tgl_registrasi: '2026-10-06',
    no_rm: '000000345',
    nama_pasien: 'Pasien Uji A',
    jenis_kelamin: 'L',
    umur: 45,
    jenis_layanan: 'Penyakit Dalam',
    dpjp: 'dr. Sp.PD',
    asuransi: 'BPJS KESEHATAN',
    no_sep: '0123R001V000001',
    sep_jenis: 'valid',
    keterangan: 'Kontrol rutin',
    tindak_lanjut_igd: null,
    status_baris: 'baru',
    alasan: null,
  },
  {
    nomor_baris: 2,
    id_kunjungan_simrs: 305502,
    tgl_registrasi: '2026-10-06',
    no_rm: '000000456',
    nama_pasien: 'Pasien Uji B',
    jenis_kelamin: 'P',
    umur: 60,
    jenis_layanan: 'Hemodialisa',
    dpjp: 'dr. Sp.PD-KGH',
    asuransi: 'BPJS KESEHATAN',
    no_sep: '0123R001V000002',
    sep_jenis: 'batal',
    keterangan: null,
    tindak_lanjut_igd: null,
    status_baris: 'sudah_ada',
    alasan: 'Sudah ada di database',
  },
  {
    nomor_baris: 3,
    id_kunjungan_simrs: 305600,
    tgl_registrasi: '2026-10-06',
    no_rm: '000000789',
    nama_pasien: 'Pasien Uji C',
    jenis_kelamin: 'L',
    umur: 32,
    jenis_layanan: 'IGD',
    dpjp: 'dr. Jaga',
    asuransi: 'BPJS KESEHATAN',
    no_sep: '0123R001V000003',
    sep_jenis: 'rawat_inap',
    keterangan: null,
    tindak_lanjut_igd: 'Rawat Inap',
    status_baris: 'baru',
    alasan: null,
  },
];

const renderImportPage = (role: 'pic' | 'admin_pic' = 'pic') => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: {
        retry: false,
      },
    },
  });

  setToken('token-uji');
  setStoredUser({ id: 1, name: 'Rima', role });

  server.use(
    http.get('*/auth/me', () => {
      return HttpResponse.json({
        user: {
          id: 1,
          name: 'Rima',
          username: 'rima',
          role,
        },
      });
    })
  );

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

describe('ImportPage Flow - TAHAP F10', () => {
  beforeEach(() => {
    sessionStorage.clear();

    server.use(
      http.get('*/imports', () => {
        return HttpResponse.json({
          data: [
            {
              id: 1,
              nama_file: 'DATA_SEBELUMNYA.xlsx',
              jenis_sumber: 'rawat_jalan',
              tanggal_awal: '2026-10-01',
              tanggal_akhir: '2026-10-06',
              jumlah_baru: 50,
              jumlah_dilewati: 5,
              status: 'aktif',
              diimport_oleh: 'Rima',
              created_at: '2026-10-18 14:00',
            },
          ],
        });
      }),
      http.get('*/imports/preview/:token/baris', ({ request }) => {
        const url = new URL(request.url);
        const status = url.searchParams.get('status');
        const q = url.searchParams.get('q');
        const page = parseInt(url.searchParams.get('page') || '1', 10);
        const perPage = parseInt(url.searchParams.get('per_page') || '50', 10);

        let filtered = mockBarisList;
        if (status) {
          filtered = filtered.filter((r) => r.status_baris === status);
        }
        if (q) {
          const lower = q.toLowerCase();
          filtered = filtered.filter(
            (r) =>
              r.nama_pasien?.toLowerCase().includes(lower) ||
              r.no_rm?.toLowerCase().includes(lower) ||
              r.no_sep?.toLowerCase().includes(lower)
          );
        }
        const total = filtered.length;
        const slice = filtered.slice((page - 1) * perPage, page * perPage);

        return HttpResponse.json({
          data: slice,
          meta: {
            current_page: page,
            per_page: perPage,
            total,
            last_page: Math.ceil(total / perPage) || 1,
          },
        });
      })
    );
  });

  it('menolak file jika lebih dari 6 file, ekstensi tidak valid, atau ukuran melebihi 10 MB', async () => {
    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;

    // 1. Lebih dari 6 file
    const tooManyFiles = Array.from({ length: 7 }, (_, i) =>
      new File(['dummy'], `file_${i}.xlsx`, {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      })
    );
    fireEvent.change(input, { target: { files: tooManyFiles } });
    expect(await screen.findByText('Maksimal 6 file sekaligus.')).toBeInTheDocument();

    // 2. Ekstensi tidak valid (.pdf)
    const invalidFile = new File(['content'], 'laporan.pdf', { type: 'application/pdf' });
    fireEvent.change(input, { target: { files: [invalidFile] } });
    expect(
      await screen.findByText('Format file harus berupa .xlsx, .xls, atau .csv.')
    ).toBeInTheDocument();

    // 3. File terlalu besar (> 10MB)
    const largeFile = new File(['x'.repeat(1024)], 'data_besar.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    Object.defineProperty(largeFile, 'size', { value: 11 * 1024 * 1024 });
    fireEvent.change(input, { target: { files: [largeFile] } });
    expect(
      await screen.findByText('Ukuran file melebihi batas maksimal 10 MB.')
    ).toBeInTheDocument();
  });

  it('mendukung upload multi-file, menampilkan tab per file, dan memberi peringatan bila tipe sama', async () => {
    let previewCall = 0;
    server.use(
      http.post('*/imports/preview', () => {
        previewCall++;
        if (previewCall === 2) {
          return HttpResponse.json({
            ...mockPreviewResponseRJ,
            preview_token: 'pv_sampletoken_rj_dup_123',
            total_baris: 300,
            baris_baru: 300,
          });
        }
        return HttpResponse.json(mockPreviewResponseRJ);
      })
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file1 = new File(['file 1'], 'RAWAT_JALAN_1.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const file2 = new File(['file 2'], 'RAWAT_JALAN_DUP.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });

    fireEvent.change(input, { target: { files: [file1, file2] } });

    // Step 2 Pratinjau
    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();

    // Tabs per file dengan label jenis_sumber dan baris
    expect(await screen.findByText(/Rawat Jalan \(670 baris\)/i)).toBeInTheDocument();
    expect(screen.getByText(/Rawat Jalan \(300 baris\)/i)).toBeInTheDocument();

    // Muncul peringatan bila dua file bertipe sama
    expect(
      screen.getByText(/Peringatan: Terdapat lebih dari satu file dengan jenis sumber yang sama \(Rawat Jalan\)/i)
    ).toBeInTheDocument();

    // Tab switching
    const tab2 = screen.getByText(/Rawat Jalan \(300 baris\)/i);
    await userEvent.click(tab2);
    expect(screen.getByText('RAWAT_JALAN_DUP.xlsx')).toBeInTheDocument();
  });

  it('menampilkan 6 kartu metrik, rincian SEP termasuk Batal, dan tabel pratinjau lengkap', async () => {
    server.use(
      http.post('*/imports/preview', () => {
        return HttpResponse.json(mockPreviewResponseRJ);
      })
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file = new File(['file rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [file] } });

    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();

    // 6 Kartu Angka
    expect(screen.getByText('Baris baru')).toBeInTheDocument();
    expect(screen.getByText('Sudah ada (dilewati)')).toBeInTheDocument();
    expect(screen.getByText('ID dobel dalam file')).toBeInTheDocument();
    expect(screen.getByText('Baris error')).toBeInTheDocument();
    expect(screen.getAllByText('Bukan BPJS').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Ditolak asuransi').length).toBeGreaterThan(0);

    // Rincian SEP termasuk lencana Batal
    expect(screen.getByText('Valid 664')).toBeInTheDocument();
    expect(screen.getByText('Rawat inap 2')).toBeInTheDocument();
    expect(screen.getByText('Batal 3')).toBeInTheDocument();
    expect(screen.getByText('Tidak valid 1')).toBeInTheDocument();

    // Tabel Pratinjau Lengkap
    expect(await screen.findByText('Pasien Uji A')).toBeInTheDocument();
    expect(screen.getByText('Pasien Uji B')).toBeInTheDocument();
    expect(screen.getByText('Pasien Uji C')).toBeInTheDocument();

    // Lencana status baris
    expect(screen.getAllByText('Baru').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Sudah ada').length).toBeGreaterThan(0);

    // Lencana SEP batal di tabel
    expect(screen.getAllByText('Batal').length).toBeGreaterThan(0);
  });

  it('mendukung filter status baris dan kotak cari pada tabel pratinjau', async () => {
    server.use(
      http.post('*/imports/preview', () => {
        return HttpResponse.json(mockPreviewResponseRJ);
      })
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file = new File(['file rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [file] } });

    expect(await screen.findByText('Pasien Uji A')).toBeInTheDocument();

    // Filter status baris: pilih "sudah_ada"
    const statusSelect = screen.getByLabelText(/Status:/i);
    await userEvent.selectOptions(statusSelect, 'sudah_ada');

    // Hanya Pasien Uji B yang statusnya sudah_ada
    expect(await screen.findByText('Pasien Uji B')).toBeInTheDocument();
    expect(screen.queryByText('Pasien Uji A')).not.toBeInTheDocument();
    expect(screen.queryByText('Pasien Uji C')).not.toBeInTheDocument();

    // Kembalikan ke semua status
    await userEvent.selectOptions(statusSelect, '');
    expect(await screen.findByText('Pasien Uji A')).toBeInTheDocument();

    // Kotak cari: cari nama "Pasien Uji C"
    const searchInput = screen.getByPlaceholderText(/Cari no\. RM \/ nama \/ SEP\.\.\./i);
    await userEvent.type(searchInput, 'Pasien Uji C');

    expect(await screen.findByText('Pasien Uji C')).toBeInTheDocument();
    expect(screen.queryByText('Pasien Uji A')).not.toBeInTheDocument();
    expect(screen.queryByText('Pasien Uji B')).not.toBeInTheDocument();
  });

  it('tombol konfirmasi batch memanggil POST /imports/batch dan menampilkan hasil per file', async () => {
    let batchPayload: { preview_tokens?: string[] } = {};
    let previewCall = 0;

    server.use(
      http.post('*/imports/preview', () => {
        previewCall++;
        if (previewCall === 2) {
          return HttpResponse.json(mockPreviewResponseIGD);
        }
        return HttpResponse.json(mockPreviewResponseRJ);
      }),
      http.post('*/imports/batch', async ({ request }) => {
        batchPayload = (await request.json()) as { preview_tokens?: string[] };
        return HttpResponse.json({
          data: [
            {
              import_id: 11,
              nama_file: 'RAWAT_JALAN.xlsx',
              jenis_sumber: 'rawat_jalan',
              tanggal_awal: '2026-10-01',
              tanggal_akhir: '2026-10-06',
              jumlah_baru: 670,
              jumlah_dilewati: 0,
              jumlah_error: 0,
              jumlah_sep_invalid: 1,
              diimport_oleh: 'Rima',
              created_at: '2026-10-22 15:00:00',
            },
            {
              import_id: 12,
              nama_file: 'DATA_IGD.xlsx',
              jenis_sumber: 'igd',
              tanggal_awal: '2026-10-01',
              tanggal_akhir: '2026-10-06',
              jumlah_baru: 100,
              jumlah_dilewati: 20,
              jumlah_error: 0,
              jumlah_sep_invalid: 5,
              diimport_oleh: 'Rima',
              created_at: '2026-10-22 15:00:00',
            },
          ],
        });
      })
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file1 = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const file2 = new File(['igd'], 'DATA_IGD.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });

    fireEvent.change(input, { target: { files: [file1, file2] } });

    // Tombol Konfirmasi semua (2 file)
    const confirmBtn = await screen.findByRole('button', {
      name: /Konfirmasi semua \(2 file\)/i,
    });
    expect(confirmBtn).not.toBeDisabled();
    await userEvent.click(confirmBtn);

    // Verifikasi payload tokens
    expect(batchPayload.preview_tokens).toHaveLength(2);

    // Langkah 3: Selesai menampilkan hasil per file
    expect(await screen.findByText('Import Berhasil Diselesaikan')).toBeInTheDocument();
    expect(screen.getByText('RAWAT_JALAN.xlsx')).toBeInTheDocument();
    expect(screen.getByText('DATA_IGD.xlsx')).toBeInTheDocument();
    expect(screen.getByText('+670')).toBeInTheDocument();
    expect(screen.getByText('+100')).toBeInTheDocument();
  });

  it('menangani error 410 (pratinjau kedaluwarsa) saat konfirmasi batch dan mereset ke langkah awal', async () => {
    server.use(
      http.post('*/imports/preview', () => HttpResponse.json(mockPreviewResponseRJ)),
      http.post('*/imports/batch', () =>
        HttpResponse.json(
          { message: 'Pratinjau import telah kedaluwarsa. Silakan upload ulang file.' },
          { status: 410 }
        )
      )
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [file] } });

    const confirmBtn = await screen.findByRole('button', {
      name: /Konfirmasi semua \(1 file\)/i,
    });
    await userEvent.click(confirmBtn);

    expect(
      await screen.findByText('Pratinjau import telah kedaluwarsa. Silakan upload ulang file.')
    ).toBeInTheDocument();
    expect(screen.getByText(/Tarik dan lepas file di sini/i)).toBeInTheDocument();
  });

  it('menangani error 403 (akses ditolak) saat konfirmasi batch', async () => {
    server.use(
      http.post('*/imports/preview', () => HttpResponse.json(mockPreviewResponseRJ)),
      http.post('*/imports/batch', () =>
        HttpResponse.json(
          { message: 'Pratinjau ini milik pengguna lain.' },
          { status: 403 }
        )
      )
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [file] } });

    const confirmBtn = await screen.findByRole('button', {
      name: /Konfirmasi semua \(1 file\)/i,
    });
    await userEvent.click(confirmBtn);

    expect(
      await screen.findByText('Pratinjau ini milik pengguna lain.')
    ).toBeInTheDocument();
  });

  it('menangani error 422 (validasi gagal) saat konfirmasi batch', async () => {
    server.use(
      http.post('*/imports/preview', () => HttpResponse.json(mockPreviewResponseRJ)),
      http.post('*/imports/batch', () =>
        HttpResponse.json(
          { message: 'Daftar preview token tidak valid atau kosong.' },
          { status: 422 }
        )
      )
    );

    renderImportPage();

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [file] } });

    const confirmBtn = await screen.findByRole('button', {
      name: /Konfirmasi semua \(1 file\)/i,
    });
    await userEvent.click(confirmBtn);

    expect(
      await screen.findByText('Daftar preview token tidak valid atau kosong.')
    ).toBeInTheDocument();
  });

  it('panel Riwayat menampilkan kolom JENIS SUMBER', async () => {
    renderImportPage('pic');

    expect(await screen.findByText('JENIS SUMBER')).toBeInTheDocument();
    expect(screen.getByText('DATA_SEBELUMNYA.xlsx')).toBeInTheDocument();
    expect(screen.getAllByText('Rawat Jalan').length).toBeGreaterThan(0);
  });

  it('dialog Hapus Import memuat dampak, memvalidasi teks konfirmasi, dan mengunduh cadangan excel', async () => {
    window.URL.createObjectURL = vi.fn().mockReturnValue('blob:mock-backup');
    window.URL.revokeObjectURL = vi.fn();

    let exportCalledWithBatchId: string | null = null;

    server.use(
      http.get('*/imports/1/dampak', () => {
        return HttpResponse.json({
          id: 1,
          nama_file: 'DATA_SEBELUMNYA.xlsx',
          diimport_oleh: 'Rima',
          tanggal_import: '2026-10-18 14:00',
          status: 'aktif',
          jumlah_kunjungan: 50,
          tanggal_awal: '2026-10-01',
          tanggal_akhir: '2026-10-06',
          jumlah_sudah_diisi: 12,
          jumlah_tergabung: 0,
          jumlah_kelompok_terdampak: 0,
        });
      }),
      http.get('*/export/kunjungan', ({ request }) => {
        const url = new URL(request.url);
        exportCalledWithBatchId = url.searchParams.get('import_batch_id');
        return new HttpResponse('mock-excel-binary', {
          headers: {
            'Content-Type': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition': 'attachment; filename="kunjungan_backup_1.xlsx"',
          },
        });
      })
    );

    renderImportPage('admin_pic');

    const hapusBtn = await screen.findByRole('button', { name: /Hapus data file ini/i });
    await userEvent.click(hapusBtn);

    expect(await screen.findByText('Hapus Data File Ini')).toBeInTheDocument();
    expect(screen.getByText('50 kunjungan')).toBeInTheDocument();
    expect(screen.getAllByText('01 Okt 2026 – 06 Okt 2026').length).toBeGreaterThan(0);
    expect(
      screen.getByText(/12 sudah diisi PIC \(kategori\/status\/tindak lanjut\) dan akan ikut hilang/i)
    ).toBeInTheDocument();

    const backupBtn = screen.getByRole('button', { name: /Unduh cadangan \(Excel\)/i });
    await userEvent.click(backupBtn);
    expect(exportCalledWithBatchId).toBe('1');

    const deleteSubmitBtn = screen.getByRole('button', { name: /Hapus data$/i });
    expect(deleteSubmitBtn).toBeDisabled();

    const inputConfirm = screen.getByLabelText(/Ketik persis/i);
    await userEvent.type(inputConfirm, 'HAPUS IMPORT SALAH');
    expect(deleteSubmitBtn).toBeDisabled();

    await userEvent.clear(inputConfirm);
    await userEvent.type(inputConfirm, 'HAPUS IMPORT #1');
    expect(deleteSubmitBtn).not.toBeDisabled();
  });

  it('dialog mewajibkan centang urai kelompok saat jumlah_tergabung > 0 dan mengirim body DELETE yang benar', async () => {
    let deletePayload: { konfirmasi?: string; urai_kelompok?: boolean } = {};

    server.use(
      http.get('*/imports/1/dampak', () => {
        return HttpResponse.json({
          id: 1,
          nama_file: 'DATA_SEBELUMNYA.xlsx',
          diimport_oleh: 'Rima',
          tanggal_import: '2026-10-18 14:00',
          status: 'aktif',
          jumlah_kunjungan: 50,
          tanggal_awal: '2026-10-01',
          tanggal_akhir: '2026-10-06',
          jumlah_sudah_diisi: 8,
          jumlah_tergabung: 4,
          jumlah_kelompok_terdampak: 2,
        });
      }),
      http.delete('*/imports/1', async ({ request }) => {
        deletePayload = (await request.json()) as { konfirmasi?: string; urai_kelompok?: boolean };
        return HttpResponse.json({
          message: 'Data import DATA_SEBELUMNYA.xlsx berhasil dihapus (50 data kunjungan).',
          jumlah_dihapus: 50,
          jumlah_kelompok_diurai: 2,
        });
      })
    );

    renderImportPage('admin_pic');

    const hapusBtn = await screen.findByRole('button', { name: /Hapus data file ini/i });
    await userEvent.click(hapusBtn);

    expect(
      await screen.findByText('4 kunjungan tergabung dalam 2 kelompok tagihan')
    ).toBeInTheDocument();

    const checkboxUrai = screen.getByLabelText(/Urai kelompok tagihan terkait lalu hapus/i);
    expect(checkboxUrai).not.toBeChecked();

    const deleteSubmitBtn = screen.getByRole('button', { name: /Hapus data$/i });
    const inputConfirm = screen.getByLabelText(/Ketik persis/i);

    await userEvent.type(inputConfirm, 'HAPUS IMPORT #1');
    expect(deleteSubmitBtn).toBeDisabled();

    await userEvent.click(checkboxUrai);
    expect(checkboxUrai).toBeChecked();
    expect(deleteSubmitBtn).not.toBeDisabled();

    await userEvent.click(deleteSubmitBtn);

    expect(deletePayload).toEqual({
      konfirmasi: 'HAPUS IMPORT #1',
      urai_kelompok: true,
    });

    expect(await screen.findByText('50 data dihapus')).toBeInTheDocument();
    expect(screen.queryByText('Hapus Data File Ini')).not.toBeInTheDocument();
  });
});

describe('ImportPage - TAHAP F15: PIC Selection per File', () => {
  const mockUserOptions = [
    { id: 1, name: 'Rima', username: 'rima', role: 'admin_pic' },
    { id: 2, name: 'Yuni', username: 'yuni', role: 'pic' },
    { id: 3, name: 'Budi', username: 'budi', role: 'pic' },
  ];

  beforeEach(() => {
    sessionStorage.clear();

    server.use(
      http.get('*/users/options', () => {
        return HttpResponse.json({
          data: mockUserOptions,
        });
      }),
      http.get('*/imports', () => {
        return HttpResponse.json({
          data: [
            {
              id: 101,
              nama_file: 'RJ_OKTOBER_UJI.xlsx',
              jenis_sumber: 'rawat_jalan',
              tanggal_awal: '2026-10-01',
              tanggal_akhir: '2026-10-06',
              jumlah_baru: 25,
              jumlah_dilewati: 2,
              status: 'aktif',
              pic: { id: 2, name: 'Yuni' },
              diimport_oleh: 'Rima',
              created_at: '2026-10-25 10:00:00',
            },
          ],
        });
      }),
      http.get('*/imports/preview/:token/baris', () => {
        return HttpResponse.json({
          data: mockBarisList,
          meta: {
            current_page: 1,
            per_page: 50,
            total: mockBarisList.length,
            last_page: 1,
          },
        });
      })
    );
  });

  it('role admin_pic menampilkan select PIC untuk data file ini, role pic menampilkan teks hanya-baca', async () => {
    server.use(
      http.post('*/imports/preview', () => HttpResponse.json(mockPreviewResponseRJ))
    );

    // 1. Tes role admin_pic
    const { unmount } = renderImportPage('admin_pic');
    const inputAdmin = document.getElementById('file-upload') as HTMLInputElement;
    const file1 = new File(['dummy'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(inputAdmin, { target: { files: [file1] } });

    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();
    const picSelect = await screen.findByLabelText(/PIC untuk data file ini/i);
    expect(picSelect).toBeInTheDocument();
    expect(picSelect).toHaveValue('1'); // Default = user login (Rima id: 1)
    expect(screen.getByRole('option', { name: 'Yuni' })).toBeInTheDocument();
    expect(screen.getByRole('option', { name: 'Budi' })).toBeInTheDocument();
    unmount();

    // 2. Tes role pic biasa
    renderImportPage('pic');
    const inputPic = document.getElementById('file-upload') as HTMLInputElement;
    const file2 = new File(['dummy'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(inputPic, { target: { files: [file2] } });

    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();
    expect(screen.queryByLabelText(/PIC untuk data file ini/i)).not.toBeInTheDocument();
    expect(screen.getByText(/PIC:\s*Rima/i)).toBeInTheDocument();
  });

  it('pilihan PIC per tab tersimpan di state dan pratinjau ulang mereset pilihan ke default', async () => {
    let previewCall = 0;
    server.use(
      http.post('*/imports/preview', () => {
        previewCall++;
        if (previewCall % 2 === 0) {
          return HttpResponse.json(mockPreviewResponseIGD);
        }
        return HttpResponse.json(mockPreviewResponseRJ);
      })
    );

    renderImportPage('admin_pic');

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const fileRJ = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const fileIGD = new File(['igd'], 'DATA_IGD.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [fileRJ, fileIGD] } });

    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();

    // Tab 1 (Rawat Jalan) aktif: ubah PIC ke Yuni (id: 2)
    const selectTab1 = await screen.findByLabelText(/PIC untuk data file ini/i);
    expect(selectTab1).toHaveValue('1');
    await userEvent.selectOptions(selectTab1, '2');
    expect(selectTab1).toHaveValue('2');

    // Pindah ke Tab 2 (IGD)
    const tabIGD = screen.getByText(/IGD \(120 baris\)/i);
    await userEvent.click(tabIGD);

    // Tab 2 harusnya default Rima (id: 1)
    const selectTab2 = await screen.findByLabelText(/PIC untuk data file ini/i);
    expect(selectTab2).toHaveValue('1');

    // Ubah Tab 2 ke Budi (id: 3)
    await userEvent.selectOptions(selectTab2, '3');
    expect(selectTab2).toHaveValue('3');

    // Pindah kembali ke Tab 1 (Rawat Jalan)
    const tabRJ = screen.getByText(/Rawat Jalan \(670 baris\)/i);
    await userEvent.click(tabRJ);

    // Tab 1 tetap Yuni (id: 2)
    const selectTab1Again = await screen.findByLabelText(/PIC untuk data file ini/i);
    expect(selectTab1Again).toHaveValue('2');

    // Reset pratinjau ulang (klik Ganti file)
    const resetBtn = screen.getByRole('button', { name: /Ganti file/i });
    await userEvent.click(resetBtn);

    // Upload ulang: pilihan harus reset ke default
    const fileRJReload = new File(['rj-reload'], 'RAWAT_JALAN_RELOAD.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const inputReload = document.getElementById('file-upload') as HTMLInputElement;
    fireEvent.change(inputReload, { target: { files: [fileRJReload] } });
    const selectReset = await screen.findByLabelText(/PIC untuk data file ini/i);
    expect(selectReset).toHaveValue('1');
  });

  it('tombol "Terapkan ke semua file" menyalin PIC tab aktif ke semua tab', async () => {
    let previewCall = 0;
    server.use(
      http.post('*/imports/preview', () => {
        previewCall++;
        if (previewCall === 2) {
          return HttpResponse.json(mockPreviewResponseIGD);
        }
        return HttpResponse.json(mockPreviewResponseRJ);
      })
    );

    renderImportPage('admin_pic');

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const fileRJ = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const fileIGD = new File(['igd'], 'DATA_IGD.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [fileRJ, fileIGD] } });

    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();

    // Tab 1 aktif: pilih Yuni (id: 2)
    const selectTab1 = await screen.findByLabelText(/PIC untuk data file ini/i);
    await userEvent.selectOptions(selectTab1, '2');

    // Klik tombol "Terapkan ke semua file"
    const applyAllBtn = screen.getByRole('button', { name: /Terapkan ke semua file/i });
    await userEvent.click(applyAllBtn);

    // Pindah ke Tab 2 (IGD)
    const tabIGD = screen.getByText(/IGD \(120 baris\)/i);
    await userEvent.click(tabIGD);

    // Tab 2 sekarang juga harus bernilai 2 (Yuni)
    const selectTab2 = await screen.findByLabelText(/PIC untuk data file ini/i);
    expect(selectTab2).toHaveValue('2');
  });

  it('menampilkan ringkasan singkat "{Jenis} -> {PIC}" dan mengirim pic_id serta pic_per_token yang berbeda', async () => {
    let receivedPayload: {
      preview_tokens?: string[];
      pic_id?: number;
      pic_per_token?: Record<string, number>;
    } = {};

    let previewCall = 0;
    server.use(
      http.post('*/imports/preview', () => {
        previewCall++;
        if (previewCall === 2) {
          return HttpResponse.json(mockPreviewResponseIGD);
        }
        return HttpResponse.json(mockPreviewResponseRJ);
      }),
      http.post('*/imports/batch', async ({ request }) => {
        receivedPayload = (await request.json()) as typeof receivedPayload;
        return HttpResponse.json({
          data: [
            {
              import_id: 201,
              nama_file: 'RAWAT_JALAN.xlsx',
              jenis_sumber: 'rawat_jalan',
              tanggal_awal: '2026-10-01',
              tanggal_akhir: '2026-10-06',
              jumlah_baru: 670,
              jumlah_dilewati: 0,
              jumlah_error: 0,
              jumlah_sep_invalid: 1,
              diimport_oleh: 'Rima',
              pic: { id: 1, name: 'Rima' },
              created_at: '2026-10-25 10:00:00',
            },
            {
              import_id: 202,
              nama_file: 'DATA_IGD.xlsx',
              jenis_sumber: 'igd',
              tanggal_awal: '2026-10-01',
              tanggal_akhir: '2026-10-06',
              jumlah_baru: 100,
              jumlah_dilewati: 20,
              jumlah_error: 0,
              jumlah_sep_invalid: 5,
              diimport_oleh: 'Rima',
              pic: { id: 2, name: 'Yuni' },
              created_at: '2026-10-25 10:00:00',
            },
          ],
        });
      })
    );

    renderImportPage('admin_pic');

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const fileRJ = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const fileIGD = new File(['igd'], 'DATA_IGD.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [fileRJ, fileIGD] } });

    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();

    // Tab 1 (Rawat Jalan) tetap Rima (id: 1)
    // Pindah ke Tab 2 (IGD) dan ubah PIC ke Yuni (id: 2)
    const tabIGD = screen.getByText(/IGD \(120 baris\)/i);
    await userEvent.click(tabIGD);
    const selectIGD = await screen.findByLabelText(/PIC untuk data file ini/i);
    await userEvent.selectOptions(selectIGD, '2');

    // Ringkasan per file: "Rawat Jalan -> Rima" dan "IGD -> Yuni"
    expect(screen.getByText('Rawat Jalan -> Rima')).toBeInTheDocument();
    expect(screen.getByText('IGD -> Yuni')).toBeInTheDocument();

    // Klik tombol konfirmasi semua
    const confirmBtn = screen.getByRole('button', { name: /Konfirmasi semua \(2 file\)/i });
    await userEvent.click(confirmBtn);

    // Payload batch:
    // pic_id = 1 (default Rima)
    // pic_per_token HANYA memuat token IGD yang bernilai 2 (berbeda dari default)
    expect(receivedPayload.pic_id).toBe(1);
    expect(receivedPayload.preview_tokens).toEqual([
      mockPreviewResponseRJ.preview_token,
      mockPreviewResponseIGD.preview_token,
    ]);
    expect(receivedPayload.pic_per_token).toEqual({
      [mockPreviewResponseIGD.preview_token]: 2,
    });

    // Langkah 3: menampilkan PIC penanggung jawab di kartu hasil
    expect(await screen.findByText('Import Berhasil Diselesaikan')).toBeInTheDocument();
    expect(screen.getAllByText(/PIC penanggung jawab:/i).length).toBeGreaterThan(0);
  });

  it('konfirmasi file tunggal mengirim pic_id yang dipilih', async () => {
    let singlePayload: { preview_token?: string; pic_id?: number } = {};

    server.use(
      http.post('*/imports/preview', () => HttpResponse.json(mockPreviewResponseRJ)),
      http.post('*/imports', async ({ request }) => {
        singlePayload = (await request.json()) as typeof singlePayload;
        return HttpResponse.json({
          import_id: 301,
          nama_file: 'RAWAT_JALAN.xlsx',
          jenis_sumber: 'rawat_jalan',
          jumlah_baru: 670,
          jumlah_dilewati: 0,
          pic: { id: 3, name: 'Budi' },
          diimport_oleh: 'Rima',
        });
      })
    );

    renderImportPage('admin_pic');

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const fileRJ = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [fileRJ] } });

    expect(await screen.findByText('2 · Pratinjau')).toBeInTheDocument();

    // Pilih Budi (id: 3)
    const select = await screen.findByLabelText(/PIC untuk data file ini/i);
    await userEvent.selectOptions(select, '3');

    // Klik "Konfirmasi file ini"
    const confirmSingleBtn = screen.getByRole('button', { name: /Konfirmasi file ini/i });
    await userEvent.click(confirmSingleBtn);

    expect(singlePayload).toEqual({
      preview_token: mockPreviewResponseRJ.preview_token,
      pic_id: 3,
    });
    expect(await screen.findByText('Import Berhasil Diselesaikan')).toBeInTheDocument();
  });

  it('riwayat import menampilkan kolom PIC dan dialog Hapus Import menampilkan PIC penanggung jawab', async () => {
    server.use(
      http.get('*/imports/101/dampak', () => {
        return HttpResponse.json({
          id: 101,
          nama_file: 'RJ_OKTOBER_UJI.xlsx',
          diimport_oleh: 'Rima',
          tanggal_import: '2026-10-25 10:00:00',
          status: 'aktif',
          jumlah_kunjungan: 25,
          tanggal_awal: '2026-10-01',
          tanggal_akhir: '2026-10-06',
          jumlah_sudah_diisi: 0,
          jumlah_tergabung: 0,
          jumlah_kelompok_terdampak: 0,
          pic: { id: 2, name: 'Yuni' },
        });
      })
    );

    renderImportPage('admin_pic');

    // Tabel Riwayat
    expect(await screen.findByText('RJ_OKTOBER_UJI.xlsx')).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'PIC' })).toBeInTheDocument();
    expect(screen.getByText('Yuni')).toBeInTheDocument();

    // Buka dialog hapus
    const hapusBtn = screen.getByRole('button', { name: /Hapus data file ini/i });
    await userEvent.click(hapusBtn);

    expect(await screen.findByText('Hapus Data File Ini')).toBeInTheDocument();
    expect(screen.getByText('PIC penanggung jawab:')).toBeInTheDocument();
    expect(screen.getAllByText('Yuni').length).toBeGreaterThan(0);
  });

  it('menangani error 403 dan 422 dengan pesan di banner alert', async () => {
    let mockStatus = 403;
    let mockErrorMsg = 'Hanya Admin PIC yang dapat memilih PIC.';

    server.use(
      http.post('*/imports/preview', () => HttpResponse.json(mockPreviewResponseRJ)),
      http.post('*/imports/batch', () => {
        return HttpResponse.json({ message: mockErrorMsg }, { status: mockStatus });
      })
    );

    renderImportPage('admin_pic');

    const input = document.getElementById('file-upload') as HTMLInputElement;
    const file = new File(['rj'], 'RAWAT_JALAN.xlsx', {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    fireEvent.change(input, { target: { files: [file] } });

    // 1. Error 403
    const confirmBtn = await screen.findByRole('button', {
      name: /Konfirmasi semua \(1 file\)/i,
    });
    await userEvent.click(confirmBtn);

    const alertBanner403 = await screen.findByRole('alert');
    expect(alertBanner403).toHaveTextContent('Hanya Admin PIC yang dapat memilih PIC.');

    // 2. Error 422
    mockStatus = 422;
    mockErrorMsg = 'PIC tidak ditemukan atau tidak aktif';
    await userEvent.click(confirmBtn);

    const alertBanner422 = await screen.findByRole('alert');
    expect(alertBanner422).toHaveTextContent('PIC tidak ditemukan atau tidak aktif');
  });
});
