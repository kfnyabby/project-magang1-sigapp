import React from 'react';
import { useQuery } from '@tanstack/react-query';
import { masterApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { KunjunganFilterParams } from '@/api/types';
import { Search, X } from 'lucide-react';
import { cn } from '@/lib/utils';

interface KunjunganFilterBarProps {
  filters: KunjunganFilterParams;
  searchInput: string;
  setSearchInput: (val: string) => void;
  updateFilters: (params: Partial<KunjunganFilterParams>, resetPage?: boolean) => void;
  resetAllFilters: () => void;
}

export const KunjunganFilterBar: React.FC<KunjunganFilterBarProps> = ({
  filters,
  searchInput,
  setSearchInput,
  updateFilters,
  resetAllFilters,
}) => {
  // Master data queries cached with long staleTime
  const { data: jenisLayananList = [] } = useQuery({
    queryKey: queryKeys.master.resource('jenis-layanan'),
    queryFn: () => masterApi.list('jenis-layanan'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: potensiPendingList = [] } = useQuery({
    queryKey: queryKeys.master.resource('potensi-pending'),
    queryFn: () => masterApi.list('potensi-pending'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: subKategoriList = [] } = useQuery({
    queryKey: queryKeys.master.resource('sub-kategori'),
    queryFn: () => masterApi.list('sub-kategori'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: statusKlaimList = [] } = useQuery({
    queryKey: queryKeys.master.resource('status-klaim'),
    queryFn: () => masterApi.list('status-klaim'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: statusKendalaList = [] } = useQuery({
    queryKey: queryKeys.master.resource('status-kendala'),
    queryFn: () => masterApi.list('status-kendala'),
    staleTime: 10 * 60 * 1000,
  });

  const { data: picList = [] } = useQuery({
    queryKey: queryKeys.master.usersOptions,
    queryFn: masterApi.userOptions,
    staleTime: 10 * 60 * 1000,
  });

  // Filter sub-kategori list by selected potensi_pending_id
  const filteredSubKategori = filters.potensi_pending_id
    ? subKategoriList.filter(
        (s) => String(s.potensi_pending_id) === String(filters.potensi_pending_id)
      )
    : [];

  const isBelumDiisi = filters.belum_diisi === 'true';

  const hasActiveFilters =
    Boolean(filters.tanggal_dari) ||
    Boolean(filters.tanggal_sampai) ||
    Boolean(filters.jenis_layanan_id) ||
    Boolean(filters.potensi_pending_id) ||
    Boolean(filters.sub_kategori_id) ||
    Boolean(filters.status_klaim_id) ||
    Boolean(filters.status_kendala_id) ||
    Boolean(filters.pic_id) ||
    Boolean(filters.sep_jenis) ||
    Boolean(filters.sep_bersama) ||
    Boolean(filters.import_batch_id) ||
    Boolean(filters.per_page) ||
    Boolean(filters.belum_diisi) ||
    Boolean(filters.peran_gabung) ||
    Boolean(filters.kelompok_id) ||
    Boolean(searchInput);

  return (
    <div className="space-y-2.5">
      {/* Baris 1: Filter Dropdowns dan Search */}
      <div className="flex flex-wrap items-center gap-2">
        {/* Rentang Tanggal */}
        <div className="flex items-center gap-1 bg-white border border-border rounded-control px-2.5 py-1.5 shadow-sm text-xs">
          <input
            type="date"
            aria-label="Tanggal Dari"
            value={filters.tanggal_dari || ''}
            onChange={(e) => updateFilters({ tanggal_dari: e.target.value })}
            className="bg-transparent text-ink focus:outline-none text-xs"
          />
          <span className="text-ink-secondary">–</span>
          <input
            type="date"
            aria-label="Tanggal Sampai"
            value={filters.tanggal_sampai || ''}
            onChange={(e) => updateFilters({ tanggal_sampai: e.target.value })}
            className="bg-transparent text-ink focus:outline-none text-xs"
          />
        </div>

        {/* Jenis Layanan */}
        <select
          aria-label="Filter Jenis Layanan"
          value={filters.jenis_layanan_id || ''}
          onChange={(e) => updateFilters({ jenis_layanan_id: e.target.value })}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="">Jenis layanan ▾</option>
          {jenisLayananList.map((jl) => (
            <option key={jl.id} value={jl.id}>
              {jl.nama}
            </option>
          ))}
        </select>

        {/* Kategori (Potensi Pending) */}
        <select
          aria-label="Filter Kategori"
          value={filters.potensi_pending_id || ''}
          onChange={(e) => {
            const nextKategori = e.target.value;
            // Mengganti kategori mengosongkan sub-kategori sesuai PRD
            updateFilters({
              potensi_pending_id: nextKategori,
              sub_kategori_id: undefined,
            });
          }}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="">Kategori ▾</option>
          {potensiPendingList.map((pp) => (
            <option key={pp.id} value={pp.id}>
              {pp.nama}
            </option>
          ))}
        </select>

        {/* Sub-kategori (Hanya jika kategori dipilih dan memiliki sub-kategori) */}
        {filteredSubKategori.length > 0 && (
          <select
            aria-label="Filter Sub-kategori"
            value={filters.sub_kategori_id || ''}
            onChange={(e) => updateFilters({ sub_kategori_id: e.target.value })}
            className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
          >
            <option value="">Sub-kategori ▾</option>
            {filteredSubKategori.map((sub) => (
              <option key={sub.id} value={sub.id}>
                {sub.nama}
              </option>
            ))}
          </select>
        )}

        {/* Status Klaim */}
        <select
          aria-label="Filter Status Klaim"
          value={filters.status_klaim_id || ''}
          onChange={(e) => updateFilters({ status_klaim_id: e.target.value })}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="">Status klaim ▾</option>
          {statusKlaimList.map((sk) => (
            <option key={sk.id} value={sk.id}>
              {sk.nama}
            </option>
          ))}
        </select>

        {/* Status Kendala */}
        <select
          aria-label="Filter Status Kendala"
          value={filters.status_kendala_id || ''}
          onChange={(e) => updateFilters({ status_kendala_id: e.target.value })}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="">Status kendala ▾</option>
          {statusKendalaList.map((sk) => (
            <option key={sk.id} value={sk.id}>
              {sk.nama}
            </option>
          ))}
        </select>

        {/* PIC */}
        <select
          aria-label="Filter PIC"
          value={filters.pic_id || ''}
          onChange={(e) => updateFilters({ pic_id: e.target.value })}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="">PIC ▾</option>
          {picList.map((u) => (
            <option key={u.id} value={u.id}>
              {u.name}
            </option>
          ))}
        </select>

        {/* Jenis SEP */}
        <select
          aria-label="Filter Jenis SEP"
          value={filters.sep_jenis || ''}
          onChange={(e) => updateFilters({ sep_jenis: e.target.value })}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="">Jenis SEP ▾</option>
          <option value="valid">Valid</option>
          <option value="rawat_inap">Rawat Inap</option>
          <option value="tidak_valid">Tidak Valid</option>
          <option value="batal">Batal</option>
        </select>

        {/* Kontrol SEP Bersama */}
        <select
          aria-label="Filter SEP Bersama"
          value={filters.sep_bersama ?? ''}
          onChange={(e) => updateFilters({ sep_bersama: e.target.value || undefined })}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="">SEP bersama: Semua</option>
          <option value="true">SEP bersama: Ya</option>
          <option value="false">SEP bersama: Tidak</option>
        </select>

        {/* Pemilih Per Page */}
        <select
          aria-label="Filter Per Halaman"
          value={filters.per_page || 50}
          onChange={(e) => updateFilters({ per_page: Number(e.target.value) })}
          className="bg-white border border-border rounded-control px-3 py-1.5 shadow-sm text-xs text-ink focus:outline-none focus:ring-1 focus:ring-teal cursor-pointer"
        >
          <option value="25">25 / halaman</option>
          <option value="50">50 / halaman</option>
          <option value="100">100 / halaman</option>
        </select>

        {/* Kotak Pencarian */}
        <div className="relative flex-1 min-w-[200px]">
          <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-ink-secondary">
            <Search className="w-3.5 h-3.5" />
          </div>
          <input
            type="text"
            value={searchInput}
            onChange={(e) => setSearchInput(e.target.value)}
            placeholder="Cari No. RM / nama..."
            aria-label="Cari No. RM atau nama"
            className="w-full pl-8 pr-3 py-1.5 text-xs bg-white border border-border rounded-control text-ink placeholder:text-ink-secondary/60 focus:outline-none focus:ring-1 focus:ring-teal shadow-sm"
          />
          {searchInput && (
            <button
              type="button"
              onClick={() => {
                setSearchInput('');
                updateFilters({ q: undefined });
              }}
              className="absolute inset-y-0 right-0 pr-2.5 flex items-center text-ink-secondary hover:text-ink"
              aria-label="Hapus pencarian"
            >
              <X className="w-3.5 h-3.5" />
            </button>
          )}
        </div>
      </div>

      {/* Baris 2: Toggle Belum Diisi, Lencana Import, & Reset Filter */}
      <div className="flex flex-wrap items-center gap-2">
        <button
          type="button"
          onClick={() => {
            updateFilters({ belum_diisi: isBelumDiisi ? undefined : 'true' });
          }}
          className={cn(
            'px-3 py-1 text-xs font-medium rounded-control border transition-colors shadow-sm',
            isBelumDiisi
              ? 'bg-ink text-white border-ink'
              : 'bg-white text-ink border-border hover:bg-surface'
          )}
        >
          Belum diisi
        </button>

        {filters.import_batch_id && (
          <span className="inline-flex items-center gap-1.5 px-2.5 py-1 bg-surface-tableHeader border border-border text-ink rounded-control text-xs font-medium shadow-sm">
            <span>File import #{filters.import_batch_id}</span>
            <button
              type="button"
              aria-label={`Hapus filter file import #${filters.import_batch_id}`}
              onClick={() => updateFilters({ import_batch_id: undefined })}
              className="text-ink-secondary hover:text-ink focus:outline-none p-0.5 rounded transition-colors"
            >
              <X className="w-3.5 h-3.5" />
            </button>
          </span>
        )}

        {hasActiveFilters && (
          <button
            type="button"
            onClick={resetAllFilters}
            className="text-xs text-ink-secondary hover:text-ink underline-offset-2 hover:underline ml-2 flex items-center gap-1"
          >
            <X className="w-3 h-3" />
            Reset filter
          </button>
        )}
      </div>
    </div>
  );
};
