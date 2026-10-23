<?php

namespace App\Http\Controllers;

use App\Models\Kunjungan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Get dashboard summary aggregates using portable SQL GROUP BY.
     */
    public function ringkasan(Request $request): JsonResponse
    {
        $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'tanggal_dari' => ['nullable', 'date'],
            'tanggal_sampai' => ['nullable', 'date'],
        ]);

        $baseQuery = Kunjungan::query();

        if ($request->filled('bulan')) {
            $bulan = $request->query('bulan'); // e.g. 2026-10
            $start = Carbon::createFromFormat('Y-m', $bulan)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $baseQuery->whereBetween('tgl_registrasi', [$start, $end]);
            $periode = $bulan;
        } elseif ($request->filled('tanggal_dari') || $request->filled('tanggal_sampai')) {
            if ($request->filled('tanggal_dari')) {
                $baseQuery->whereDate('tgl_registrasi', '>=', $request->query('tanggal_dari'));
            }
            if ($request->filled('tanggal_sampai')) {
                $baseQuery->whereDate('tgl_registrasi', '<=', $request->query('tanggal_sampai'));
            }
            $periode = ($request->query('tanggal_dari') ?? '').' s/d '.($request->query('tanggal_sampai') ?? '');
        } else {
            $start = now()->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $baseQuery->whereBetween('tgl_registrasi', [$start, $end]);
            $periode = now()->format('Y-m');
        }

        // 1. Overall counts
        $totalKunjungan = (clone $baseQuery)->count();
        $totalKasusPending = (clone $baseQuery)->whereNotNull('potensi_pending_id')->count();
        $totalDigabung = (clone $baseQuery)->where('peran_gabung', 'digabung')->count();
        $belumDiisi = (clone $baseQuery)->where(function ($q) {
            $q->whereNull('potensi_pending_id')->orWhereNull('status_klaim_id');
        })->count();

        // 2. sep{valid, rawat_inap, tidak_valid} berdasarkan sep_efektif
        $sepSql = Kunjungan::sepEfektifRawSql();
        $sepCounts = (clone $baseQuery)
            ->selectRaw("{$sepSql} as sep_efektif, count(*) as total")
            ->groupByRaw($sepSql)
            ->pluck('total', 'sep_efektif')
            ->toArray();

        $sep = [
            'valid' => (int) ($sepCounts['valid'] ?? 0),
            'rawat_inap' => (int) ($sepCounts['rawat_inap'] ?? 0),
            'tidak_valid' => (int) ($sepCounts['tidak_valid'] ?? 0),
            'batal' => (int) ($sepCounts['batal'] ?? 0),
        ];

        // 3. Breakdown per_potensi_pending
        $perPotensiPending = (clone $baseQuery)
            ->join('potensi_pending', 'kunjungan.potensi_pending_id', '=', 'potensi_pending.id')
            ->select('potensi_pending.nama', DB::raw('count(*) as jumlah'))
            ->groupBy('potensi_pending.id', 'potensi_pending.nama')
            ->orderBy('potensi_pending.nama', 'asc')
            ->get()
            ->map(fn ($r) => ['nama' => $r->nama, 'jumlah' => (int) $r->jumlah])
            ->values();

        // 4. Breakdown per_sub_kategori[{kategori, nama, jumlah}]
        $perSubKategori = (clone $baseQuery)
            ->join('sub_kategori', 'kunjungan.sub_kategori_id', '=', 'sub_kategori.id')
            ->join('potensi_pending', 'sub_kategori.potensi_pending_id', '=', 'potensi_pending.id')
            ->select('potensi_pending.nama as kategori', 'sub_kategori.nama as nama', DB::raw('count(*) as jumlah'))
            ->groupBy('sub_kategori.id', 'sub_kategori.nama', 'potensi_pending.nama')
            ->orderBy('potensi_pending.nama', 'asc')
            ->orderBy('sub_kategori.nama', 'asc')
            ->get()
            ->map(fn ($r) => [
                'kategori' => $r->kategori,
                'nama' => $r->nama,
                'jumlah' => (int) $r->jumlah,
            ])
            ->values();

        // 5. Breakdown per_status_klaim
        $perStatusKlaim = (clone $baseQuery)
            ->join('status_klaim', 'kunjungan.status_klaim_id', '=', 'status_klaim.id')
            ->select('status_klaim.nama', DB::raw('count(*) as jumlah'))
            ->groupBy('status_klaim.id', 'status_klaim.nama')
            ->orderBy('status_klaim.nama', 'asc')
            ->get()
            ->map(fn ($r) => ['nama' => $r->nama, 'jumlah' => (int) $r->jumlah])
            ->values();

        // 6. Breakdown per_jenis_layanan
        $perJenisLayanan = (clone $baseQuery)
            ->join('jenis_layanan', 'kunjungan.jenis_layanan_id', '=', 'jenis_layanan.id')
            ->select('jenis_layanan.nama', DB::raw('count(*) as jumlah'))
            ->groupBy('jenis_layanan.id', 'jenis_layanan.nama')
            ->orderBy('jenis_layanan.nama', 'asc')
            ->get()
            ->map(fn ($r) => ['nama' => $r->nama, 'jumlah' => (int) $r->jumlah])
            ->values();

        // 7. Breakdown per_pic
        $perPic = (clone $baseQuery)
            ->join('users', 'kunjungan.pic_id', '=', 'users.id')
            ->select('users.name as nama', DB::raw('count(*) as jumlah'))
            ->groupBy('users.id', 'users.name')
            ->orderBy('users.name', 'asc')
            ->get()
            ->map(fn ($r) => ['nama' => $r->nama, 'jumlah' => (int) $r->jumlah])
            ->values();

        return response()->json([
            'periode' => $periode,
            'total_kunjungan' => $totalKunjungan,
            'total_kasus_pending' => $totalKasusPending,
            'total_digabung' => $totalDigabung,
            'sep' => $sep,
            'belum_diisi' => $belumDiisi,
            'per_potensi_pending' => $perPotensiPending,
            'per_sub_kategori' => $perSubKategori,
            'per_status_klaim' => $perStatusKlaim,
            'per_jenis_layanan' => $perJenisLayanan,
            'per_pic' => $perPic,
        ]);
    }

    /**
     * Get monthly trend breakdown graph data using portable SQL GROUP BY.
     */
    public function tren(Request $request): JsonResponse
    {
        $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'dari' => ['nullable', 'date_format:Y-m'],
            'sampai' => ['nullable', 'date_format:Y-m'],
        ]);

        $query = Kunjungan::query()
            ->whereNotNull('potensi_pending_id');

        if ($request->filled('bulan')) {
            $start = Carbon::createFromFormat('Y-m', $request->query('bulan'))->startOfMonth();
            $query->whereBetween('tgl_registrasi', [$start, $start->copy()->endOfMonth()]);
        } else {
            if ($request->filled('dari')) {
                $start = Carbon::createFromFormat('Y-m', $request->query('dari'))->startOfMonth();
                $query->where('tgl_registrasi', '>=', $start);
            }
            if ($request->filled('sampai')) {
                $end = Carbon::createFromFormat('Y-m', $request->query('sampai'))->endOfMonth();
                $query->where('tgl_registrasi', '<=', $end);
            }
        }

        $yearMonth = \App\Support\DbExpr::yearMonth('kunjungan.tgl_registrasi');

        $data = $query->join('potensi_pending', 'kunjungan.potensi_pending_id', '=', 'potensi_pending.id')
            ->selectRaw("{$yearMonth} as bulan, potensi_pending.nama as potensi_pending, count(*) as jumlah")
            ->groupByRaw("{$yearMonth}, potensi_pending.id, potensi_pending.nama")
            ->orderByRaw("{$yearMonth} asc, potensi_pending.nama asc")
            ->get()
            ->map(fn ($r) => [
                'bulan' => (string) $r->bulan,
                'potensi_pending' => $r->potensi_pending,
                'jumlah' => (int) $r->jumlah,
            ])
            ->values();

        return response()->json([
            'data' => $data,
        ]);
    }
}
