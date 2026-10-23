import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen, waitFor, fireEvent } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import { ToastProvider } from '@/components/ui/Toast';
import { AuthProvider } from '@/context/AuthContext';
import { setToken, setStoredUser } from '@/lib/auth';
import { EditKasusDrawer } from '@/features/kunjungan/EditKasusDrawer';
import { PemberitahuanPage } from '@/features/pemberitahuan/PemberitahuanPage';
import { ImportPage } from '@/features/imports/ImportPage';
import { MasterDataPage } from '@/features/admin/MasterDataPage';
import { AppLayout } from '@/components/layout/AppLayout';
import { Kunjungan, PemberitahuanRencanaItem, MasterItem } from '@/api/types';

// Synthetic Test Data
const mockMasterPotensi: MasterItem[] = [
  {
    id: 1,
    nama: 'Pre Kemoterapi',
    prioritas: 1,
    ada_gabung: true,
    strategi_gabung: 'latest_tindakan',
    butuh_tanggal_rencana: true,
    label_tanggal_rencana: 'Tanggal rencana kemoterapi',
    is_active: true,
    is_system: true,
  },
  {
    id: 2,
    nama: 'Laporan Tindakan',
    prioritas: 2,
    ada_gabung: false,
    strategi_gabung: null,
    butuh_tanggal_rencana: false,
    label_tanggal_rencana: null,
    is_active: true,
    is_system: true,
  },
];

const mockKunjunganRencana: Kunjungan = {
  id: 201,
  id_kunjungan_simrs: 4001,
  tgl_registrasi: '2026-10-10 08:30',
  no_rm: '000000888',
  nama_pasien: 'Pasien Uji Rencana',
  jenis_layanan: { id: 1, nama: 'Poli Bedah Onkologi', exclude_fragmentasi: false },
  no_sep: '0205R0121026V000888',
  sep_valid: true,
  sep_jenis: 'valid',
  sep_efektif: 'valid',
  sep_ditandai: false,
  sep_override: null,
  sep_bersama: { jumlah_kunjungan: 1 },
  potensi_pending: { id: 1, nama: 'Pre Kemoterapi' },
  sub_kategori: null,
  kendala: 'Rencana siklus ke-2',
  tanggal_rencana: '2026-10-15',
  pemberitahuan_baru: 1,
  tindak_lanjut: 'Periksa darah lengkap sebelum tindakan',
  status_kendala: { id: 1, nama: 'Belum selesai' },
  status_klaim: { id: 1, nama: 'Tahan' },
  pic: { id: 1, name: 'Petugas A' },
  kelompok_id: null,
  peran_gabung: null,
  tarif: 250000,
  version: 2,
};

const mockPemberitahuanItem: PemberitahuanRencanaItem = {
  id: 501,
  status: 'baru',
  tanggal: '2026-10-15',
  rencana: {
    id: 201,
    no_rm: '000000888',
    nama_pasien: 'Pasien Uji Rencana',
    potensi_pending_id: 1,
    kategori: 'Pre Kemoterapi',
    label_tanggal: 'Tanggal rencana kemoterapi',
    tanggal_rencana: '2026-10-15',
    pic: 'Petugas A',
  },
  cocok: {
    id: 202,
    tgl_registrasi: '2026-10-15 09:15',
    jenis_layanan: 'Kemoterapi Rawat Jalan',
    no_sep: '0205R0121026V000889',
    sep_efektif: 'valid',
    kelompok_id: null,
  },
  ditangani_oleh: null,
  ditangani_pada: null,
};

const createTestClient = () =>
  new QueryClient({
    defaultOptions: {
      queries: { retry: false, staleTime: Infinity },
    },
  });

