<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\PotensiPending;
use App\Models\StatusKendala;
use App\Models\StatusKlaim;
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
            'nama' => ['required', 'string', 'max:255', Rule::unique((new $modelClass)->getTable(), 'nama')],
        ];

        if ($resource === 'jenis-layanan') {
            $rules['is_kemo'] = ['sometimes', 'boolean'];
            $rules['exclude_fragmentasi'] = ['sometimes', 'boolean'];
        } elseif ($resource === 'potensi-pending') {
            $rules['ada_gabung'] = ['sometimes', 'boolean'];
            $rules['strategi_gabung'] = ['nullable', 'string', Rule::in(['first', 'latest_tindakan', 'highest_tarif'])];
        } elseif ($resource === 'status-kendala' || $resource === 'status-klaim') {
            $rules['warna'] = ['nullable', 'string', 'max:50'];
        }

        $messages = [
            'nama.unique' => 'Nama sudah ada.',
        ];

        $validated = $request->validate($rules, $messages);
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
            'nama' => ['sometimes', 'string', 'max:255', Rule::unique($item->getTable(), 'nama')->ignore($item->id)],
            'is_active' => ['sometimes', 'boolean'],
        ];

        if ($resource === 'jenis-layanan') {
            $rules['is_kemo'] = ['sometimes', 'boolean'];
            $rules['exclude_fragmentasi'] = ['sometimes', 'boolean'];
        } elseif ($resource === 'potensi-pending') {
            $rules['ada_gabung'] = ['sometimes', 'boolean'];
            $rules['strategi_gabung'] = ['nullable', 'string', Rule::in(['first', 'latest_tindakan', 'highest_tarif'])];
        } elseif ($resource === 'status-kendala' || $resource === 'status-klaim') {
            $rules['warna'] = ['nullable', 'string', 'max:50'];
        }

        $messages = [
            'nama.unique' => 'Nama sudah ada.',
        ];

        $validated = $request->validate($rules, $messages);

        if (! empty($item->is_system)) {
            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => [
                        'is_active' => ['Item sistem tidak dapat dinonaktifkan.'],
                    ],
                ], 422);
            }

            if (array_key_exists('nama', $validated) && $validated['nama'] !== $item->nama) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => [
                        'nama' => ['Nama item sistem tidak dapat diubah.'],
                    ],
                ], 422);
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
