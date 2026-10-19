<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /**
     * Get paginated audit logs (Admin PIC).
     */
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::with('user:id,name');

        if ($request->filled('entitas')) {
            $query->where('entitas', $request->query('entitas'));
        }
        if ($request->filled('entitas_id')) {
            $query->where('entitas_id', $request->query('entitas_id'));
        }
        if ($request->filled('aksi')) {
            $query->where('aksi', $request->query('aksi'));
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->query('user_id'));
        }
        if ($request->filled('dari')) {
            $query->whereDate('created_at', '>=', $request->query('dari'));
        }
        if ($request->filled('sampai')) {
            $query->whereDate('created_at', '<=', $request->query('sampai'));
        }

        $perPage = (int) $request->query('per_page', 50);
        $perPage = max(1, min(100, $perPage));
        $paginator = $query->orderBy('id', 'desc')->paginate($perPage);

        $formatted = collect($paginator->items())->map(fn ($log) => [
            'id' => $log->id,
            'user' => $log->user ? $log->user->name : 'System',
            'entitas' => $log->entitas,
            'entitas_id' => $log->entitas_id,
            'aksi' => $log->aksi,
            'nilai_lama' => $log->nilai_lama,
            'nilai_baru' => $log->nilai_baru,
            'created_at' => $log->created_at->toDateTimeString(),
        ]);

        return response()->json([
            'data' => $formatted,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