describe('TAHAP F12: Tanggal Rencana & Pemberitahuan', () => {
  beforeEach(() => {
    setToken('token-uji-f12');
    setStoredUser({ id: 1, name: 'Petugas A', role: 'admin_pic' });

    // Setup base MSW routes
    server.use(
      http.get('*/master/potensi-pending', () => {
        return HttpResponse.json({ data: mockMasterPotensi });
      }),
      http.get('*/master/sub-kategori', () => {
        return HttpResponse.json({ data: [] });
      }),
      http.get('*/master/status-kendala', () => {
        return HttpResponse.json({
          data: [{ id: 1, nama: 'Belum selesai' }, { id: 2, nama: 'Selesai' }],
        });
      }),
      http.get('*/master/status-klaim', () => {
        return HttpResponse.json({
          data: [{ id: 1, nama: 'Tahan' }, { id: 2, nama: 'Layak' }],
        });
      }),
      http.get('*/users/options', () => {
        return HttpResponse.json({
          data: [{ id: 1, name: 'Petugas A' }],
        });
      }),
      http.get('*/kunjungan/201', () => {
        return HttpResponse.json(mockKunjunganRencana);
      }),
      http.get('*/pemberitahuan/ringkasan', () => {
        return HttpResponse.json({ jumlah_baru: 3 });
      }),
      http.get('*/pemberitahuan', () => {
        return HttpResponse.json({
          data: [mockPemberitahuanItem],
          meta: { current_page: 1, per_page: 20, total: 1, last_page: 1 },
        });
      })
    );
  });

  describe('1. EditKasusDrawer Tanggal Rencana & Post-Save Match Dialog', () => {
    it('menampilkan input tanggal rencana bila kategori terpilih butuh_tanggal_rencana dan mengosongkan bila beralih kategori', async () => {
      const user = userEvent.setup();
      const queryClient = createTestClient();

      render(
        <QueryClientProvider client={queryClient}>
          <ToastProvider>
            <EditKasusDrawer
              isOpen={true}
              onClose={vi.fn()}
              kunjunganId={201}
            />
          </ToastProvider>
        </QueryClientProvider>
      );

      // Pastikan label custom dari kategori ditampilkan
      await waitFor(() => {
        expect(screen.getByText('Tanggal rencana kemoterapi')).toBeInTheDocument();
      });

      const inputTanggal = screen.getByLabelText('Tanggal rencana kemoterapi') as HTMLInputElement;
      expect(inputTanggal).toBeInTheDocument();
      expect(inputTanggal.value).toBe('2026-10-15');
      // Minimal tanggal adalah tanggal registrasi (2026-10-10)
      expect(inputTanggal.min).toBe('2026-10-10');

      // Ganti ke kategori yang tidak memakai tanggal rencana: "Laporan Tindakan"
      const kategoriSelect = screen.getByLabelText('Kategori');
      await user.selectOptions(kategoriSelect, '2');

      // Input tanggal harus hilang dan berganti keterangan kecil
      expect(screen.queryByLabelText('Tanggal rencana kemoterapi')).not.toBeInTheDocument();
      expect(screen.getByText('Kategori ini tidak memakai tanggal rencana.')).toBeInTheDocument();
    });

    it('memetakan error 422 tanggal_rencana ke pesan kesalahan formulir', async () => {
      let patchCalled = false;
      server.use(
        http.patch('*/kunjungan/201', () => {
          patchCalled = true;
          return HttpResponse.json(
            {
              message: 'Validasi gagal.',
              errors: {
                tanggal_rencana: ['Tanggal rencana tidak sesuai dengan jadwal tindakan.'],
              },
            },
            { status: 422 }
          );
        })
      );

      const user = userEvent.setup();
      const queryClient = createTestClient();

      render(
        <QueryClientProvider client={queryClient}>
          <ToastProvider>
            <EditKasusDrawer
              isOpen={true}
              onClose={vi.fn()}
              kunjunganId={201}
            />
          </ToastProvider>
        </QueryClientProvider>
      );

      await waitFor(() => {
        expect(screen.getByDisplayValue('Rencana siklus ke-2')).toBeInTheDocument();
      });

      // Ubah tanggal rencana (valid format & >= min agar lolos HTML5 constraint validation)
      const inputTanggal = screen.getByLabelText('Tanggal rencana kemoterapi');
      fireEvent.change(inputTanggal, { target: { value: '2026-10-20' } });

      const submitButton = screen.getByRole('button', { name: /Simpan perubahan/i });
      await user.click(submitButton);

      await waitFor(() => {
        expect(patchCalled).toBe(true);
      });

      await waitFor(() => {
        expect(
          screen.getByText('Tanggal rencana tidak sesuai dengan jadwal tindakan.')
        ).toBeInTheDocument();
      });
    });

    it('setelah simpan, bila pemberitahuan_baru > 0, menampilkan dialog kecocokan dan membuka dialog gabung tagihan saat Buat kelompok diklik', async () => {
      const user = userEvent.setup();
      const queryClient = createTestClient();
      const onOpenMerge = vi.fn();
      const onClose = vi.fn();

      server.use(
        http.patch('*/kunjungan/201', () => {
          return HttpResponse.json({
            ...mockKunjunganRencana,
            kendala: 'Kendala terbarui',
            pemberitahuan_baru: 1,
            version: 3,
          });
        })
      );

      render(
        <QueryClientProvider client={queryClient}>
          <ToastProvider>
            <EditKasusDrawer
              isOpen={true}
              onClose={onClose}
              kunjunganId={201}
              onOpenMerge={onOpenMerge}
            />
          </ToastProvider>
        </QueryClientProvider>
      );

      await waitFor(() => {
        expect(screen.getByDisplayValue('Rencana siklus ke-2')).toBeInTheDocument();
      });

      // Ubah field kendala agar ada diff yang dikirim
      const inputKendala = screen.getByLabelText('Kendala');
      await user.clear(inputKendala);
      await user.type(inputKendala, 'Kendala terbarui');

      const submitButton = screen.getByRole('button', { name: /Simpan perubahan/i });
      await user.click(submitButton);

      // Dialog kecocokan harus muncul
      await waitFor(() => {
        expect(
          screen.getByText(/Sudah ada kunjungan pasien ini pada/i)
        ).toBeInTheDocument();
      });

      expect(screen.getByText('Kemoterapi Rawat Jalan')).toBeInTheDocument();
      expect(screen.getByText('0205R0121026V000889')).toBeInTheDocument();

      // Klik "Buat kelompok"
      const btnBuatKelompok = screen.getByRole('button', { name: /Buat kelompok/i });
      await user.click(btnBuatKelompok);

      expect(onOpenMerge).toHaveBeenCalledWith(
        expect.objectContaining({ id: 201 }),
        202,
        1
      );
    });
  });

  describe('2. Sidebar Badge & Halaman Pemberitahuan', () => {
    it('sidebar menampilkan lencana jumlah pemberitahuan baru', async () => {
      const queryClient = createTestClient();

      render(
        <QueryClientProvider client={queryClient}>
          <MemoryRouter initialEntries={['/']}>
            <AuthProvider>
              <ToastProvider>
                <AppLayout />
              </ToastProvider>
            </AuthProvider>
          </MemoryRouter>
        </QueryClientProvider>
      );

      await waitFor(() => {
        const badge = screen.getByTestId('pemberitahuan-badge');
        expect(badge).toBeInTheDocument();
        expect(badge).toHaveTextContent('3');
      });
    });

    it('halaman /pemberitahuan menampilkan kartu, filter, dan aksi tandai ditangani serta abaikan', async () => {
      let patchPayload: { id?: number; status?: string } = {};

      server.use(
        http.patch('*/pemberitahuan/:id', async ({ params, request }) => {
          const body = (await request.json()) as { status: string };
          patchPayload = { id: Number(params.id), status: body.status };
          return HttpResponse.json({
            ...mockPemberitahuanItem,
            status: body.status,
          });
        })
      );

      const user = userEvent.setup();
      const queryClient = createTestClient();

      render(
        <QueryClientProvider client={queryClient}>
          <MemoryRouter initialEntries={['/pemberitahuan']}>
            <ToastProvider>
              <PemberitahuanPage />
            </ToastProvider>
          </MemoryRouter>
        </QueryClientProvider>
      );

      // Kartu pemberitahuan tampil
      await waitFor(() => {
        expect(screen.getByTestId('pemberitahuan-card-501')).toBeInTheDocument();
      });

      expect(screen.getByText('Pasien Uji Rencana')).toBeInTheDocument();
      expect(screen.getByText('000000888')).toBeInTheDocument();
      expect(screen.getByText('Pre Kemoterapi')).toBeInTheDocument();
      expect(screen.getByText('Kemoterapi Rawat Jalan')).toBeInTheDocument();
      expect(screen.getByText('0205R0121026V000889')).toBeInTheDocument();

      // Filter "Semua"
      const btnSemua = screen.getByRole('button', { name: 'Semua' });
      await user.click(btnSemua);

      // Filter "Milik saya"
      const cbSaya = screen.getByRole('checkbox', { name: /Milik saya/i });
      await user.click(cbSaya);
      expect(cbSaya).toBeChecked();

      // Klik "Tandai ditangani"
      const btnDitangani = screen.getByRole('button', { name: /Tandai ditangani/i });
      await user.click(btnDitangani);

      await waitFor(() => {
        expect(patchPayload).toEqual({ id: 501, status: 'ditangani' });
      });

      // Klik "Abaikan"
      const btnAbaikan = screen.getByRole('button', { name: /Abaikan/i });
      await user.click(btnAbaikan);

      await waitFor(() => {
        expect(patchPayload).toEqual({ id: 501, status: 'diabaikan' });
      });
    });
  });

  describe('3. Banner Pasca-Import pada ImportPage', () => {
    it('menampilkan banner dengan tautan ke /pemberitahuan setelah batch confirm sukses bila jumlah_baru > 0', async () => {
      server.use(
        http.get('*/imports', () => {
          return HttpResponse.json({ data: [] });
        }),
        http.post('*/imports/preview', () => {
          return HttpResponse.json({
            preview_token: 'preview-token-123',
            nama_file: 'nuha_okt.xlsx',
            jenis_sumber: 'umum',
            total_baris: 5,
            baris_baru: 5,
            baris_dilewati: 0,
            baris_error: 0,
            jenis_layanan_baru: [],
            ringkasan: { baru: 5, sudah_ada: 0, duplikat_file: 0, ditolak_asuransi: 0, bukan_bpjs: 0, error: 0 },
            sep: { valid: 5, rawat_inap: 0, tidak_valid: 0, batal: 0 },
            sep_bersama: { jumlah_sep: 0, jumlah_kunjungan: 0 },
          });
        }),
        http.get('*/imports/preview/:token/baris', () => {
          return HttpResponse.json({
            data: [],
            meta: { current_page: 1, per_page: 50, total: 0, last_page: 1 },
          });
        }),
        http.post('*/imports/batch', () => {
          return HttpResponse.json({
            message: 'Batch import berhasil diselesaikan.',
            data: [
              {
                import_id: 88,
                nama_file: 'nuha_okt.xlsx',
                jenis_sumber: 'umum',
                tanggal_awal: '2026-10-01',
                tanggal_akhir: '2026-10-15',
                jumlah_baru: 5,
                jumlah_dilewati: 0,
                jumlah_error: 0,
                jumlah_sep_invalid: 0,
                diimport_oleh: 'Petugas A',
                created_at: '2026-10-22 10:00:00',
              },
            ],
            pemberitahuan_rencana: {
              jumlah_baru: 2,
            },
          });
        })
      );

      const user = userEvent.setup();
      const queryClient = createTestClient();

      render(
        <QueryClientProvider client={queryClient}>
          <MemoryRouter initialEntries={['/import']}>
            <AuthProvider>
              <ToastProvider>
                <ImportPage />
              </ToastProvider>
            </AuthProvider>
          </MemoryRouter>
        </QueryClientProvider>
      );

      // Unggah file dummy
      const file = new File(['content'], 'nuha_okt.xlsx', {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      });
      const fileInput = document.querySelector('input[type="file"]') as HTMLInputElement;
      expect(fileInput).toBeInTheDocument();
      await user.upload(fileInput, file);

      // Masuk ke langkah 2 (pratinjau)
      await waitFor(() => {
        expect(screen.getByText(/Konfirmasi semua/i)).toBeInTheDocument();
      });

      // Konfirmasi batch
      const btnKonfirmasi = screen.getByRole('button', { name: /Konfirmasi semua/i });
      await user.click(btnKonfirmasi);

      // Langkah 3: Banner pemberitahuan harus muncul
      await waitFor(() => {
        expect(screen.getByTestId('banner-pemberitahuan-rencana')).toBeInTheDocument();
      });

      expect(
        screen.getByText(/2 kunjungan baru cocok dengan rencana kasus!/i)
      ).toBeInTheDocument();
      expect(screen.getByRole('link', { name: /Lihat Pemberitahuan/i })).toHaveAttribute(
        'href',
        '/pemberitahuan'
      );
    });
  });

  describe('4. Master Data Potensi Pending', () => {
    it('menampilkan kolom Tanggal Rencana pada tabel Potensi Pending dan formulir dialog pengaturan', async () => {
      server.use(
        http.get('*/admin/master/potensi-pending', () => {
          return HttpResponse.json({ data: mockMasterPotensi });
        })
      );

      const user = userEvent.setup();
      const queryClient = createTestClient();

      render(
        <QueryClientProvider client={queryClient}>
          <MemoryRouter initialEntries={['/admin/master-data']}>
            <ToastProvider>
              <MasterDataPage />
            </ToastProvider>
          </MemoryRouter>
        </QueryClientProvider>
      );

      // Klik tab Potensi Pending
      const tabPotensi = screen.getByRole('button', { name: 'Potensi Pending' });
      await user.click(tabPotensi);

      // Header kolom "Tanggal Rencana" harus ada
      await waitFor(() => {
        expect(screen.getByRole('columnheader', { name: 'Tanggal Rencana' })).toBeInTheDocument();
      });

      // Baris tabel menampilkan "Tanggal rencana kemoterapi"
      expect(screen.getByText('Tanggal rencana kemoterapi')).toBeInTheDocument();

      // Buka dialog tambah Potensi Pending
      const btnTambah = screen.getByRole('button', { name: /Tambah Potensi Pending/i });
      await user.click(btnTambah);

      // Dialog harus memiliki checkbox "Pakai tanggal rencana"
      await waitFor(() => {
        expect(
          screen.getByLabelText(/Pakai tanggal rencana/i)
        ).toBeInTheDocument();
      });

      const cbRencana = screen.getByLabelText(/Pakai tanggal rencana/i);
      expect(cbRencana).not.toBeChecked();

      // Centang checkbox -> input label muncul
      await user.click(cbRencana);
      expect(cbRencana).toBeChecked();

      expect(screen.getByLabelText(/Label tanggal rencana/i)).toBeInTheDocument();
    });
  });
});
