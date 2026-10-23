<?php

namespace App\Http\Controllers;

use App\Http\Resources\PemberitahuanResource;
use App\Models\AuditLog;
use App\Models\PemberitahuanRencana;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PemberitahuanController extends Controller
{
    /**
     * List pemberitahuan rencana with status, saya filter, and pagination.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = PemberitahuanRencana::with([
            'kunjunganRencana.potensiPending',
            'kunjunganRencana.pic',
            'kunjunganCocok.jenisLayanan',
            'ditanganiOleh',
        ]);

        $status = $request->query('status', 'baru');
        if ($status !== 'semua') {
            $query->where('status', $status);
        }

        if ($request->boolean('saya')) {
            $userId = $request->user()->id;
            $query->whereHas('kunjunganRencana', function ($q) use ($userId) {
                $q->where('pic_id', $userId);
            });
        }

        $query->orderBy('id', 'desc');

        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
        $pemberitahuan = $query->paginate($perPage);

        return PemberitahuanResource::collection($pemberitahuan);
    }

    /**
     * Summary count of new notifications (jumlah_baru).
     */
    public function ringkasan(Request $request): JsonResponse
    {
        $query = PemberitahuanRencana::where('status', 'baru');

        if ($request->boolean('saya')) {
            $userId = $request->user()->id;
            $query->whereHas('kunjunganRencana', function ($q) use ($userId) {
                $q->where('pic_id', $userId);
            });
        }

        return response()->json([
            'jumlah_baru' => $query->count(),
        ]);
    }

    /**
     * Update status pemberitahuan ('ditangani' | 'diabaikan').
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $pemberitahuan = PemberitahuanRencana::with([
            'kunjunganRencana.potensiPending',
            'kunjunganRencana.pic',
            'kunjunganCocok.jenisLayanan',
            'ditanganiOleh',
        ])->find($id);

        if (! $pemberitahuan) {
            return response()->json([
                'message' => 'Pemberitahuan tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:ditangani,diabaikan'],
        ], [
            'status.required' => 'Status pemberitahuan wajib diisi.',
            'status.in' => 'Status pemberitahuan harus ditangani atau diabaikan.',
        ]);

        $oldValues = [
            'status' => $pemberitahuan->status,
            'ditangani_oleh_id' => $pemberitahuan->ditangani_oleh_id,
            'ditangani_pada' => $pemberitahuan->ditangani_pada ? $pemberitahuan->ditangani_pada->format('Y-m-d H:i:s') : null,
        ];

        $pemberitahuan->status = $validated['status'];
        $pemberitahuan->ditangani_oleh_id = $request->user()->id;
        $pemberitahuan->ditangani_pada = now();
        $pemberitahuan->save();

        $pemberitahuan->refresh();
        $pemberitahuan->load([
            'kunjunganRencana.potensiPending',
            'kunjunganRencana.pic',
            'kunjunganCocok.jenisLayanan',
            'ditanganiOleh',
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'pemberitahuan_rencana',
            'entitas_id' => $pemberitahuan->id,
            'aksi' => 'update_status',
            'nilai_lama' => $oldValues,
            'nilai_baru' => [
                'status' => $pemberitahuan->status,
                'ditangani_oleh_id' => $pemberitahuan->ditangani_oleh_id,
                'ditangani_pada' => $pemberitahuan->ditangani_pada ? $pemberitahuan->ditangani_pada->format('Y-m-d H:i:s') : null,
            ],
        ]);

        return response()->json(new PemberitahuanResource($pemberitahuan));
    }
}
