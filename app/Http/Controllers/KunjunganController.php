<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Kunjungan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class KunjunganController extends Controller
{
    /**
     * Get paginated and filtered list of Kunjungan.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Kunjungan::with([
            'jenisLayanan:id,nama',
            'potensiPending:id,nama',
            'statusKendala:id,nama',
            'statusKlaim:id,nama',
            'pic:id,name',
        ])->filter($request);

        $perPage = (int) $request->query('per_page', 50);
        $perPage = max(1, min(100, $perPage));
        $paginator = $query->orderBy('tgl_registrasi', 'desc')->paginate($perPage);

        $formattedData = collect($paginator->items())->map(function ($k) {
            return [
                'id' => $k->id,
                'id_kunjungan_simrs' => $k->id_kunjungan_simrs,
                'tgl_registrasi' => $k->tgl_registrasi ? $k->tgl_registrasi->format('Y-m-d H:i') : null,
                'no_rm' => $k->no_rm,
                'nama_pasien' => $k->nama_pasien,
                'jenis_layanan' => $k->jenisLayanan ? ['id' => $k->jenisLayanan->id, 'nama' => $k->jenisLayanan->nama] : null,
                'no_sep' => $k->no_sep,
                'sep_valid' => $k->sep_valid,
                'potensi_pending' => $k->potensiPending ? ['id' => $k->potensiPending->id, 'nama' => $k->potensiPending->nama] : null,
                'kendala' => $k->kendala,
                'tindak_lanjut' => $k->tindak_lanjut,
                'status_kendala' => $k->statusKendala ? ['id' => $k->statusKendala->id, 'nama' => $k->statusKendala->nama] : null,
                'status_klaim' => $k->statusKlaim ? ['id' => $k->statusKlaim->id, 'nama' => $k->statusKlaim->nama] : null,
                'pic' => $k->pic ? ['id' => $k->pic->id, 'name' => $k->pic->name] : null,
                'kelompok_id' => $k->kelompok_id,
                'peran_gabung' => $k->peran_gabung,
                'tarif' => $k->tarif ? (float) $k->tarif : null,
                'version' => $k->version,
            ];
        });

        return response()->json([
            'data' => $formattedData,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Get detail of single Kunjungan.
     */
    public function show(int $id): JsonResponse
    {
        $k = Kunjungan::with([
            'jenisLayanan:id,nama',
            'potensiPending:id,nama',
            'statusKendala:id,nama',
            'statusKlaim:id,nama',
            'pic:id,name',
            'kelompokTagihan.anggota',
        ])->find($id);

        if (! $k) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'id' => $k->id,
            'id_kunjungan_simrs' => $k->id_kunjungan_simrs,
            'tgl_registrasi' => $k->tgl_registrasi ? $k->tgl_registrasi->format('Y-m-d H:i') : null,
            'no_rm' => $k->no_rm,
            'nama_pasien' => $k->nama_pasien,
            'jenis_layanan' => $k->jenisLayanan ? ['id' => $k->jenisLayanan->id, 'nama' => $k->jenisLayanan->nama] : null,
            'no_sep' => $k->no_sep,
            'sep_valid' => $k->sep_valid,
            'potensi_pending' => $k->potensiPending ? ['id' => $k->potensiPending->id, 'nama' => $k->potensiPending->nama] : null,
            'kendala' => $k->kendala,
            'tindak_lanjut' => $k->tindak_lanjut,
            'status_kendala' => $k->statusKendala ? ['id' => $k->statusKendala->id, 'nama' => $k->statusKendala->nama] : null,
            'status_klaim' => $k->statusKlaim ? ['id' => $k->statusKlaim->id, 'nama' => $k->statusKlaim->nama] : null,
            'pic' => $k->pic ? ['id' => $k->pic->id, 'name' => $k->pic->name] : null,
            'kelompok_id' => $k->kelompok_id,
            'peran_gabung' => $k->peran_gabung,
            'tarif' => $k->tarif ? (float) $k->tarif : null,
            'version' => $k->version,
        ]);
    }

    /**
     * Update manual columns of Kunjungan with Optimistic Locking.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $kunjungan = Kunjungan::find($id);

        if (! $kunjungan) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        if ($kunjungan->peran_gabung === 'digabung') {
            $errors = [];
            if ($request->has('status_klaim_id')) {
                $errors['status_klaim_id'] = ['Kunjungan sudah digabung. Ubah melalui kelompok tagihan.'];
            }
            if ($request->has('potensi_pending_id')) {
                $errors['potensi_pending_id'] = ['Kunjungan sudah digabung. Ubah melalui kelompok tagihan.'];
            }
            if (! empty($errors)) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => $errors,
                ], 422);
            }
        }

        $rules = [
            'kendala' => ['nullable', 'string'],
            'tindak_lanjut' => ['nullable', 'string'],
            'pic_id' => ['nullable', 'exists:users,id'],
            'tarif' => ['nullable', 'numeric', 'min:0'],
            'version' => ['required', 'integer'],
        ];

        if ($request->has('potensi_pending_id')) {
            if ($request->input('potensi_pending_id') !== null && (int) $request->input('potensi_pending_id') === (int) $kunjungan->potensi_pending_id) {
                $rules['potensi_pending_id'] = ['nullable', Rule::exists('potensi_pending', 'id')];
            } else {
                $rules['potensi_pending_id'] = ['nullable', Rule::exists('potensi_pending', 'id')->where('is_active', true)];
            }
        }

        if ($request->has('status_kendala_id')) {
            if ($request->input('status_kendala_id') !== null && (int) $request->input('status_kendala_id') === (int) $kunjungan->status_kendala_id) {
                $rules['status_kendala_id'] = ['nullable', Rule::exists('status_kendala', 'id')];
            } else {
                $rules['status_kendala_id'] = ['nullable', Rule::exists('status_kendala', 'id')->where('is_active', true)];
            }
        }

        if ($request->has('status_klaim_id')) {
            if ($request->input('status_klaim_id') !== null && (int) $request->input('status_klaim_id') === (int) $kunjungan->status_klaim_id) {
                $rules['status_klaim_id'] = ['nullable', Rule::exists('status_klaim', 'id')];
            } else {
                $rules['status_klaim_id'] = ['nullable', Rule::exists('status_klaim', 'id')->where('is_active', true)];
            }
        }

        $messages = [
            'status_klaim_id.exists' => 'Status klaim tidak valid atau nonaktif.',
            'potensi_pending_id.exists' => 'Potensi pending tidak valid atau nonaktif.',
            'status_kendala_id.exists' => 'Status kendala tidak valid atau nonaktif.',
        ];

        $validated = $request->validate($rules, $messages);

        $v = (int) $validated['version'];

        $oldValues = [
            'potensi_pending_id' => $kunjungan->potensi_pending_id,
            'kendala' => $kunjungan->kendala,
            'tindak_lanjut' => $kunjungan->tindak_lanjut,
            'status_kendala_id' => $kunjungan->status_kendala_id,
            'status_klaim_id' => $kunjungan->status_klaim_id,
            'pic_id' => $kunjungan->pic_id,
            'tarif' => $kunjungan->tarif,
            'version' => $kunjungan->version,
        ];

        $updateData = [];
        if (array_key_exists('potensi_pending_id', $validated)) {
            $updateData['potensi_pending_id'] = $validated['potensi_pending_id'];
        }
        if (array_key_exists('kendala', $validated)) {
            $updateData['kendala'] = $validated['kendala'];
        }
        if (array_key_exists('tindak_lanjut', $validated)) {
            $updateData['tindak_lanjut'] = $validated['tindak_lanjut'];
        }
        if (array_key_exists('status_kendala_id', $validated)) {
            $updateData['status_kendala_id'] = $validated['status_kendala_id'];
        }
        if (array_key_exists('status_klaim_id', $validated)) {
            $updateData['status_klaim_id'] = $validated['status_klaim_id'];
        }
        if (array_key_exists('tarif', $validated)) {
            $updateData['tarif'] = $validated['tarif'];
        }

        $updateData['pic_id'] = $validated['pic_id'] ?? $kunjungan->pic_id ?? $request->user()->id;
        $updateData['version'] = DB::raw('version + 1');
        $updateData['updated_at'] = now();

        $n = Kunjungan::where('id', $id)->where('version', $v)->update($updateData);

        if (! $n) {
            return response()->json([
                'message' => 'Data sudah diubah pengguna lain. Muat ulang sebelum menyimpan.',
            ], 409);
        }

        $kunjungan->refresh();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'kunjungan',
            'entitas_id' => $kunjungan->id,
            'aksi' => 'update',
            'nilai_lama' => $oldValues,
            'nilai_baru' => [
                'potensi_pending_id' => $kunjungan->potensi_pending_id,
                'kendala' => $kunjungan->kendala,
                'tindak_lanjut' => $kunjungan->tindak_lanjut,
                'status_kendala_id' => $kunjungan->status_kendala_id,
                'status_klaim_id' => $kunjungan->status_klaim_id,
                'pic_id' => $kunjungan->pic_id,
                'tarif' => $kunjungan->tarif,
                'version' => $kunjungan->version,
            ],
        ]);

        // Return updated resource
        $kunjungan->load([
            'jenisLayanan:id,nama',
            'potensiPending:id,nama',
            'statusKendala:id,nama',
            'statusKlaim:id,nama',
            'pic:id,name',
        ]);

        return response()->json([
            'id' => $kunjungan->id,
            'id_kunjungan_simrs' => $kunjungan->id_kunjungan_simrs,
            'tgl_registrasi' => $kunjungan->tgl_registrasi ? $kunjungan->tgl_registrasi->format('Y-m-d H:i') : null,
            'no_rm' => $kunjungan->no_rm,
            'nama_pasien' => $kunjungan->nama_pasien,
            'jenis_layanan' => $kunjungan->jenisLayanan ? ['id' => $kunjungan->jenisLayanan->id, 'nama' => $kunjungan->jenisLayanan->nama] : null,
            'no_sep' => $kunjungan->no_sep,
            'sep_valid' => $kunjungan->sep_valid,
            'potensi_pending' => $kunjungan->potensiPending ? ['id' => $kunjungan->potensiPending->id, 'nama' => $kunjungan->potensiPending->nama] : null,
            'kendala' => $kunjungan->kendala,
            'tindak_lanjut' => $kunjungan->tindak_lanjut,
            'status_kendala' => $kunjungan->statusKendala ? ['id' => $kunjungan->statusKendala->id, 'nama' => $kunjungan->statusKendala->nama] : null,
            'status_klaim' => $kunjungan->statusKlaim ? ['id' => $kunjungan->statusKlaim->id, 'nama' => $kunjungan->statusKlaim->nama] : null,
            'pic' => $kunjungan->pic ? ['id' => $kunjungan->pic->id, 'name' => $kunjungan->pic->name] : null,
            'kelompok_id' => $kunjungan->kelompok_id,
            'peran_gabung' => $kunjungan->peran_gabung,
            'tarif' => $kunjungan->tarif ? (float) $kunjungan->tarif : null,
            'version' => $kunjungan->version,
        ]);
    }

    /**
     * Get patient history (visits with same No. RM).
     */
    public function riwayatPasien(Request $request, int $id): JsonResponse
    {
        $targetVisit = Kunjungan::find($id);

        if (! $targetVisit) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        $query = Kunjungan::with(['jenisLayanan:id,nama', 'statusKlaim:id,nama'])
            ->where('no_rm', $targetVisit->no_rm);

        if ($request->filled('dari')) {
            $query->whereDate('tgl_registrasi', '>=', $request->query('dari'));
        }
        if ($request->filled('sampai')) {
            $query->whereDate('tgl_registrasi', '<=', $request->query('sampai'));
        }

        $visits = $query->orderBy('tgl_registrasi', 'asc')->get();

        $formatted = $visits->map(fn ($v) => [
            'id' => $v->id,
            'tgl_registrasi' => $v->tgl_registrasi ? $v->tgl_registrasi->format('Y-m-d H:i') : null,
            'jenis_layanan' => $v->jenisLayanan ? $v->jenisLayanan->nama : null,
            'status_klaim' => $v->statusKlaim ? $v->statusKlaim->nama : null,
            'kelompok_id' => $v->kelompok_id,
        ]);

        return response()->json([
            'no_rm' => $targetVisit->no_rm,
            'data' => $formatted,
        ]);
    }
}
