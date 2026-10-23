import { useSearchParams } from 'react-router-dom';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { KunjunganFilterParams } from '@/api/types';

export function useKunjunganFilters() {
  const [searchParams, setSearchParams] = useSearchParams();

  // Parse filters from URL query string
  const filters: KunjunganFilterParams = useMemo(() => {
    const params: KunjunganFilterParams = {};

    const tanggalDari = searchParams.get('tanggal_dari');
    if (tanggalDari) params.tanggal_dari = tanggalDari;

    const tanggalSampai = searchParams.get('tanggal_sampai');
    if (tanggalSampai) params.tanggal_sampai = tanggalSampai;

    const jenisLayananId = searchParams.get('jenis_layanan_id');
    if (jenisLayananId) params.jenis_layanan_id = jenisLayananId;

    const potensiPendingId = searchParams.get('potensi_pending_id');
    if (potensiPendingId) params.potensi_pending_id = potensiPendingId;

    const subKategoriId = searchParams.get('sub_kategori_id');
    if (subKategoriId) params.sub_kategori_id = subKategoriId;

    const statusKlaimId = searchParams.get('status_klaim_id');
    if (statusKlaimId) params.status_klaim_id = statusKlaimId;

    const statusKendalaId = searchParams.get('status_kendala_id');
    if (statusKendalaId) params.status_kendala_id = statusKendalaId;

    const picId = searchParams.get('pic_id');
    if (picId) params.pic_id = picId;

    const sepJenis = searchParams.get('sep_jenis');
    if (sepJenis) params.sep_jenis = sepJenis;

    const sepBersama = searchParams.get('sep_bersama');
    if (sepBersama !== null && sepBersama !== '') params.sep_bersama = sepBersama;

    const belumDiisi = searchParams.get('belum_diisi');
    if (belumDiisi !== null && belumDiisi !== '') params.belum_diisi = belumDiisi;

    const peranGabung = searchParams.get('peran_gabung');
    if (peranGabung) params.peran_gabung = peranGabung;

    const kelompokId = searchParams.get('kelompok_id');
    if (kelompokId) params.kelompok_id = kelompokId;

    const importBatchId = searchParams.get('import_batch_id');
    if (importBatchId) params.import_batch_id = importBatchId;

    const q = searchParams.get('q');
    if (q) params.q = q;

    const page = searchParams.get('page');
    params.page = page ? Math.max(1, parseInt(page, 10)) : 1;

    const perPage = searchParams.get('per_page');
    if (perPage) {
      params.per_page = Math.min(100, Math.max(1, parseInt(perPage, 10)));
    }

    return params;
  }, [searchParams]);

  // Local state for search input to support debounce
  const [searchInput, setSearchInput] = useState<string>(filters.q || '');

  // Keep search input in sync if URL changes externally
  useEffect(() => {
    setSearchInput(filters.q || '');
  }, [filters.q]);

  // Update a single filter or multiple filters
  const updateFilters = useCallback(
    (newParams: Partial<KunjunganFilterParams>, resetPage = true) => {
      setSearchParams((prev) => {
        const next = new URLSearchParams(prev);

        Object.entries(newParams).forEach(([key, val]) => {
          if (val === undefined || val === null || val === '') {
            next.delete(key);
          } else {
            next.set(key, String(val));
          }
        });

        if (resetPage) {
          next.delete('page');
        }

        return next;
      });
    },
    [setSearchParams]
  );

  // Debounced search handler
  useEffect(() => {
    const handler = setTimeout(() => {
      const currentQ = searchParams.get('q') || '';
      if (searchInput !== currentQ) {
        updateFilters({ q: searchInput });
      }
    }, 400);

    return () => clearTimeout(handler);
  }, [searchInput, searchParams, updateFilters]);

  const setPage = useCallback(
    (page: number) => {
      updateFilters({ page: page <= 1 ? undefined : page }, false);
    },
    [updateFilters]
  );

  const resetAllFilters = useCallback(() => {
    setSearchParams(new URLSearchParams());
    setSearchInput('');
  }, [setSearchParams]);

  return {
    filters,
    searchInput,
    setSearchInput,
    updateFilters,
    setPage,
    resetAllFilters,
  };
}
