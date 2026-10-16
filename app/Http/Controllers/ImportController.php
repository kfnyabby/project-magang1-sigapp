<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Services\NuhaImportService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    public function __construct(protected NuhaImportService $importService) {}

    /**
     * Preview NUHA export file upload.
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,xlsx,xls', 'max:10240'],
        ]);

        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();

        try {
            $parsed = $this->importService->parseFile($file->getRealPath(), $originalName);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'kolom_hilang' => $e->getCode() === 422 ? explode(', ', str_replace('Kolom file tidak sesuai: ', '', $e->getMessage())) : [],
            ], 422);
        }

        $allRows = $parsed['rows'];
        $totalBaris = $parsed['total_baris'];

        // Separate error rows (e.g. invalid date parsing)
        $errorRows = array_filter($allRows, fn ($r) => ! empty($r['has_error']));
        $jumlahError = count($errorRows);

        // Valid rows only
        $validRows = array_filter($allRows, fn ($r) => empty($r['has_error']));

        // Separate BPJS vs non-BPJS from valid rows
        $bpjsRows = array_values(array_filter($validRows, fn ($r) => $r['is_bpjs']));
        $barisBukanBpjs = count($validRows) - count($bpjsRows);

        // Fetch existing SIMRS visit IDs from database
        $simrsIds = array_column($bpjsRows, 'id_kunjungan_simrs');
        $existingIds = Kunjungan::whereIn('id_kunjungan_simrs', $simrsIds)
            ->pluck('id_kunjungan_simrs')
            ->toArray();
        $existingSet = array_flip($existingIds);

        $barisBaruCount = 0;
        $barisSudahAdaCount = 0;
        $sepTidakValidCount = 0;
        $poliklinikSet = [];
        $contohBaris = [];

        // Existing master poliklinik names normalized to UPPERCASE TRIM
        $existingMasterPoli = JenisLayanan::pluck('nama')
            ->map(fn ($n) => strtoupper(trim($n)))
            ->toArray();

        foreach ($bpjsRows as $row) {
            $isAlreadyExist = isset($existingSet[$row['id_kunjungan_simrs']]);

            if ($isAlreadyExist) {
                $barisSudahAdaCount++;
            } else {
                $barisBaruCount++;
            }

            if (! $row['sep_valid']) {
                $sepTidakValidCount++;
            }

            $trimmedPoli = trim($row['poliklinik']);
            $poliUpper = strtoupper($trimmedPoli);
            if (! in_array($poliUpper, $existingMasterPoli) && ! in_array($trimmedPoli, $poliklinikSet)) {
                $poliklinikSet[] = $trimmedPoli;
            }

            if (count($contohBaris) < 5) {
                $contohBaris[] = [
                    'id_kunjungan_simrs' => $row['id_kunjungan_simrs'],
                    'tgl_registrasi' => $row['tgl_registrasi'],
                    'no_rm' => $row['no_rm'],
                    'nama_pasien' => $row['nama_pasien'],
                    'jenis_layanan' => $trimmedPoli,
                    'sep_valid' => $row['sep_valid'],
                ];
            }
        }

        $previewToken = 'pv_'.Str::random(40);
        $previewData = [
            'preview_token' => $previewToken,
            'user_id' => $request->user()->id,
            'original_name' => $originalName,
            'total_baris' => $totalBaris,
            'baris_baru' => $barisBaruCount,
            'baris_sudah_ada' => $barisSudahAdaCount,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'jumlah_error' => $jumlahError,
            'sep_tidak_valid' => $sepTidakValidCount,
            'jenis_layanan_baru' => array_values($poliklinikSet),
            'contoh_baris' => $contohBaris,
            'rows' => $bpjsRows,
        ];

        // Cache for 60 minutes
        Cache::put('nuha_import_'.$previewToken, $previewData, now()->addMinutes(60));

        return response()->json([
            'preview_token' => $previewToken,
            'total_baris' => $totalBaris,
            'baris_baru' => $barisBaruCount,
            'baris_sudah_ada' => $barisSudahAdaCount,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'jumlah_error' => $jumlahError,
            'sep_tidak_valid' => $sepTidakValidCount,
            'jenis_layanan_baru' => array_values($poliklinikSet),
            'contoh_baris' => $contohBaris,
        ]);
    }

    /**
     * Confirm NUHA file import.
     */
    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preview_token' => ['required', 'string'],
        ]);

        $previewToken = $validated['preview_token'];
        $previewData = Cache::get('nuha_import_'.$previewToken);

        if (! $previewData) {
            return response()->json([
                'message' => 'Pratinjau kedaluwarsa, upload ulang file.',
            ], 410);
        }

        $currentUser = $request->user();

        if ((int) ($previewData['user_id'] ?? 0) !== (int) $currentUser->id) {
            return response()->json([
                'message' => 'Pratinjau ini milik pengguna lain.',
            ], 403);
        }

        try {
            $batch = DB::transaction(function () use ($previewData, $currentUser) {
                // 1. Create missing Poliklinik in master table
                foreach ($previewData['jenis_layanan_baru'] as $poliName) {
                    $trimmed = trim($poliName);
                    $upper = strtoupper($trimmed);
                    $isKemo = str_contains($upper, 'KEMO');
                    // Strict check for Hemodialisa: avoid loose 'HD' substring
                    $excludeFrag = str_contains($upper, 'HEMODIALISA') || (bool) preg_match('/\bHD\b/', $upper);

                    $existing = JenisLayanan::whereRaw('UPPER(TRIM(nama)) = ?', [$upper])->first();
                    if (! $existing) {
                        JenisLayanan::create([
                            'nama' => $trimmed,
                            'is_kemo' => $isKemo,
                            'exclude_fragmentasi' => $excludeFrag,
                            'is_active' => true,
                        ]);
                    }
                }

                // Map all poliklinik to IDs normalized by UPPERCASE TRIM
                $jenisLayananMap = [];
                foreach (JenisLayanan::all() as $jl) {
                    $jenisLayananMap[strtoupper(trim($jl->nama))] = $jl->id;
                }

                // Re-fetch existing SIMRS IDs to avoid double insert
                $allSimrsIds = array_column($previewData['rows'], 'id_kunjungan_simrs');
                $existingIds = Kunjungan::whereIn('id_kunjungan_simrs', $allSimrsIds)
                    ->pluck('id_kunjungan_simrs')
                    ->toArray();
                $existingSet = array_flip($existingIds);

                // Create ImportBatch record
                $importBatch = ImportBatch::create([
                    'nama_file' => $previewData['original_name'],
                    'jumlah_baru' => 0,
                    'jumlah_dilewati' => $previewData['baris_sudah_ada'],
                    'jumlah_error' => $previewData['jumlah_error'] ?? 0,
                    'jumlah_sep_invalid' => $previewData['sep_tidak_valid'],
                    'diimport_oleh_id' => $currentUser->id,
                ]);

                $insertedCount = 0;
                $newRowsToInsert = [];

                foreach ($previewData['rows'] as $row) {
                    if (isset($existingSet[$row['id_kunjungan_simrs']])) {
                        continue; // Skip existing visit
                    }

                    $poliKey = strtoupper(trim($row['poliklinik']));
                    if (! isset($jenisLayananMap[$poliKey])) {
                        throw new Exception("Jenis layanan '{$row['poliklinik']}' tidak ditemukan.", 422);
                    }
                    $jenisLayananId = $jenisLayananMap[$poliKey];

                    $newRowsToInsert[] = [
                        'id_kunjungan_simrs' => $row['id_kunjungan_simrs'],
                        'tgl_registrasi' => $row['tgl_registrasi'],
                        'no_rm' => $row['no_rm'],
                        'nama_pasien' => $row['nama_pasien'],
                        'jenis_kelamin' => $row['jenis_kelamin'],
                        'umur' => $row['umur'],
                        'dpjp' => $row['dpjp'],
                        'asuransi' => $row['asuransi'],
                        'no_asuransi' => $row['no_asuransi'],
                        'no_sep' => $row['no_sep'],
                        'sep_valid' => $row['sep_valid'],
                        'jenis_layanan_id' => $jenisLayananId,
                        'diinput_oleh_id' => $currentUser->id,
                        'version' => 1,
                        'import_batch_id' => $importBatch->id,
                        'detail_json' => ! empty($row['catatan']) ? json_encode(['catatan' => $row['catatan']]) : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    $insertedCount++;
                }

                if (! empty($newRowsToInsert)) {
                    // Chunk insert
                    foreach (array_chunk($newRowsToInsert, 200) as $chunk) {
                        Kunjungan::insert($chunk);
                    }
                }

                $importBatch->update([
                    'jumlah_baru' => $insertedCount,
                ]);

                AuditLog::create([
                    'user_id' => $currentUser->id,
                    'entitas' => 'import_batch',
                    'entitas_id' => $importBatch->id,
                    'aksi' => 'import',
                    'nilai_lama' => null,
                    'nilai_baru' => [
                        'nama_file' => $importBatch->nama_file,
                        'jumlah_baru' => $insertedCount,
                        'jumlah_dilewati' => $importBatch->jumlah_dilewati,
                    ],
                ]);

                return $importBatch;
            });
        } catch (Exception $e) {
            if ($e->getCode() === 422) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }
            throw $e;
        }

        // Clear cache
        Cache::forget('nuha_import_'.$previewToken);

        return response()->json([
            'import_id' => $batch->id,
            'jumlah_baru' => $batch->jumlah_baru,
            'jumlah_dilewati' => $batch->jumlah_dilewati,
            'jumlah_error' => $batch->jumlah_error,
            'jumlah_sep_invalid' => $batch->jumlah_sep_invalid,
            'diimport_oleh' => $currentUser->name,
            'created_at' => $batch->created_at->toDateTimeString(),
        ], 201);
    }

    /**
     * Get import batch history.
     */
    public function history(): JsonResponse
    {
        $history = ImportBatch::with('diimportOleh:id,name')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'nama_file' => $b->nama_file,
                'jumlah_baru' => $b->jumlah_baru,
                'jumlah_dilewati' => $b->jumlah_dilewati,
                'diimport_oleh' => $b->diimportOleh ? $b->diimportOleh->name : null,
                'created_at' => $b->created_at->toDateTimeString(),
            ]);

        return response()->json([
            'data' => $history,
        ]);
    }
}
