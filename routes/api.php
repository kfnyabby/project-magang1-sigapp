<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\KelompokTagihanController;
use App\Http\Controllers\KunjunganController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\PemberitahuanController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureAdminPic;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SIGAPP API Routes
|--------------------------------------------------------------------------
*/

// Auth Unprotected
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
});

// Protected API Routes
Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    // Auth Protected
    Route::prefix('auth')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });

    // Master Data (Read: All Users)
    Route::get('master/{resource}', [MasterDataController::class, 'index']);

    // User Options (Dropdown PIC for all authenticated active users)
    Route::get('users/options', [UserController::class, 'options']);

    // NUHA Import
    Route::prefix('imports')->group(function () {
        Route::post('preview', [ImportController::class, 'preview']);
        Route::get('preview/{token}/baris', [ImportController::class, 'previewBaris']);
        Route::post('batch', [ImportController::class, 'batch']);
        Route::post('/', [ImportController::class, 'confirm']);
        Route::get('/', [ImportController::class, 'history']);
    });

    // Kunjungan Kasus
    Route::prefix('kunjungan')->group(function () {
        Route::get('/', [KunjunganController::class, 'index']);
        Route::get('{id}', [KunjunganController::class, 'show'])->whereNumber('id');
        Route::patch('{id}', [KunjunganController::class, 'update'])->whereNumber('id');
        Route::get('{id}/riwayat-pasien', [KunjunganController::class, 'riwayatPasien'])->whereNumber('id');
        Route::post('{id}/sep-override', [KunjunganController::class, 'setSepOverride'])->whereNumber('id');
        Route::delete('{id}/sep-override', [KunjunganController::class, 'removeSepOverride'])->whereNumber('id');
        Route::delete('{id}', [KunjunganController::class, 'destroy'])->whereNumber('id');
    });

    // Kelompok Tagihan
    Route::prefix('kelompok-tagihan')->group(function () {
        Route::post('/', [KelompokTagihanController::class, 'store']);
        Route::get('{id}', [KelompokTagihanController::class, 'show']);
        Route::patch('{id}', [KelompokTagihanController::class, 'update']);
        Route::delete('{id}', [KelompokTagihanController::class, 'destroy']);
    });

    // Phase 2: Saran Fragmentasi
    Route::get('saran-fragmentasi', [KelompokTagihanController::class, 'saranFragmentasi']);

    // Pemberitahuan Rencana
    Route::prefix('pemberitahuan')->group(function () {
        Route::get('ringkasan', [PemberitahuanController::class, 'ringkasan']);
        Route::get('/', [PemberitahuanController::class, 'index']);
        Route::patch('{id}', [PemberitahuanController::class, 'update'])->whereNumber('id');
    });

    // Dashboard
    Route::prefix('dashboard')->group(function () {
        Route::get('ringkasan', [DashboardController::class, 'ringkasan']);
        Route::get('tren', [DashboardController::class, 'tren']);
    });

    // Export Excel
    Route::get('export/kunjungan', [ExportController::class, 'exportKunjungan']);

    // Admin PIC Restricted Routes
    Route::middleware(EnsureAdminPic::class)->group(function () {
        // User Management
        Route::prefix('users')->group(function () {
            Route::get('/', [UserController::class, 'index']);
            Route::post('/', [UserController::class, 'store']);
            Route::patch('{id}', [UserController::class, 'update']);
            Route::patch('{id}/status', [UserController::class, 'updateStatus']);
        });

        // Master Data (Write: Admin PIC Only)
        Route::post('master/{resource}', [MasterDataController::class, 'store']);
        Route::patch('master/{resource}/{id}', [MasterDataController::class, 'update']);

        // Audit Log
        Route::get('audit-log', [AuditLogController::class, 'index']);

        // Kunjungan Admin Actions (Bulk Delete & Delete All)
        Route::prefix('kunjungan')->group(function () {
            Route::post('bulk-delete', [KunjunganController::class, 'bulkDestroy']);
            Route::delete('semua', [KunjunganController::class, 'destroyAll']);
        });

        // Import Admin Actions (Dampak & Hapus Import)
        Route::prefix('imports')->group(function () {
            Route::get('{id}/dampak', [ImportController::class, 'dampak'])->whereNumber('id');
            Route::delete('{id}', [ImportController::class, 'destroy'])->whereNumber('id');
        });
    });
});
