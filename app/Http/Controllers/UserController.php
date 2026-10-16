<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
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
        $users = User::select(['id', 'name', 'username', 'role', 'is_active'])
            ->orderBy('id', 'asc')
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
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', 'string', Rule::in(['pic', 'admin_pic'])],
        ], [
            'username.unique' => 'Username sudah dipakai.',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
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
                'is_active' => $user->is_active,
            ],
        ]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'is_active' => $user->is_active,
        ], 201);
    }

    /**
     * Update user details (name, role, password).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', 'string', Rule::in(['pic', 'admin_pic'])],
            'password' => ['sometimes', 'nullable', 'string', 'min:6'],
        ]);

        $oldData = [
            'name' => $user->name,
            'role' => $user->role,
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
            ],
        ]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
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
