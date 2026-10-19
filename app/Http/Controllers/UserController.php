<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * Get list of all users (Admin PIC).
     */
    public function index(): JsonResponse
    {
        $users = User::select(['id', 'name', 'username', 'role', 'no_whatsapp', 'is_active'])
            ->orderBy('id', 'asc')
            ->get();

        return response()->json([
            'data' => $users,
        ]);
    }

    /**
     * Get list of active users for dropdown (All authenticated active users).
     */
    public function options(): JsonResponse
    {
        $users = User::select(['id', 'name', 'no_whatsapp'])
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get();

        return response()->json([
            'data' => $users,
        ]);
    }

    /**
     * Create a new PIC user account (Admin PIC).
     */
    public function store(Request $request): JsonResponse
    {
        if ($request->has('no_whatsapp')) {
            $request->merge([
                'no_whatsapp' => PhoneNormalizer::normalizeMobileId($request->input('no_whatsapp')),
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', 'string', Rule::in(['pic', 'admin_pic'])],
            'no_whatsapp' => ['nullable', 'string', 'regex:/^628\d{8,12}$/'],
        ], [
            'username.unique' => 'Username sudah dipakai.',
            'no_whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'no_whatsapp' => $validated['no_whatsapp'] ?? null,
            'is_active' => true,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'users',
            'entitas_id' => $user->id,
            'aksi' => 'create',
            'nilai_lama' => null,
            'nilai_baru' => [
                'name' => $user->name,
                'username' => $user->username,
                'role' => $user->role,
                'no_whatsapp' => PhoneNormalizer::mask($user->no_whatsapp),
                'is_active' => $user->is_active,
            ],
        ]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'no_whatsapp' => $user->no_whatsapp,
            'is_active' => $user->is_active,
        ], 201);
    }

    /**
     * Update user details (name, role, password, no_whatsapp).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($request->has('no_whatsapp')) {
            $request->merge([
                'no_whatsapp' => PhoneNormalizer::normalizeMobileId($request->input('no_whatsapp')),
            ]);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', 'string', Rule::in(['pic', 'admin_pic'])],
            'password' => ['sometimes', 'nullable', 'string', 'min:6'],
            'no_whatsapp' => ['sometimes', 'nullable', 'string', 'regex:/^628\d{8,12}$/'],
        ], [
            'no_whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890',
        ]);

        $oldData = [
            'name' => $user->name,
            'role' => $user->role,
            'no_whatsapp' => PhoneNormalizer::mask($user->no_whatsapp),
        ];

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }

        if (isset($validated['role'])) {
            if ($user->role === 'admin_pic' && $validated['role'] !== 'admin_pic' && $user->is_active) {
                $activeAdminCount = User::where('role', 'admin_pic')->where('is_active', true)->count();
                if ($activeAdminCount <= 1) {
                    return response()->json([
                        'message' => 'The given data was invalid.',
                        'errors' => [
                            'role' => ['Tidak dapat menurunkan peran admin terakhir.'],
                        ],
                    ], 422);
                }
            }
            $user->role = $validated['role'];
        }

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
            $user->tokens()->delete();
        }

        if ($request->has('no_whatsapp')) {
            $user->no_whatsapp = $validated['no_whatsapp'] ?? null;
        }

        $user->save();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'users',
            'entitas_id' => $user->id,
            'aksi' => 'update',
            'nilai_lama' => $oldData,
            'nilai_baru' => [
                'name' => $user->name,
                'role' => $user->role,
                'no_whatsapp' => PhoneNormalizer::mask($user->no_whatsapp),
            ],
        ]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'no_whatsapp' => $user->no_whatsapp,
        ]);
    }

    /**
     * Activate or deactivate user.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        if (! $validated['is_active'] && $user->role === 'admin_pic' && $user->is_active) {
            $activeAdminCount = User::where('role', 'admin_pic')->where('is_active', true)->count();
            if ($activeAdminCount <= 1) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => [
                        'is_active' => ['Tidak dapat menonaktifkan admin terakhir.'],
                    ],
                ], 422);
            }
        }

        $oldStatus = $user->is_active;
        $user->is_active = $validated['is_active'];

        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        $user->save();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'users',
            'entitas_id' => $user->id,
            'aksi' => 'update_status',
            'nilai_lama' => ['is_active' => $oldStatus],
            'nilai_baru' => ['is_active' => $user->is_active],
        ]);

        return response()->json([
            'id' => $user->id,
            'is_active' => $user->is_active,
        ]);
    }
}
