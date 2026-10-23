import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Plus, RefreshCw, AlertCircle, Shield, Check, Minus } from 'lucide-react';
import { MasterItem } from '@/api/types';
import { adminMasterApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { Badge } from '@/components/ui/Badge';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/api/client';
import {
  MasterItemDialog,
  MasterResourceSlug,
} from './components/MasterItemDialog';

interface TabItem {
  slug: MasterResourceSlug;
  label: string;
}

const TABS: TabItem[] = [
  { slug: 'jenis-layanan', label: 'Jenis Layanan' },
  { slug: 'potensi-pending', label: 'Potensi Pending' },
  { slug: 'sub-kategori', label: 'Sub-kategori' },
  { slug: 'status-kendala', label: 'Status Kendala' },
  { slug: 'status-klaim', label: 'Status Klaim' },
];

export const MasterDataPage: React.FC = () => {
  const queryClient = useQueryClient();
  const { success, error, info } = useToast();

  const [activeTab, setActiveTab] = useState<MasterResourceSlug>('jenis-layanan');
  const [filterPotensiId, setFilterPotensiId] = useState<number | ''>('');
  const [isDialogOpen, setIsDialogOpen] = useState(false);
  const [itemToEdit, setItemToEdit] = useState<MasterItem | null>(null);

  // Fetch list of potensi pending for sub-kategori parent dropdown & labels
  const { data: potensiList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.adminMaster.resource('potensi-pending'),
    queryFn: () => adminMasterApi.list('potensi-pending'),
    staleTime: 5 * 60 * 1000,
  });

  // Fetch master data for current active tab
  const {
    data: items = [],
    isLoading,
    isError,
    error: loadError,
    refetch,
    isFetching,
  } = useQuery<MasterItem[]>({
    queryKey: queryKeys.adminMaster.resource(activeTab, {
      potensi_pending_id: activeTab === 'sub-kategori' ? filterPotensiId || undefined : undefined,
    }),
    queryFn: () =>
      adminMasterApi.list(activeTab, {
        potensi_pending_id:
          activeTab === 'sub-kategori' && filterPotensiId !== ''
            ? Number(filterPotensiId)
            : undefined,
      }),
  });

  // Toggle active/inactive mutation
  const toggleMutation = useMutation({
    mutationFn: ({ id, is_active }: { id: number; is_active: boolean }) =>
      adminMasterApi.update(activeTab, id, { is_active }),
    onSuccess: (_, variables) => {
      queryClient.invalidateQueries({
        queryKey: queryKeys.adminMaster.all,
      });
      // also invalidate public master cache so case table picks it up
      queryClient.invalidateQueries({
        queryKey: queryKeys.master.resource(activeTab),
      });
      success(`Status berhasil diubah menjadi ${variables.is_active ? 'Aktif' : 'Nonaktif'}.`);
    },
    onError: (err: unknown) => {
      const msg =
        err instanceof ApiError ? err.message : 'Gagal memperbarui status keaktifan.';
      error(msg);
    },
  });

  const handleOpenAdd = () => {
    setItemToEdit(null);
    setIsDialogOpen(true);
  };

  const handleOpenEdit = (item: MasterItem) => {
    setItemToEdit(item);
    setIsDialogOpen(true);
  };

  const handleToggleActive = (item: MasterItem) => {
    if (item.is_system) {
      info('Item sistem tidak dapat dinonaktifkan.');
      return;
    }
    const nextStatus = !(item.is_active ?? true);
    toggleMutation.mutate({ id: item.id, is_active: nextStatus });
  };

  const currentTabLabel = TABS.find((t) => t.slug === activeTab)?.label || 'Master Data';

  return (
    <div className="p-8 space-y-6">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-xl font-bold text-ink">Master Data</h1>
          <p className="text-xs text-ink-secondary mt-1">
            Pengelolaan jenis layanan, potensi pending, sub-kategori, status kendala, dan status klaim.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => refetch()}
            disabled={isFetching}
            className="flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-ink-secondary bg-white border border-border rounded-control hover:bg-slate-50 transition-colors shadow-sm disabled:opacity-50"
            title="Muat ulang data"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${isFetching ? 'animate-spin' : ''}`} />
            <span>Segarkan</span>
          </button>
          <button
            type="button"
            onClick={handleOpenAdd}
            className="flex items-center gap-1.5 px-3.5 py-2 text-xs font-medium text-white bg-teal hover:bg-teal/90 rounded-control shadow-sm transition-colors"
          >
            <Plus className="w-4 h-4" />
            <span>Tambah {currentTabLabel}</span>
          </button>
        </div>
      </div>

      {/* Tabs */}
      <div className="border-b border-border flex items-center gap-2 overflow-x-auto">
        {TABS.map((tab) => {
          const isActive = activeTab === tab.slug;
          return (
            <button
              key={tab.slug}
              type="button"
              onClick={() => {
                setActiveTab(tab.slug);
                setFilterPotensiId('');
              }}
              className={`px-4 py-2.5 text-xs font-medium border-b-2 transition-colors whitespace-nowrap ${
                isActive
                  ? 'border-teal text-teal font-semibold'
                  : 'border-transparent text-ink-secondary hover:text-ink hover:border-slate-300'
              }`}
            >
              {tab.label}
            </button>
          );
        })}
      </div>

      {/* Sub-kategori: Filter Kategori Induk */}
      {activeTab === 'sub-kategori' && (
        <div className="flex items-center gap-3 bg-white p-3.5 rounded-card border border-border shadow-sm">
          <span className="text-xs font-medium text-ink">Filter Kategori Induk:</span>
          <select
            value={filterPotensiId}
            onChange={(e) =>
              setFilterPotensiId(e.target.value === '' ? '' : Number(e.target.value))
            }
            aria-label="Filter Kategori Induk"
            className="px-3 py-1.5 text-xs border border-border rounded-control bg-white text-ink focus:outline-none focus:ring-1 focus:ring-teal min-w-[220px]"
          >
            <option value="">Semua Kategori</option>
            {potensiList.map((p) => (
              <option key={p.id} value={p.id}>
                {p.nama}
              </option>
            ))}
          </select>
        </div>
      )}

      {/* Content Table Card */}
      <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden">
        {isLoading ? (
          <div className="p-12 text-center text-ink-secondary space-y-2">
            <div className="w-6 h-6 border-2 border-teal border-t-transparent rounded-full animate-spin mx-auto" />
            <p className="text-xs">Memuat data {currentTabLabel}...</p>
          </div>
        ) : isError ? (
          <div className="p-12 text-center space-y-3">
            <AlertCircle className="w-8 h-8 text-bad mx-auto" />
            <p className="text-xs text-bad font-medium">
              Gagal memuat data {currentTabLabel}:{' '}
              {loadError instanceof Error ? loadError.message : 'Terjadi kesalahan sistem'}
            </p>
            <button
              type="button"
              onClick={() => refetch()}
              className="px-3.5 py-1.5 text-xs bg-white border border-border rounded-control text-ink hover:bg-slate-50 transition-colors"
            >
              Coba Lagi
            </button>
          </div>
        ) : items.length === 0 ? (
          <div className="p-12 text-center text-ink-secondary space-y-1">
            <p className="text-xs font-medium text-ink">
              Belum ada data untuk {currentTabLabel}.
            </p>
            <p className="text-[11px]">
              Klik tombol &ldquo;Tambah {currentTabLabel}&rdquo; untuk membuat entri baru.
            </p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs border-collapse">
              <thead>
                <tr className="bg-table-header text-ink font-semibold border-b border-border select-none">
                  <th className="py-2.5 px-4 w-12 text-center">No</th>

                  {activeTab === 'jenis-layanan' && (
                    <>
                      <th className="py-2.5 px-4">Nama Jenis Layanan</th>
                      <th className="py-2.5 px-4 text-center">Kemoterapi</th>
                      <th className="py-2.5 px-4 text-center">Exclude Fragmentasi</th>
                    </>
                  )}

                  {activeTab === 'potensi-pending' && (
                    <>
                      <th className="py-2.5 px-4 text-center w-20">Prioritas</th>
                      <th className="py-2.5 px-4">Nama Kategori</th>
                      <th className="py-2.5 px-4 text-center">Ada Gabung</th>
                      <th className="py-2.5 px-4">Strategi Gabung</th>
                      <th className="py-2.5 px-4 text-center">Tanggal Rencana</th>
                    </>
                  )}

                  {activeTab === 'sub-kategori' && (
                    <>
                      <th className="py-2.5 px-4">Kategori Induk</th>
                      <th className="py-2.5 px-4">Nama Sub-kategori</th>
                    </>
                  )}

                  {(activeTab === 'status-kendala' || activeTab === 'status-klaim') && (
                    <>
                      <th className="py-2.5 px-4">Nama Status</th>
                      <th className="py-2.5 px-4">Warna / Indikator</th>
                      <th className="py-2.5 px-4 text-center">Tipe</th>
                    </>
                  )}

                  <th className="py-2.5 px-4 text-center">Status</th>
                  <th className="py-2.5 px-4 text-center w-40">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {items.map((item, index) => {
                  const isItemActive = item.is_active ?? true;
                  const isSystem = Boolean(item.is_system);

                  // Resolve parent category name for sub-kategori
                  const parentName =
                    item.potensi_pending?.nama ||
                    potensiList.find((p) => p.id === item.potensi_pending_id)?.nama ||
                    '-';

                  return (
                    <tr
                      key={item.id}
                      className="hover:bg-slate-50 transition-colors text-ink"
                    >
                      <td className="py-2.5 px-4 text-center text-ink-secondary">
                        {index + 1}
                      </td>

                      {/* Jenis Layanan */}
                      {activeTab === 'jenis-layanan' && (
                        <>
                          <td className="py-2.5 px-4 font-medium">{item.nama}</td>
                          <td className="py-2.5 px-4 text-center">
                            {item.is_kemo ? (
                              <span className="inline-flex items-center text-teal font-medium">
                                <Check className="w-3.5 h-3.5 mr-1" /> Ya
                              </span>
                            ) : (
                              <span className="inline-flex items-center text-ink-secondary">
                                <Minus className="w-3.5 h-3.5" />
                              </span>
                            )}
                          </td>
                          <td className="py-2.5 px-4 text-center">
                            {item.exclude_fragmentasi ? (
                              <span className="inline-flex items-center text-amber-600 font-medium">
                                <Check className="w-3.5 h-3.5 mr-1" /> Ya
                              </span>
                            ) : (
                              <span className="inline-flex items-center text-ink-secondary">
                                <Minus className="w-3.5 h-3.5" />
                              </span>
                            )}
                          </td>
                        </>
                      )}

                      {/* Potensi Pending */}
                      {activeTab === 'potensi-pending' && (
                        <>
                          <td className="py-2.5 px-4 text-center font-bold text-teal">
                            {item.prioritas ?? '-'}
                          </td>
                          <td className="py-2.5 px-4 font-medium">{item.nama}</td>
                          <td className="py-2.5 px-4 text-center">
                            {item.ada_gabung ? (
                              <Badge variant="blue">Ya</Badge>
                            ) : (
                              <span className="text-ink-secondary">-</span>
                            )}
                          </td>
                          <td className="py-2.5 px-4 font-mono text-[11px] text-ink-secondary">
                            {item.strategi_gabung ? (
                              <span className="text-ink font-sans">
                                {item.strategi_gabung === 'first_or_highest_tarif'
                                  ? 'Pertama atau Bertarif Tertinggi'
                                  : item.strategi_gabung === 'highest_tarif'
                                  ? 'Bertarif Tertinggi'
                                  : item.strategi_gabung === 'latest_tindakan'
                                  ? 'Tindakan Terakhir'
                                  : item.strategi_gabung}
                              </span>
                            ) : (
                              '-'
                            )}
                          </td>
                          <td className="py-2.5 px-4 text-center">
                            {item.butuh_tanggal_rencana ? (
                              <div className="flex flex-col items-center">
                                <Badge variant="blue">Ya</Badge>
                                {item.label_tanggal_rencana && (
                                  <span className="text-[11px] text-ink-secondary mt-0.5 max-w-[120px] truncate" title={item.label_tanggal_rencana}>
                                    {item.label_tanggal_rencana}
                                  </span>
                                )}
                              </div>
                            ) : (
                              <span className="text-ink-secondary">-</span>
                            )}
                          </td>
                        </>
                      )}

                      {/* Sub-kategori */}
                      {activeTab === 'sub-kategori' && (
                        <>
                          <td className="py-2.5 px-4 text-ink-secondary font-medium">
                            {parentName}
                          </td>
                          <td className="py-2.5 px-4 font-medium text-ink">
                            {item.nama}
                          </td>
                        </>
                      )}

                      {/* Status Kendala / Status Klaim */}
                      {(activeTab === 'status-kendala' || activeTab === 'status-klaim') && (
                        <>
                          <td className="py-2.5 px-4 font-medium">{item.nama}</td>
                          <td className="py-2.5 px-4">
                            {item.warna ? (
                              <div className="flex items-center gap-1.5">
                                <span
                                  className="w-3 h-3 rounded-full border border-slate-300"
                                  style={{ backgroundColor: item.warna }}
                                />
                                <span className="font-mono text-[11px] text-ink-secondary">
                                  {item.warna}
                                </span>
                              </div>
                            ) : (
                              <span className="text-ink-secondary">-</span>
                            )}
                          </td>
                          <td className="py-2.5 px-4 text-center">
                            {isSystem ? (
                              <Badge variant="blue" className="gap-1 inline-flex items-center">
                                <Shield className="w-3 h-3" /> Sistem
                              </Badge>
                            ) : (
                              <span className="text-ink-secondary">Kustom</span>
                            )}
                          </td>
                        </>
                      )}

                      {/* Status Keaktifan */}
                      <td className="py-2.5 px-4 text-center">
                        <Badge variant={isItemActive ? 'ok' : 'gray'}>
                          {isItemActive ? 'Aktif' : 'Nonaktif'}
                        </Badge>
                      </td>

                      {/* Aksi */}
                      <td className="py-2.5 px-4 text-center">
                        <div className="flex items-center justify-center gap-1.5">
                          {/* Ubah */}
                          <button
                            type="button"
                            onClick={() => handleOpenEdit(item)}
                            disabled={isSystem}
                            title={isSystem ? 'Item sistem tidak dapat diubah' : 'Ubah data'}
                            className="px-2 py-1 text-[11px] font-medium text-teal hover:bg-teal/10 rounded-control transition-colors disabled:opacity-40 disabled:hover:bg-transparent"
                          >
                            Ubah
                          </button>

                          <span className="text-slate-300">|</span>

                          {/* Toggle Aktif/Nonaktif */}
                          <button
                            type="button"
                            onClick={() => handleToggleActive(item)}
                            disabled={isSystem || toggleMutation.isPending}
                            title={
                              isSystem
                                ? 'Item sistem tidak dapat dinonaktifkan'
                                : isItemActive
                                ? 'Nonaktifkan item'
                                : 'Aktifkan item'
                            }
                            className={`px-2 py-1 text-[11px] font-medium rounded-control transition-colors disabled:opacity-40 disabled:hover:bg-transparent ${
                              isItemActive
                                ? 'text-bad hover:bg-bad/10'
                                : 'text-ok hover:bg-ok/10'
                            }`}
                          >
                            {isItemActive ? 'Nonaktifkan' : 'Aktifkan'}
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Modal Dialog Tambah / Ubah */}
      <MasterItemDialog
        isOpen={isDialogOpen}
        onClose={() => setIsDialogOpen(false)}
        resource={activeTab}
        itemToEdit={itemToEdit}
        potensiList={potensiList}
        onSuccess={() => {
          queryClient.invalidateQueries({
            queryKey: queryKeys.adminMaster.all,
          });
          queryClient.invalidateQueries({
            queryKey: queryKeys.master.resource(activeTab),
          });
        }}
      />
    </div>
  );
};
