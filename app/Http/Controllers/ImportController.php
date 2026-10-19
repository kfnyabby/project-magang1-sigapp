<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Services\NuhaImportService;
use App\Support\SepClassifier;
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
            'file' => ['required', 'file', 'mimes:csv,xlsx,xls,txt', 'max:10240'],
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

        $totalBaris = $parsed['total_baris'];
        $duplikatDalamFile = $parsed['duplikat_dalam_file'];
        $barisError = $parsed['baris_error'];
        $barisBukanBpjs = $parsed['baris_bukan_bpjs'];
        $candidateRows = $parsed['rows'];

        // Cek ID yang sudah ada di database
        $candidateSimrsIds = array_column($candidateRows, 'id_kunjungan_simrs');
        $existingIds = Kunjungan::whereIn('id_kunjungan_simrs', $candidateSimrsIds)
            ->pluck('id_kunjungan_simrs')
            ->toArray();
        $existingSet = array_flip($existingIds);

        $barisBaru = 0;
        $barisSudahAda = 0;
        foreach ($candidateRows as $crow) {
            if (isset($existingSet[$crow['id_kunjungan_simrs']])) {
                $barisSudahAda++;
            } else {
                $barisBaru++;
            }
        }

        // Klasifikasi dan statistik SEP serta SEP bersama
        $sepCounts = [
            'valid' => 0,
            'rawat_inap' => 0,
            'tidak_valid' => 0,
        ];
        $validSepMap = [];

        foreach ($candidateRows as $crow) {
            $j = $crow['sep_jenis'];
            if (isset($sepCounts[$j])) {
                $sepCounts[$j]++;
            } else {
                $sepCounts['tidak_valid']++;
            }

            if ($j === SepClassifier::JENIS_VALID && ! empty($crow['no_sep'])) {
                $s = $crow['no_sep'];
                $validSepMap[$s] = ($validSepMap[$s] ?? 0) + 1;
            }
        }

        $jumlahSep = 0;
        $jumlahKunjungan = 0;
        foreach ($validSepMap as $sepVal => $freq) {
            if ($freq > 1) {
                $jumlahSep++;
                $jumlahKunjungan += $freq;
            }
        }
        $sepBersama = [
            'jumlah_sep' => $jumlahSep,
            'jumlah_kunjungan' => $jumlahKunjungan,
        ];

        // Master poliklinik baru (dengan ejaan pertama yang ditemukan)
        $existingPoliMaster = [];
        foreach (JenisLayanan::all() as $jl) {
            $normKey = strtoupper(NuhaImportService::normalizePoliName($jl->nama));
            $existingPoliMaster[$normKey] = true;
        }

        $newPoliSpellingMap = [];
        foreach ($candidateRows as $crow) {
            $poli = $crow['poliklinik'];
            $normKey = strtoupper($poli);
            if (! isset($existingPoliMaster[$normKey])) {
                if (! isset($newPoliSpellingMap[$normKey])) {
                    $newPoliSpellingMap[$normKey] = $poli;
                }
            }
        }
        $jenisLayananBaru = array_values($newPoliSpellingMap);

        // Contoh baris (maks 10 baris)
        $contohBaris = [];
        foreach (array_slice($candidateRows, 0, 10) as $crow) {
            $contohBaris[] = [
                'id_kunjungan_simrs' => $crow['id_kunjungan_simrs'],
                'tgl_registrasi' => $crow['tgl_registrasi_display'],
                'no_rm' => $crow['no_rm'],
                'jenis_layanan' => $crow['poliklinik'],
                'sep_jenis' => $crow['sep_jenis'],
            ];
        }

        $previewToken = 'pv_'.Str::random(40);
        $previewData = [
            'preview_token' => $previewToken,
            'user_id' => $request->user()->id,
            'original_name' => $originalName,
            'total_baris' => $totalBaris,
            'baris_baru' => $barisBaru,
            'baris_sudah_ada' => $barisSudahAda,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'duplikat_dalam_file' => $duplikatDalamFile,
            'baris_error' => $barisError,
            'sep' => $sepCounts,
            'sep_bersama' => $sepBersama,
            'jenis_layanan_baru' => $jenisLayananBaru,
            'contoh_baris' => $contohBaris,
            'rows' => $candidateRows,
        ];

        // Simpan pratinjau selama 60 menit
        Cache::put('nuha_import_'.$previewToken, $previewData, now()->addMinutes(60));

        return response()->json([
            'preview_token' => $previewToken,
            'total_baris' => $totalBaris,
            'baris_baru' => $barisBaru,
            'baris_sudah_ada' => $barisSudahAda,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'duplikat_dalam_file' => $duplikatDalamFile,
            'baris_error' => $barisError,
            'sep' => $sepCounts,
            'sep_bersama' => $sepBersama,
            'jenis_layanan_baru' => $jenisLayananBaru,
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
                // 1. Buat master jenis layanan baru jika belum ada
                $existingMap = [];
                foreach (JenisLayanan::all() as $jl) {
                    $normKey = strtoupper(NuhaImportService::normalizePoliName($jl->nama));
                    $existingMap[$normKey] = $jl;
                }

                foreach ($previewData['jenis_layanan_baru'] as $poliName) {
                    $normalized = NuhaImportService::normalizePoliName($poliName);
                    $normKey = strtoupper($normalized);

                    if (! isset($existingMap[$normKey])) {
                        $isKemo = (stripos($normalized, 'KEMO') !== false);
                        $excludeFrag = NuhaImportService::shouldExcludeFragmentasi($normalized);

                        $created = JenisLayanan::create([
                            'nama' => $normalized,
                            'is_kemo' => $isKemo,
                            'exclude_fragmentasi' => $excludeFrag,
                            'is_active' => true,
                        ]);
                        $existingMap[$normKey] = $created;
                    }
                }

                // Map semua poliklinik ke ID dengan normalisasi UPPERCASE
                $jenisLayananMap = [];
                foreach (JenisLayanan::all() as $jl) {
                    $normKey = strtoupper(NuhaImportService::normalizePoliName($jl->nama));
                    $jenisLayananMap[$normKey] = $jl->id;
                }

                // Hitung ulang baris yang sudah ada langsung di dalam transaksi
                $allSimrsIds = array_column($previewData['rows'], 'id_kunjungan_simrs');
                $existingIds = Kunjungan::whereIn('id_kunjungan_simrs', $allSimrsIds)
                    ->pluck('id_kunjungan_simrs')
                    ->toArray();
                $existingSet = array_flip($existingIds);

                $insertedCount = 0;
                $skippedCount = 0;
                $newRowsToInsert = [];

                foreach ($previewData['rows'] as $row) {
                    if (isset($existingSet[$row['id_kunjungan_simrs']])) {
                        $skippedCount++;
                        continue; // Lewati kunjungan yang sudah ada: kolom manual tidak pernah tertimpa
                    }

                    $poliKey = strtoupper(NuhaImportService::normalizePoliName($row['poliklinik']));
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
                        'sep_valid' => ($row['sep_jenis'] === SepClassifier::JENIS_VALID),
                        'sep_jenis' => $row['sep_jenis'],
                        'jenis_layanan_id' => $jenisLayananId,
                        'diinput_oleh_id' => $currentUser->id,
                        'pic_id' => $currentUser->id,
                        'version' => 1,
                        'import_batch_id' => null,
                        'detail_json' => ! empty($row['catatan']) ? json_encode(['catatan' => $row['catatan']]) : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    $insertedCount++;
                }

                // Buat ImportBatch
                $importBatch = ImportBatch::create([
                    'nama_file' => $previewData['original_name'],
                    'jumlah_baru' => $insertedCount,
                    'jumlah_dilewati' => $skippedCount,
                    'jumlah_error' => $previewData['baris_error'] ?? 0,
                    'jumlah_sep_invalid' => $previewData['sep']['tidak_valid'] ?? 0,
                    'diimport_oleh_id' => $currentUser->id,
                ]);

                if (! empty($newRowsToInsert)) {
                    foreach ($newRowsToInsert as &$r) {
                        $r['import_batch_id'] = $importBatch->id;
                    }
                    unset($r);

                    foreach (array_chunk($newRowsToInsert, 200) as $chunk) {
                        Kunjungan::insert($chunk);
                    }
                }

                AuditLog::create([
                    'user_id' => $currentUser->id,
                    'entitas' => 'import_batch',
                    'entitas_id' => $importBatch->id,
                    'aksi' => 'import',
                    'nilai_lama' => null,
                    'nilai_baru' => [
                        'nama_file' => $importBatch->nama_file,
                        'jumlah_baru' => $insertedCount,
                        'jumlah_dilewati' => $skippedCount,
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

        // Hapus token preview
        Cache::forget('nuha_import_'.$previewToken);

        return response()->json([
            'import_id' => $batch->id,
            'jumlah_baru' => $batch->jumlah_baru,
            'jumlah_dilewati' => $batch->jumlah_dilewati,
            'jumlah_error' => $batch->jumlah_error,
            'jumlah_sep_invalid' => $batch->jumlah_sep_invalid,
            'diimport_oleh' => $currentUser->name,
            'created_at' => $batch->created_at->format('Y-m-d H:i:s'),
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
