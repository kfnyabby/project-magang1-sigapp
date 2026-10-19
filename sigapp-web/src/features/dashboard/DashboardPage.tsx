import React, { useState, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  Calendar,
  AlertCircle,
  Loader2,
  ChevronLeft,
  ChevronRight,
  RefreshCw,
  BarChart3,
  TrendingUp,
  FolderOpen,
} from 'lucide-react';
import {
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  Tooltip,
  Legend,
  CartesianGrid,
  LineChart,
  Line,
  Cell,
} from 'recharts';
import { dashboardApi, masterApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import {
  DashboardRingkasanResponse,
  DashboardTrenResponse,
  MasterItem,
} from '@/api/types';

// Palette token warna Recharts sesuai AGENTS.md
const CHART_COLORS = [
  '#0F766E', // teal
  '#0B4F8A', // blue
  '#7A4A04', // amb / kuning
  '#4B2E9A', // rawat inap / ungu
  '#9B1C12', // bad / merah
  '#0B5A3A', // ok / hijau
  '#3F4E58', // gray / abu
  '#0D6861', // teal hover
  '#14202B', // ink
];

function getMonthDateRange(yearMonth: string) {
  const [year, month] = yearMonth.split('-').map(Number);
  const startDate = `${yearMonth}-01`;
  const lastDay = new Date(year, month, 0).getDate();
  const endDate = `${yearMonth}-${String(lastDay).padStart(2, '0')}`;
  return { startDate, endDate };
}

function getSixMonthsRange(currentYearMonth: string) {
  const [year, month] = currentYearMonth.split('-').map(Number);
  const pastDate = new Date(year, month - 6, 1);
  const dari = `${pastDate.getFullYear()}-${String(pastDate.getMonth() + 1).padStart(2, '0')}`;
  const sampai = currentYearMonth;
  return { dari, sampai };
}

export const DashboardPage: React.FC = () => {
  const navigate = useNavigate();

  // Periode bulan (default bulan berjalan: YYYY-MM)
  const [bulan, setBulan] = useState<string>(() => {
    return new Date().toISOString().slice(0, 7);
  });

  // Query master data potensi-pending untuk pemetaan nama kategori -> id
  const { data: potensiList = [] } = useQuery<MasterItem[]>({
    queryKey: queryKeys.master.resource('potensi-pending'),
    queryFn: () => masterApi.list('potensi-pending'),
    staleTime: 10 * 60 * 1000,
  });

  // Query data ringkasan dashboard
  const {
    data: ringkasan,
    isLoading: isLoadingRingkasan,
    isFetching: isFetchingRingkasan,
    isError: isErrorRingkasan,
    refetch: refetchRingkasan,
  } = useQuery<DashboardRingkasanResponse>({
    queryKey: queryKeys.dashboard.ringkasan({ bulan }),
    queryFn: () => dashboardApi.ringkasan({ bulan }),
  });

  // Hitung rentang 6 bulan untuk tren
  const { dari: trenDari, sampai: trenSampai } = useMemo(() => {
    return getSixMonthsRange(bulan);
  }, [bulan]);

  // Query data tren 6 bulan
  const {
    data: trenResponse,
    isLoading: isLoadingTren,
    isError: isErrorTren,
    refetch: refetchTren,
  } = useQuery<DashboardTrenResponse>({
    queryKey: queryKeys.dashboard.tren({ dari: trenDari, sampai: trenSampai }),
    queryFn: () => dashboardApi.tren({ dari: trenDari, sampai: trenSampai }),
  });

  // Navigasi bulan sebelumnya & berikutnya
  const handlePrevMonth = () => {
    const [y, m] = bulan.split('-').map(Number);
    const prevDate = new Date(y, m - 2, 1);
    const prevStr = `${prevDate.getFullYear()}-${String(prevDate.getMonth() + 1).padStart(2, '0')}`;
    setBulan(prevStr);
  };

  const handleNextMonth = () => {
    const [y, m] = bulan.split('-').map(Number);
    const nextDate = new Date(y, m, 1);
    const nextStr = `${nextDate.getFullYear()}-${String(nextDate.getMonth() + 1).padStart(2, '0')}`;
    setBulan(nextStr);
  };

  // Handler klik batang kategori -> pindah ke /kasus dengan filter periode & kategori
  const handleCategoryClick = (categoryName?: string) => {
    if (!categoryName) return;

    const matched = potensiList.find(
      (p) => p.nama.toLowerCase() === categoryName.toLowerCase()
    );

    const { startDate, endDate } = getMonthDateRange(bulan);
    const params = new URLSearchParams();
    params.set('tanggal_dari', startDate);
    params.set('tanggal_sampai', endDate);
    if (matched) {
      params.set('potensi_pending_id', String(matched.id));
    }

    navigate(`/kasus?${params.toString()}`);
  };

  // Transform data tren untuk Recharts LineChart
  const { trendChartData, trendCategories } = useMemo(() => {
    const rawData = trenResponse?.data || [];
    if (rawData.length === 0) {
      return { trendChartData: [], trendCategories: [] };
    }

    const categoriesSet = new Set<string>();
    const monthsSet = new Set<string>();

    rawData.forEach((item) => {
      categoriesSet.add(item.potensi_pending);
      monthsSet.add(item.bulan);
    });

    const categories = Array.from(categoriesSet).sort();
    const sortedMonths = Array.from(monthsSet).sort();

    const chartData = sortedMonths.map((m) => {
      const row: Record<string, string | number> = { bulan: m };
      categories.forEach((cat) => {
        const entry = rawData.find(
          (d) => d.bulan === m && d.potensi_pending === cat
        );
        row[cat] = entry ? entry.jumlah : 0;
      });
      return row;
    });

    return { trendChartData: chartData, trendCategories: categories };
  }, [trenResponse]);

  const isEmpty = ringkasan && ringkasan.total_kunjungan === 0;

  return (
    <div className="p-8 space-y-6">
      {/* Header & Periode Picker */}
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-ink">Dashboard</h1>
          <p className="text-xs text-ink-secondary mt-0.5">
            Ringkasan statistik klaim BPJS rawat jalan RS Semen Gresik
          </p>
        </div>

        {/* Pemilih Periode Bulan */}
        <div className="flex items-center gap-2">
          <div className="flex items-center bg-white border border-border rounded-control p-1 shadow-sm text-xs text-ink">
            <button
              type="button"
              onClick={handlePrevMonth}
              aria-label="Bulan sebelumnya"
              className="p-1 text-ink-secondary hover:text-ink hover:bg-surface rounded-control transition-colors"
            >
              <ChevronLeft className="w-4 h-4" />
            </button>
            <div className="flex items-center gap-1.5 px-2">
              <Calendar className="w-3.5 h-3.5 text-ink-secondary shrink-0" />
              <label htmlFor="periode-bulan-input" className="sr-only">
                Pilih Periode Bulan
              </label>
              <input
                id="periode-bulan-input"
                type="month"
                aria-label="Pilih Periode Bulan"
                value={bulan}
                onChange={(e) => setBulan(e.target.value)}
                className="bg-transparent text-ink text-xs font-medium focus:outline-none cursor-pointer"
              />
            </div>
            <button
              type="button"
              onClick={handleNextMonth}
              aria-label="Bulan berikutnya"
              className="p-1 text-ink-secondary hover:text-ink hover:bg-surface rounded-control transition-colors"
            >
              <ChevronRight className="w-4 h-4" />
            </button>
          </div>

          <button
            type="button"
            onClick={() => {
              refetchRingkasan();
              refetchTren();
            }}
            disabled={isFetchingRingkasan}
            aria-label="Perbarui data"
            className="p-2 bg-white border border-border hover:bg-surface text-ink-secondary hover:text-ink rounded-control shadow-sm transition-colors"
          >
            <RefreshCw
              className={`w-3.5 h-3.5 ${isFetchingRingkasan ? 'animate-spin text-teal' : ''}`}
            />
          </button>
        </div>
      </div>

      {/* State Memuat (Loading) */}
      {isLoadingRingkasan ? (
        <div className="bg-white rounded-card border border-border p-16 text-center shadow-sm flex flex-col items-center justify-center gap-3">
          <Loader2 className="w-8 h-8 animate-spin text-teal" />
          <p className="text-xs text-ink-secondary">
            Memuat ringkasan dashboard...
          </p>
        </div>
      ) : isErrorRingkasan || !ringkasan ? (
        /* State Error */
        <div className="bg-white rounded-card border border-border p-12 text-center shadow-sm">
          <AlertCircle className="w-8 h-8 text-bad mx-auto mb-2" />
          <h2 className="text-sm font-semibold text-bad mb-1">
            Gagal Memuat Data Dashboard
          </h2>
          <p className="text-xs text-ink-secondary max-w-md mx-auto mb-4">
            Terjadi kesalahan saat memuat data statistik untuk periode {bulan}. Silakan coba kembali.
          </p>
          <button
            type="button"
            onClick={() => refetchRingkasan()}
            className="px-4 py-2 bg-teal hover:bg-teal-hover text-white text-xs font-medium rounded-control shadow-sm transition-colors"
          >
            Coba Lagi
          </button>
        </div>
      ) : isEmpty ? (
        /* State Kosong (total_kunjungan === 0) */
        <div className="bg-white rounded-card border border-border p-16 text-center shadow-sm">
          <div className="w-12 h-12 rounded-full bg-surface text-ink-secondary flex items-center justify-center mx-auto mb-3">
            <FolderOpen className="w-6 h-6" />
          </div>
          <h2 className="text-base font-semibold text-ink mb-1">
            Belum ada data untuk periode ini
          </h2>
          <p className="text-xs text-ink-secondary max-w-sm mx-auto">
            Tidak ditemukan kunjungan rawat jalan pada periode {bulan}. Pilih bulan lain atau import data baru melalui menu Import NUHA.
          </p>
        </div>
      ) : (
        /* Konten Dashboard */
        <div className="space-y-6">
          {/* Baris 6 Kartu Angka (Stat Cards) */}
          <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
            {/* Total Kunjungan */}
            <div className="bg-white border border-border rounded-card p-4 shadow-sm">
              <div className="text-2xl font-bold text-ink">
                {ringkasan.total_kunjungan.toLocaleString('id-ID')}
              </div>
              <div className="text-xs text-ink-secondary mt-1 font-medium">
                Total Kunjungan
              </div>
            </div>

            {/* Kasus Pending */}
            <div className="bg-white border border-border rounded-card p-4 shadow-sm">
              <div className="text-2xl font-bold text-teal">
                {ringkasan.total_kasus_pending.toLocaleString('id-ID')}
              </div>
              <div className="text-xs text-ink-secondary mt-1 font-medium">
                Kasus Pending
              </div>
            </div>

            {/* Digabung */}
            <div className="bg-white border border-border rounded-card p-4 shadow-sm">
              <div className="text-2xl font-bold text-[#0B4F8A]">
                {ringkasan.total_digabung.toLocaleString('id-ID')}
              </div>
              <div className="text-xs text-ink-secondary mt-1 font-medium">
                Digabung
              </div>
            </div>

            {/* Rawat Inap */}
            <div className="bg-white border border-border rounded-card p-4 shadow-sm">
              <div className="text-2xl font-bold text-[#4B2E9A]">
                {ringkasan.sep.rawat_inap.toLocaleString('id-ID')}
              </div>
              <div className="text-xs text-ink-secondary mt-1 font-medium">
                Rawat Inap
              </div>
            </div>

            {/* SEP Tidak Valid */}
            <div className="bg-white border border-border rounded-card p-4 shadow-sm">
              <div className="text-2xl font-bold text-bad">
                {ringkasan.sep.tidak_valid.toLocaleString('id-ID')}
              </div>
              <div className="text-xs text-ink-secondary mt-1 font-medium">
                SEP Tidak Valid
              </div>
            </div>

            {/* Belum Diisi */}
            <div className="bg-white border border-border rounded-card p-4 shadow-sm">
              <div className="text-2xl font-bold text-[#7A4A04]">
                {ringkasan.belum_diisi.toLocaleString('id-ID')}
              </div>
              <div className="text-xs text-ink-secondary mt-1 font-medium">
                Belum Diisi
              </div>
            </div>
          </div>

          {/* Grid Grafik: Row 1 */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Grafik Batang 1: Per Kategori Potensi Pending */}
            <div className="bg-white border border-border rounded-card p-5 shadow-sm space-y-3">
              <div className="flex items-center justify-between">
                <div>
                  <h3 className="font-semibold text-ink text-sm flex items-center gap-1.5">
                    <BarChart3 className="w-4 h-4 text-teal" />
                    Kasus per Kategori Potensi Pending
                  </h3>
                  <p className="text-[11px] text-ink-secondary mt-0.5">
                    Klik batang kategori untuk melihat daftar kasus di Tabel Kasus
                  </p>
                </div>
              </div>

              {ringkasan.per_potensi_pending.length === 0 ? (
                <div className="h-64 flex items-center justify-center text-xs text-ink-secondary">
                  Belum ada kategori yang terisi pada periode ini.
                </div>
              ) : (
                <>
                  <div className="h-64 w-full">
                    <ResponsiveContainer width="100%" height="100%">
                      <BarChart
                        data={ringkasan.per_potensi_pending}
                        margin={{ top: 10, right: 10, left: -10, bottom: 25 }}
                      >
                        <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F1" />
                        <XAxis
                          dataKey="nama"
                          tick={{ fill: '#4A5B66', fontSize: 11 }}
                          interval={0}
                          angle={-15}
                          textAnchor="end"
                        />
                        <YAxis tick={{ fill: '#4A5B66', fontSize: 11 }} allowDecimals={false} />
                        <Tooltip
                          contentStyle={{
                            backgroundColor: '#FFFFFF',
                            borderColor: '#D5DDDB',
                            borderRadius: '6px',
                            fontSize: '12px',
                          }}
                          formatter={(value) => [`${value ?? 0} kasus`, 'Jumlah']}
                        />
                        <Bar
                          dataKey="jumlah"
                          name="Kasus"
                          fill="#0F766E"
                          radius={[4, 4, 0, 0]}
                          onClick={(entry: unknown) => {
                            const rec = entry as { nama?: string; payload?: { nama?: string } } | null;
                            handleCategoryClick(rec?.nama || rec?.payload?.nama);
                          }}
                          className="cursor-pointer"
                        >
                          {ringkasan.per_potensi_pending.map((_entry, index) => (
                            <Cell
                              key={`cell-${index}`}
                              fill={CHART_COLORS[index % CHART_COLORS.length]}
                            />
                          ))}
                        </Bar>
                      </BarChart>
                    </ResponsiveContainer>
                  </div>

                  {/* Tombol Cepat Kategori untuk Aksesibilitas */}
                  <div className="flex flex-wrap items-center gap-1.5 pt-2 border-t border-border/60">
                    <span className="text-[11px] text-ink-secondary mr-1">Filter cepat:</span>
                    {ringkasan.per_potensi_pending.map((entry) => (
                      <button
                        key={entry.nama}
                        type="button"
                        onClick={() => handleCategoryClick(entry.nama)}
                        className="px-2 py-0.5 bg-surface hover:bg-border text-ink text-[11px] rounded-control border border-border/80 transition-colors"
                      >
                        {entry.nama} ({entry.jumlah})
                      </button>
                    ))}
                  </div>
                </>
              )}
            </div>

            {/* Grafik Batang 2: Per Status Klaim */}
            <div className="bg-white border border-border rounded-card p-5 shadow-sm space-y-3">
              <div>
                <h3 className="font-semibold text-ink text-sm flex items-center gap-1.5">
                  <BarChart3 className="w-4 h-4 text-[#0B4F8A]" />
                  Distribusi Status Klaim
                </h3>
                <p className="text-[11px] text-ink-secondary mt-0.5">
                  Rincian status kelayakan dan proses penyelesaian klaim
                </p>
              </div>

              {ringkasan.per_status_klaim.length === 0 ? (
                <div className="h-64 flex items-center justify-center text-xs text-ink-secondary">
                  Belum ada status klaim yang terisi pada periode ini.
                </div>
              ) : (
                <div className="h-64 w-full">
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart
                      data={ringkasan.per_status_klaim}
                      margin={{ top: 10, right: 10, left: -10, bottom: 25 }}
                    >
                      <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F1" />
                      <XAxis
                        dataKey="nama"
                        tick={{ fill: '#4A5B66', fontSize: 11 }}
                        interval={0}
                        angle={-15}
                        textAnchor="end"
                      />
                      <YAxis tick={{ fill: '#4A5B66', fontSize: 11 }} allowDecimals={false} />
                      <Tooltip
                        contentStyle={{
                          backgroundColor: '#FFFFFF',
                          borderColor: '#D5DDDB',
                          borderRadius: '6px',
                          fontSize: '12px',
                        }}
                        formatter={(value) => [`${value ?? 0} kasus`, 'Jumlah']}
                      />
                      <Bar
                        dataKey="jumlah"
                        name="Status Klaim"
                        fill="#0B4F8A"
                        radius={[4, 4, 0, 0]}
                      />
                    </BarChart>
                  </ResponsiveContainer>
                </div>
              )}
            </div>
          </div>

          {/* Grid Grafik: Row 2 */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Grafik Batang 3: Per Sub-Kategori (Dikelompokkan per Kategori) */}
            <div className="bg-white border border-border rounded-card p-5 shadow-sm space-y-3">
              <div>
                <h3 className="font-semibold text-ink text-sm flex items-center gap-1.5">
                  <BarChart3 className="w-4 h-4 text-[#7A4A04]" />
                  Sub-Kategori (Dikelompokkan per Kategori)
                </h3>
                <p className="text-[11px] text-ink-secondary mt-0.5">
                  Distribusi detail masalah berdasarkan sub-kategori terkait
                </p>
              </div>

              {ringkasan.per_sub_kategori.length === 0 ? (
                <div className="h-64 flex items-center justify-center text-xs text-ink-secondary">
                  Belum ada sub-kategori yang terisi pada periode ini.
                </div>
              ) : (
                <div className="h-64 w-full">
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart
                      data={ringkasan.per_sub_kategori.map((item) => ({
                        label: `${item.kategori} · ${item.nama}`,
                        nama: item.nama,
                        kategori: item.kategori,
                        jumlah: item.jumlah,
                      }))}
                      margin={{ top: 10, right: 10, left: -10, bottom: 35 }}
                    >
                      <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F1" />
                      <XAxis
                        dataKey="label"
                        tick={{ fill: '#4A5B66', fontSize: 10 }}
                        interval={0}
                        angle={-20}
                        textAnchor="end"
                      />
                      <YAxis tick={{ fill: '#4A5B66', fontSize: 11 }} allowDecimals={false} />
                      <Tooltip
                        contentStyle={{
                          backgroundColor: '#FFFFFF',
                          borderColor: '#D5DDDB',
                          borderRadius: '6px',
                          fontSize: '12px',
                        }}
                        formatter={(value, _name, props: unknown) => {
                          const p = props as { payload?: { kategori: string; nama: string } } | undefined;
                          return [
                            `${value ?? 0} kasus`,
                            p?.payload ? `${p.payload.kategori} · ${p.payload.nama}` : 'Sub-kategori',
                          ];
                        }}
                      />
                      <Bar
                        dataKey="jumlah"
                        name="Sub-kategori"
                        fill="#7A4A04"
                        radius={[4, 4, 0, 0]}
                      />
                    </BarChart>
                  </ResponsiveContainer>
                </div>
              )}
            </div>

            {/* Grafik Batang 4: Beban Kasus per PIC */}
            <div className="bg-white border border-border rounded-card p-5 shadow-sm space-y-3">
              <div>
                <h3 className="font-semibold text-ink text-sm flex items-center gap-1.5">
                  <BarChart3 className="w-4 h-4 text-[#0B5A3A]" />
                  Beban Kasus per PIC
                </h3>
                <p className="text-[11px] text-ink-secondary mt-0.5">
                  Jumlah kasus pending yang ditugaskan kepada masing-masing PIC
                </p>
              </div>

              {ringkasan.per_pic.length === 0 ? (
                <div className="h-64 flex items-center justify-center text-xs text-ink-secondary">
                  Belum ada penugasan PIC pada periode ini.
                </div>
              ) : (
                <div className="h-64 w-full">
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart
                      data={ringkasan.per_pic}
                      margin={{ top: 10, right: 10, left: -10, bottom: 25 }}
                    >
                      <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F1" />
                      <XAxis
                        dataKey="nama"
                        tick={{ fill: '#4A5B66', fontSize: 11 }}
                        interval={0}
                      />
                      <YAxis tick={{ fill: '#4A5B66', fontSize: 11 }} allowDecimals={false} />
                      <Tooltip
                        contentStyle={{
                          backgroundColor: '#FFFFFF',
                          borderColor: '#D5DDDB',
                          borderRadius: '6px',
                          fontSize: '12px',
                        }}
                        formatter={(value) => [`${value ?? 0} kasus`, 'Beban PIC']}
                      />
                      <Bar
                        dataKey="jumlah"
                        name="Beban PIC"
                        fill="#0B5A3A"
                        radius={[4, 4, 0, 0]}
                      />
                    </BarChart>
                  </ResponsiveContainer>
                </div>
              )}
            </div>
          </div>

          {/* Row 3: Garis Tren Kategori (LineChart) */}
          <div className="bg-white border border-border rounded-card p-5 shadow-sm space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 className="font-semibold text-ink text-sm flex items-center gap-1.5">
                  <TrendingUp className="w-4 h-4 text-teal" />
                  Tren Kasus Potensi Pending (6 Bulan Terakhir)
                </h3>
                <p className="text-[11px] text-ink-secondary mt-0.5">
                  Perkembangan kasus per kategori dari {trenDari} sampai {trenSampai}
                </p>
              </div>
            </div>

            {isLoadingTren ? (
              <div className="h-72 flex items-center justify-center text-xs text-ink-secondary gap-2">
                <Loader2 className="w-5 h-5 animate-spin text-teal" />
                <span>Memuat tren kasus...</span>
              </div>
            ) : isErrorTren ? (
              <div className="h-72 flex items-center justify-center text-xs text-bad">
                Gagal memuat grafik tren.
              </div>
            ) : trendChartData.length === 0 ? (
              <div className="h-72 flex items-center justify-center text-xs text-ink-secondary">
                Belum ada data tren pada rentang 6 bulan ini.
              </div>
            ) : (
              <div className="h-72 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart
                    data={trendChartData}
                    margin={{ top: 15, right: 20, left: -10, bottom: 5 }}
                  >
                    <CartesianGrid strokeDasharray="3 3" stroke="#EEF2F1" />
                    <XAxis
                      dataKey="bulan"
                      tick={{ fill: '#4A5B66', fontSize: 11 }}
                    />
                    <YAxis
                      tick={{ fill: '#4A5B66', fontSize: 11 }}
                      allowDecimals={false}
                    />
                    <Tooltip
                      contentStyle={{
                        backgroundColor: '#FFFFFF',
                        borderColor: '#D5DDDB',
                        borderRadius: '6px',
                        fontSize: '12px',
                      }}
                    />
                    <Legend
                      wrapperStyle={{ paddingTop: 10, fontSize: 11 }}
                      iconType="circle"
                    />
                    {trendCategories.map((category, idx) => (
                      <Line
                        key={category}
                        type="monotone"
                        dataKey={category}
                        stroke={CHART_COLORS[idx % CHART_COLORS.length]}
                        strokeWidth={2}
                        dot={{ r: 3 }}
                        activeDot={{ r: 5 }}
                      />
                    ))}
                  </LineChart>
                </ResponsiveContainer>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
