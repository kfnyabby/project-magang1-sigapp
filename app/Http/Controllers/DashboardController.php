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
     * Get dashboard summary aggregates.
     */
    public function ringkasan(Request $request): JsonResponse
    {
        $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'tanggal_dari' => ['nullable', 'date'],
            'tanggal_sampai' => ['nullable', 'date'],
        ]);

        $query = Kunjungan::query();

        if ($request->filled('bulan')) {
            $bulan = $request->query('bulan'); // e.g. 2026-10
            $start = Carbon::createFromFormat('Y-m', $bulan)->startOfMonth();
            $query->whereBetween('tgl_registrasi', [$start, $start->copy()->endOfMonth()]);
            $periode = $bulan;
        } elseif ($request->filled('tanggal_dari') || $request->filled('tanggal_sampai')) {
            if ($request->filled('tanggal_dari')) {
                $query->whereDate('tgl_registrasi', '>=', $request->query('tanggal_dari'));
            }
            if ($request->filled('tanggal_sampai')) {
                $query->whereDate('tgl_registrasi', '<=', $request->query('tanggal_sampai'));
            }
            $periode = ($request->query('tanggal_dari') ?? '').' s/d '.($request->query('tanggal_sampai') ?? '');
        } else {
            // Default current month
            $start = now()->startOfMonth();
            $query->whereBetween('tgl_registrasi', [$start, $start->copy()->endOfMonth()]);
            $periode = now()->format('Y-m');
        }

        $allVisits = $query->with(['potensiPending', 'statusKlaim', 'jenisLayanan', 'pic'])->get();

        $totalKunjungan = $allVisits->count();
        $totalKasusPending = $allVisits->whereNotNull('potensi_pending_id')->count();
        $totalDigabung = $allVisits->where('peran_gabung', 'digabung')->count();
        $sepTidakValid = $allVisits->where('sep_valid', false)->count();
        $belumDiisi = $allVisits->filter(fn ($v) => is_null($v->potensi_pending_id) || is_null($v->status_klaim_id))->count();

        // Breakdown per potensi pending
        $perPotensiPending = $allVisits->whereNotNull('potensi_pending_id')
            ->groupBy(fn ($v) => $v->potensiPending ? $v->potensiPending->nama : 'Lainnya')
            ->map(fn ($group, $name) => ['nama' => $name, 'jumlah' => $group->count()])
            ->values();

        // Breakdown per status klaim
        $perStatusKlaim = $allVisits->whereNotNull('status_klaim_id')
            ->groupBy(fn ($v) => $v->statusKlaim ? $v->statusKlaim->nama : 'Lainnya')
            ->map(fn ($group, $name) => ['nama' => $name, 'jumlah' => $group->count()])
            ->values();

        // Breakdown per jenis layanan
        $perJenisLayanan = $allVisits->groupBy(fn ($v) => $v->jenisLayanan ? $v->jenisLayanan->nama : 'Lainnya')
            ->map(fn ($group, $name) => ['nama' => $name, 'jumlah' => $group->count()])
            ->values();

        // Breakdown per PIC
        $perPic = $allVisits->whereNotNull('pic_id')
            ->groupBy(fn ($v) => $v->pic ? $v->pic->name : 'Unassigned')
            ->map(fn ($group, $name) => ['nama' => $name, 'jumlah' => $group->count()])
            ->values();

        return response()->json([
            'periode' => $periode,
            'total_kunjungan' => $totalKunjungan,
            'total_kasus_pending' => $totalKasusPending,
            'total_digabung' => $totalDigabung,
            'sep_tidak_valid' => $sepTidakValid,
            'belum_diisi' => $belumDiisi,
            'per_potensi_pending' => $perPotensiPending,
            'per_status_klaim' => $perStatusKlaim,
            'per_jenis_layanan' => $perJenisLayanan,
            'per_pic' => $perPic,
        ]);
    }

    /**
     * Get monthly trend breakdown graph data.
     */
    public function tren(Request $request): JsonResponse
    {
        $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'dari' => ['nullable', 'date_format:Y-m'],
            'sampai' => ['nullable', 'date_format:Y-m'],
        ]);

        $query = Kunjungan::with(['potensiPending'])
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

        $visits = $query->get();

        $grouped = $visits->groupBy(function ($v) {
            $bulan = $v->tgl_registrasi ? $v->tgl_registrasi->format('Y-m') : 'unknown';
            $namaPending = $v->potensiPending ? $v->potensiPending->nama : 'Lainnya';

            return $bulan.'|'.$namaPending;
        });

        $data = [];
        foreach ($grouped as $key => $items) {
            [$bulan, $potensiPending] = explode('|', $key);
            $data[] = [
                'bulan' => $bulan,
                'potensi_pending' => $potensiPending,
                'jumlah' => $items->count(),
            ];
        }

        // Sort by bulan
        usort($data, fn ($a, $b) => strcmp($a['bulan'], $b['bulan']));

        return response()->json([
            'data' => $data,
        ]);
    }
}
