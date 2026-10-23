<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\PotensiPending;
use App\Models\StatusKendala;
use App\Models\StatusKlaim;
use App\Models\SubKategori;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MasterDataController extends Controller
{
    private array $resourceMap = [
        'jenis-layanan' => JenisLayanan::class,
        'potensi-pending' => PotensiPending::class,
        'status-kendala' => StatusKendala::class,
        'status-klaim' => StatusKlaim::class,
        'sub-kategori' => SubKategori::class,
    ];

    /**
     * Resolve resource name to Model class or throw 404.
     */
    private function resolveModel(string $resource): string
    {
        if (! isset($this->resourceMap[$resource])) {
            abort(404, 'Master data resource not found.');
        }

        return $this->resourceMap[$resource];
    }

    /**
     * Get list of master data items.
     */
    public function index(Request $request, string $resource): JsonResponse
    {
        $modelClass = $this->resolveModel($resource);
        $query = $modelClass::query();

        if ($request->has('aktif')) {
            $aktif = filter_var($request->query('aktif'), FILTER_VALIDATE_BOOLEAN);
            $query->where('is_active', $aktif);
        }

        if ($resource === 'sub-kategori') {
            if ($request->filled('potensi_pending_id')) {
                $query->where('potensi_pending_id', $request->query('potensi_pending_id'));
            }
            $query->with('potensiPending:id,nama');
        }

        $items = $query->orderBy('nama', 'asc')->get();

        return response()->json([
            'data' => $items,
        ]);
    }

    /**
     * Create new master data item (Admin PIC).
     */
    public function store(Request $request, string $resource): JsonResponse
    {
        $modelClass = $this->resolveModel($resource);

        $rules = [
            'nama' => ['required', 'string', 'max:255'],
        ];

        if ($resource === 'jenis-layanan') {
            $rules['is_kemo'] = ['sometimes', 'boolean'];
            $rules['exclude_fragmentasi'] = ['sometimes', 'boolean'];
        } elseif ($resource === 'potensi-pending') {
            $rules['prioritas'] = ['required', 'integer', 'min:1'];
            $rules['ada_gabung'] = ['sometimes', 'boolean'];
            $rules['strategi_gabung'] = ['nullable', 'string', Rule::in(['first_or_highest_tarif', 'latest_tindakan', 'highest_tarif'])];
            $rules['butuh_tanggal_rencana'] = ['sometimes', 'boolean'];
            $rules['label_tanggal_rencana'] = ['nullable', 'string', 'max:255'];
        } elseif ($resource === 'sub-kategori') {
            $rules['potensi_pending_id'] = ['required', 'integer', 'exists:potensi_pending,id'];
        } elseif ($resource === 'status-kendala' || $resource === 'status-klaim') {
            $rules['warna'] = ['nullable', 'string', 'max:50'];
        }

        $validated = $request->validate($rules);
        $validated['nama'] = trim($validated['nama']);

        // Validasi keunikan nama case-insensitive dan trimmed
        if ($resource === 'sub-kategori') {
            $exists = SubKategori::where('potensi_pending_id', $validated['potensi_pending_id'])
                ->whereRaw('LOWER(TRIM(nama)) = ?', [strtolower($validated['nama'])])
                ->exists();
            if ($exists) {
                return response()->json([
                    'message' => 'Nama sudah ada.',
                    'errors' => ['nama' => ['Nama sudah ada.']],
                ], 422);
            }
        } else {
            $exists = $modelClass::whereRaw('LOWER(TRIM(nama)) = ?', [strtolower($validated['nama'])])->exists();
            if ($exists) {
                return response()->json([
                    'message' => 'Nama sudah ada.',
                    'errors' => ['nama' => ['Nama sudah ada.']],
                ], 422);
            }
        }

        // Validasi strategi potensi-pending
        if ($resource === 'potensi-pending') {
            $adaGabung = ! empty($validated['ada_gabung']);
            if ($adaGabung) {
                if (empty($validated['strategi_gabung']) || ! in_array($validated['strategi_gabung'], ['first_or_highest_tarif', 'latest_tindakan', 'highest_tarif'])) {
                    return response()->json([
                        'message' => 'Strategi gabung wajib diisi bila ada_gabung bernilai true.',
                        'errors' => [
                            'strategi_gabung' => ['Strategi gabung wajib diisi bila ada_gabung bernilai true.'],
                        ],
                    ], 422);
                }
            } else {
                $validated['strategi_gabung'] = null;
            }
        }

        $validated['is_active'] = true;

        /** @var Model $item */
        $item = $modelClass::create($validated);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => $resource,
            'entitas_id' => $item->id,
            'aksi' => 'create',
            'nilai_lama' => null,
            'nilai_baru' => $item->toArray(),
        ]);

        return response()->json($item, 201);
    }

    /**
     * Update existing master data item (Admin PIC).
     */
    public function update(Request $request, string $resource, int $id): JsonResponse
    {
        $modelClass = $this->resolveModel($resource);
        /** @var Model $item */
        $item = $modelClass::findOrFail($id);

        $rules = [
            'nama' => ['sometimes', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        if ($resource === 'jenis-layanan') {
            $rules['is_kemo'] = ['sometimes', 'boolean'];
            $rules['exclude_fragmentasi'] = ['sometimes', 'boolean'];
        } elseif ($resource === 'potensi-pending') {
            $rules['prioritas'] = ['sometimes', 'integer', 'min:1'];
            $rules['ada_gabung'] = ['sometimes', 'boolean'];
            $rules['strategi_gabung'] = ['nullable', 'string', Rule::in(['first_or_highest_tarif', 'latest_tindakan', 'highest_tarif'])];
            $rules['butuh_tanggal_rencana'] = ['sometimes', 'boolean'];
            $rules['label_tanggal_rencana'] = ['nullable', 'string', 'max:255'];
        } elseif ($resource === 'sub-kategori') {
            $rules['potensi_pending_id'] = ['sometimes', 'integer', 'exists:potensi_pending,id'];
        } elseif ($resource === 'status-kendala' || $resource === 'status-klaim') {
            $rules['warna'] = ['nullable', 'string', 'max:50'];
        }

        $validated = $request->validate($rules);

        if (array_key_exists('nama', $validated)) {
            $validated['nama'] = trim($validated['nama']);
        }

        // Cek item sistem: tidak boleh dinonaktifkan atau diganti nama
        if (! empty($item->is_system)) {
            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                return response()->json([
                    'message' => 'Item sistem tidak dapat dinonaktifkan.',
                    'errors' => [
                        'is_active' => ['Item sistem tidak dapat dinonaktifkan.'],
                    ],
                ], 422);
            }

            if (array_key_exists('nama', $validated) && strtolower($validated['nama']) !== strtolower(trim($item->nama))) {
                return response()->json([
                    'message' => 'Nama item sistem tidak dapat diubah.',
                    'errors' => [
                        'nama' => ['Nama item sistem tidak dapat diubah.'],
                    ],
                ], 422);
            }
        }

        // Validasi keunikan nama case-insensitive
        if (array_key_exists('nama', $validated)) {
            if ($resource === 'sub-kategori') {
                $targetPotensiId = $validated['potensi_pending_id'] ?? $item->potensi_pending_id;
                $exists = SubKategori::where('potensi_pending_id', $targetPotensiId)
                    ->where('id', '!=', $item->id)
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [strtolower($validated['nama'])])
                    ->exists();
                if ($exists) {
                    return response()->json([
                        'message' => 'Nama sudah ada.',
                        'errors' => ['nama' => ['Nama sudah ada.']],
                    ], 422);
                }
            } else {
                $exists = $modelClass::where('id', '!=', $item->id)
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [strtolower($validated['nama'])])
                    ->exists();
                if ($exists) {
                    return response()->json([
                        'message' => 'Nama sudah ada.',
                        'errors' => ['nama' => ['Nama sudah ada.']],
                    ], 422);
                }
            }
        }

        // Validasi strategi potensi-pending
        if ($resource === 'potensi-pending') {
            $effectiveAdaGabung = array_key_exists('ada_gabung', $validated) ? (bool) $validated['ada_gabung'] : (bool) $item->ada_gabung;
            if ($effectiveAdaGabung) {
                $effectiveStrategi = array_key_exists('strategi_gabung', $validated) ? $validated['strategi_gabung'] : $item->strategi_gabung;
                if (empty($effectiveStrategi) || ! in_array($effectiveStrategi, ['first_or_highest_tarif', 'latest_tindakan', 'highest_tarif'])) {
                    return response()->json([
                        'message' => 'Strategi gabung wajib diisi bila ada_gabung bernilai true.',
                        'errors' => [
                            'strategi_gabung' => ['Strategi gabung wajib diisi bila ada_gabung bernilai true.'],
                        ],
                    ], 422);
                }
            } else {
                $validated['strategi_gabung'] = null;
            }
        }

        $oldValues = $item->toArray();
        $item->update($validated);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => $resource,
            'entitas_id' => $item->id,
            'aksi' => 'update',
            'nilai_lama' => $oldValues,
            'nilai_baru' => $item->toArray(),
        ]);

        return response()->json($item);
    }
}
