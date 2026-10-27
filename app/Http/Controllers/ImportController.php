<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\JenisLayanan;
use App\Models\Kunjungan;
use App\Models\User;
use App\Services\NuhaImportService;
use App\Support\SepClassifier;
use Exception;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    public function __construct(protected NuhaImportService $importService) {}

    /**
     * Validasi dan tentukan user PIC yang dipilih.
     */
    protected function resolvePicUser(?int $picId, User $currentUser): User
    {
        if ($picId === null) {
            return $currentUser;
        }

        $targetUser = User::find($picId);
        if (! $targetUser || ! $targetUser->is_active) {
            throw new HttpResponseException(
                response()->json(['message' => 'PIC tidak ditemukan atau tidak aktif.'], 422)
            );
        }

        if ($currentUser->role !== 'admin_pic' && (int) $targetUser->id !== (int) $currentUser->id) {
            throw new HttpResponseException(
                response()->json(['message' => 'Hanya Admin PIC yang dapat memilih PIC.'], 403)
            );
        }

        return $targetUser;
    }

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
        $maxRows = (int) config('sigapp.import_max_rows', 5000);
        if ($totalBaris > $maxRows) {
            return response()->json([
                'message' => "Jumlah baris ({$totalBaris}) melebihi batas maksimal {$maxRows} baris.",
            ], 422);
        }

        $jenisSumber = $parsed['jenis_sumber'];
        $duplikatDalamFile = $parsed['duplikat_dalam_file'];
        $barisError = $parsed['baris_error'];
        $barisBukanBpjs = $parsed['baris_bukan_bpjs'];
        $barisDitolakAsuransi = $parsed['baris_ditolak_asuransi'];
        $candidateRows = $parsed['rows'];
        $allParsedRows = $parsed['all_rows'];

        // Cek ID yang sudah ada di database
        $candidateSimrsIds = array_column($candidateRows, 'id_kunjungan_simrs');
        $existingIds = Kunjungan::whereIn('id_kunjungan_simrs', $candidateSimrsIds)
            ->pluck('id_kunjungan_simrs')
            ->toArray();
        $existingSet = array_flip($existingIds);

        $barisBaru = 0;
        $barisSudahAda = 0;
        foreach ($candidateRows as $crow) {
            $pIdx = $crow['parsed_row_index'];
            if (isset($existingSet[$crow['id_kunjungan_simrs']])) {
                $barisSudahAda++;
                if (isset($allParsedRows[$pIdx])) {
                    $allParsedRows[$pIdx]['status_baris'] = 'sudah_ada';
                    $allParsedRows[$pIdx]['alasan'] = 'Kunjungan sudah ada di database';
                }
            } else {
                $barisBaru++;
                if (isset($allParsedRows[$pIdx])) {
                    $allParsedRows[$pIdx]['status_baris'] = 'baru';
                    $allParsedRows[$pIdx]['alasan'] = null;
                }
            }
        }

        // Klasifikasi dan statistik SEP serta SEP bersama
        $sepCounts = [
            'valid' => 0,
            'rawat_inap' => 0,
            'tidak_valid' => 0,
            'batal' => 0,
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
                'nama_pasien' => $crow['nama_pasien'] ?? null,
                'jenis_layanan' => $crow['poliklinik'],
                'sep_jenis' => $crow['sep_jenis'],
            ];
        }

        $previewToken = 'pv_'.Str::random(40);
        $previewData = [
            'preview_token' => $previewToken,
            'user_id' => $request->user()->id,
            'original_name' => $originalName,
            'jenis_sumber' => $jenisSumber,
            'total_baris' => $totalBaris,
            'baris_baru' => $barisBaru,
            'baris_sudah_ada' => $barisSudahAda,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'baris_ditolak_asuransi' => $barisDitolakAsuransi,
            'duplikat_dalam_file' => $duplikatDalamFile,
            'baris_error' => $barisError,
            'sep' => $sepCounts,
            'sep_bersama' => $sepBersama,
            'jenis_layanan_baru' => $jenisLayananBaru,
            'contoh_baris' => $contohBaris,
            'rows' => $candidateRows,
            'all_rows' => $allParsedRows,
        ];

        // Simpan pratinjau selama 60 menit
        Cache::put('nuha_import_'.$previewToken, $previewData, now()->addMinutes(60));

        return response()->json([
            'preview_token' => $previewToken,
            'jenis_sumber' => $jenisSumber,
            'total_baris' => $totalBaris,
            'baris_baru' => $barisBaru,
            'baris_sudah_ada' => $barisSudahAda,
            'baris_bukan_bpjs' => $barisBukanBpjs,
            'baris_ditolak_asuransi' => $barisDitolakAsuransi,
            'duplikat_dalam_file' => $duplikatDalamFile,
            'baris_error' => $barisError,
            'sep' => $sepCounts,
            'sep_bersama' => $sepBersama,
            'jenis_layanan_baru' => $jenisLayananBaru,
            'contoh_baris' => $contohBaris,
        ]);
    }

    /**
     * Get paginated and filtered preview rows.
     */
    public function previewBaris(Request $request, string $token): JsonResponse
    {
        $previewData = Cache::get('nuha_import_'.$token);

        if (! $previewData) {
            return response()->json([
                'message' => 'Pratinjau kedaluwarsa, upload ulang file.',
            ], 410);
        }

        if ((int) ($previewData['user_id'] ?? 0) !== (int) $request->user()->id) {
            return response()->json([
                'message' => 'Pratinjau ini milik pengguna lain.',
            ], 403);
        }

        $allRows = $previewData['all_rows'] ?? [];
        $collection = collect($allRows);

        if ($request->filled('status')) {
            $status = (string) $request->query('status');
            $collection = $collection->filter(fn ($r) => ($r['status_baris'] ?? '') === $status);
        }

        if ($request->filled('q')) {
            $rawSearch = (string) $request->query('q');
            $lower = mb_strtolower(trim($rawSearch));
            $collection = $collection->filter(function ($r) use ($lower) {
                return str_contains(mb_strtolower((string) ($r['nama_pasien'] ?? '')), $lower)
                    || str_contains(mb_strtolower((string) ($r['no_rm'] ?? '')), $lower)
                    || str_contains(mb_strtolower((string) ($r['id_kunjungan_simrs'] ?? '')), $lower)
                    || str_contains(mb_strtolower((string) ($r['no_sep'] ?? '')), $lower);
            });
        }

        $total = $collection->count();
        $perPage = max(1, min(100, (int) $request->query('per_page', 50)));
        $page = max(1, (int) $request->query('page', 1));
        $slice = $collection->slice(($page - 1) * $perPage, $perPage)->values();

        $formattedItems = $slice->map(function ($r) {
            return [
                'nomor_baris' => $r['nomor_baris'],
                'id_kunjungan_simrs' => $r['id_kunjungan_simrs'],
                'tgl_registrasi' => $r['tgl_registrasi'],
                'no_rm' => $r['no_rm'],
                'nama_pasien' => $r['nama_pasien'],
                'jenis_kelamin' => $r['jenis_kelamin'],
                'umur' => $r['umur'],
                'jenis_layanan' => $r['jenis_layanan'],
                'dpjp' => $r['dpjp'],
                'asuransi' => $r['asuransi'],
                'no_sep' => $r['no_sep'],
                'sep_jenis' => $r['sep_jenis'],
                'keterangan' => $r['keterangan'],
                'tindak_lanjut_igd' => $r['tindak_lanjut_igd'],
                'status_baris' => $r['status_baris'],
                'alasan' => $r['alasan'],
            ];
        })->all();

        return response()->json([
            'data' => $formattedItems,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) ceil($total / $perPage) ?: 1,
            ],
        ]);
    }

    /**
     * Confirm NUHA file import.
     */
    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preview_token' => ['required', 'string'],
            'pic_id' => ['nullable', 'integer'],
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

        $targetPicId = $request->has('pic_id') && $request->input('pic_id') !== null
            ? (int) $request->input('pic_id')
            : null;
        $targetPic = $this->resolvePicUser($targetPicId, $currentUser);

        try {
            $batch = DB::transaction(function () use ($previewData, $currentUser, $targetPic) {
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
                $jenisSumber = $previewData['jenis_sumber'] ?? 'umum';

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

                    $detail = [];
                    if (! empty($row['catatan'])) {
                        $detail['keterangan'] = $row['catatan'];
                        $detail['catatan'] = $row['catatan'];
                    }
                    if ($jenisSumber === 'igd') {
                        if (! empty($row['tindak_lanjut_igd'])) {
                            $detail['tindak_lanjut_igd'] = $row['tindak_lanjut_igd'];
                        }
                        if (! empty($row['poli_asal'])) {
                            $detail['poli_asal'] = $row['poli_asal'];
                        }
                    }
                    if (! empty($row['keterangan_klaim'])) {
                        $detail['keterangan_klaim'] = $row['keterangan_klaim'];
                    }
                    if (! empty($row['eklaim']) && is_array($row['eklaim'])) {
                        $detail['eklaim'] = $row['eklaim'];
                    }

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
                        'pic_id' => $targetPic->id,
                        'version' => 1,
                        'import_batch_id' => null,
                        'detail_json' => ! empty($detail) ? json_encode($detail) : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    $insertedCount++;
                }

                $tanggalAwal = null;
                $tanggalAkhir = null;
                if (! empty($newRowsToInsert)) {
                    $dates = array_column($newRowsToInsert, 'tgl_registrasi');
                    $tanggalAwal = substr((string) min($dates), 0, 10);
                    $tanggalAkhir = substr((string) max($dates), 0, 10);
                }

                // Buat ImportBatch
                $importBatch = ImportBatch::create([
                    'nama_file' => $previewData['original_name'],
                    'jenis_sumber' => $jenisSumber,
                    'tanggal_awal' => $tanggalAwal,
                    'tanggal_akhir' => $tanggalAkhir,
                    'jumlah_baru' => $insertedCount,
                    'jumlah_dilewati' => $skippedCount,
                    'jumlah_error' => $previewData['baris_error'] ?? 0,
                    'jumlah_sep_invalid' => $previewData['sep']['tidak_valid'] ?? 0,
                    'diimport_oleh_id' => $currentUser->id,
                    'pic_id' => $targetPic->id,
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
                        'jenis_sumber' => $importBatch->jenis_sumber,
                        'jumlah_baru' => $insertedCount,
                        'jumlah_dilewati' => $skippedCount,
                        'pic_id' => $targetPic->id,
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

        $matcher = app(\App\Services\RencanaMatcher::class);
        $jumlahPemberitahuanBaru = $matcher->matchImportBatch($batch->id);

        return response()->json([
            'import_id' => $batch->id,
            'nama_file' => $batch->nama_file,
            'jenis_sumber' => $batch->jenis_sumber,
            'tanggal_awal' => $batch->tanggal_awal?->format('Y-m-d'),
            'tanggal_akhir' => $batch->tanggal_akhir?->format('Y-m-d'),
            'jumlah_baru' => $batch->jumlah_baru,
            'jumlah_dilewati' => $batch->jumlah_dilewati,
            'jumlah_error' => $batch->jumlah_error,
            'jumlah_sep_invalid' => $batch->jumlah_sep_invalid,
            'diimport_oleh' => $currentUser->name,
            'pic' => [
                'id' => $targetPic->id,
                'name' => $targetPic->name,
            ],
            'created_at' => $batch->created_at->format('Y-m-d H:i:s'),
            'pemberitahuan_rencana' => [
                'jumlah_baru' => $jumlahPemberitahuanBaru,
            ],
        ], 201);
    }

    /**
     * Batch confirm multiple import previews in a single atomic transaction.
     */
    public function batch(Request $request): JsonResponse
    {
        $request->validate([
            'preview_tokens' => ['required', 'array', 'min:1', 'max:6'],
            'preview_tokens.*' => ['required', 'string'],
            'pic_id' => ['nullable', 'integer'],
            'pic_per_token' => ['nullable', 'array'],
            'pic_per_token.*' => ['nullable', 'integer'],
        ], [
            'preview_tokens.required' => 'Daftar preview token wajib diisi.',
            'preview_tokens.array' => 'Daftar preview token harus berupa array.',
            'preview_tokens.min' => 'Minimal 1 preview token.',
            'preview_tokens.max' => 'Maksimal 6 preview token sekaligus dalam satu batch import.',
        ]);

        $tokens = $request->input('preview_tokens');
        $currentUser = $request->user();

        // Validasi pic_per_token: semua key harus ada di preview_tokens
        $picPerTokenInput = $request->input('pic_per_token');
        if (is_array($picPerTokenInput)) {
            foreach (array_keys($picPerTokenInput) as $tKey) {
                if (! in_array((string) $tKey, $tokens, true)) {
                    return response()->json([
                        'message' => 'Token pada pic_per_token tidak ditemukan dalam daftar preview token.',
                    ], 422);
                }
            }
        }

        // Resolusi PIC default dan per token
        $defaultPicId = $request->has('pic_id') && $request->input('pic_id') !== null
            ? (int) $request->input('pic_id')
            : null;
        $defaultPic = $this->resolvePicUser($defaultPicId, $currentUser);

        $picPerTokenUsers = [];
        if (is_array($picPerTokenInput)) {
            foreach ($picPerTokenInput as $tKey => $pId) {
                if ($pId !== null) {
                    $picPerTokenUsers[(string) $tKey] = $this->resolvePicUser((int) $pId, $currentUser);
                }
            }
        }

        $previewDataList = [];

        foreach ($tokens as $token) {
            $pData = Cache::get('nuha_import_'.$token);
            if (! $pData) {
                return response()->json([
                    'message' => 'Pratinjau kedaluwarsa, upload ulang file.',
                ], 410);
            }
            if ((int) ($pData['user_id'] ?? 0) !== (int) $currentUser->id) {
                return response()->json([
                    'message' => 'Pratinjau ini milik pengguna lain.',
                ], 403);
            }
            $previewDataList[] = $pData;
        }

        try {
            $batchResults = DB::transaction(function () use ($previewDataList, $currentUser, $defaultPic, $picPerTokenUsers) {
                // 1. Master jenis layanan baru dari seluruh file
                $existingMap = [];
                foreach (JenisLayanan::all() as $jl) {
                    $normKey = strtoupper(NuhaImportService::normalizePoliName($jl->nama));
                    $existingMap[$normKey] = $jl;
                }

                foreach ($previewDataList as $pData) {
                    foreach ($pData['jenis_layanan_baru'] as $poliName) {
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
                }

                $jenisLayananMap = [];
                foreach (JenisLayanan::all() as $jl) {
                    $normKey = strtoupper(NuhaImportService::normalizePoliName($jl->nama));
                    $jenisLayananMap[$normKey] = $jl->id;
                }

                // 2. Kumpulkan semua id_kunjungan_simrs untuk cek yang sudah ada di DB
                $allCandidateIds = [];
                foreach ($previewDataList as $pData) {
                    foreach ($pData['rows'] as $r) {
                        $allCandidateIds[] = $r['id_kunjungan_simrs'];
                    }
                }
                $existingDbIds = Kunjungan::whereIn('id_kunjungan_simrs', array_unique($allCandidateIds))
                    ->pluck('id_kunjungan_simrs')
                    ->toArray();
                $seenSimrsIds = array_flip($existingDbIds);

                $results = [];

                foreach ($previewDataList as $previewData) {
                    $fileToken = $previewData['preview_token'] ?? null;
                    $targetPic = ($fileToken && isset($picPerTokenUsers[$fileToken]))
                        ? $picPerTokenUsers[$fileToken]
                        : $defaultPic;

                    $insertedCount = 0;
                    $skippedCount = 0;
                    $newRowsToInsert = [];
                    $jenisSumber = $previewData['jenis_sumber'] ?? 'umum';

                    foreach ($previewData['rows'] as $row) {
                        $simrsId = $row['id_kunjungan_simrs'];
                        if (isset($seenSimrsIds[$simrsId])) {
                            $skippedCount++;
                            continue;
                        }
                        $seenSimrsIds[$simrsId] = true;

                        $poliKey = strtoupper(NuhaImportService::normalizePoliName($row['poliklinik']));
                        if (! isset($jenisLayananMap[$poliKey])) {
                            throw new Exception("Jenis layanan '{$row['poliklinik']}' tidak ditemukan.", 422);
                        }
                        $jenisLayananId = $jenisLayananMap[$poliKey];

                        $detail = [];
                        if (! empty($row['catatan'])) {
                            $detail['keterangan'] = $row['catatan'];
                            $detail['catatan'] = $row['catatan'];
                        }
                        if ($jenisSumber === 'igd') {
                            if (! empty($row['tindak_lanjut_igd'])) {
                                $detail['tindak_lanjut_igd'] = $row['tindak_lanjut_igd'];
                            }
                            if (! empty($row['poli_asal'])) {
                                $detail['poli_asal'] = $row['poli_asal'];
                            }
                        }
                        if (! empty($row['keterangan_klaim'])) {
                            $detail['keterangan_klaim'] = $row['keterangan_klaim'];
                        }
                        if (! empty($row['eklaim']) && is_array($row['eklaim'])) {
                            $detail['eklaim'] = $row['eklaim'];
                        }

                        $newRowsToInsert[] = [
                            'id_kunjungan_simrs' => $simrsId,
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
                            'pic_id' => $targetPic->id,
                            'version' => 1,
                            'import_batch_id' => null,
                            'detail_json' => ! empty($detail) ? json_encode($detail) : null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];

                        $insertedCount++;
                    }

                    $tanggalAwal = null;
                    $tanggalAkhir = null;
                    if (! empty($newRowsToInsert)) {
                        $dates = array_column($newRowsToInsert, 'tgl_registrasi');
                        $tanggalAwal = substr((string) min($dates), 0, 10);
                        $tanggalAkhir = substr((string) max($dates), 0, 10);
                    }

                    $importBatch = ImportBatch::create([
                        'nama_file' => $previewData['original_name'],
                        'jenis_sumber' => $jenisSumber,
                        'tanggal_awal' => $tanggalAwal,
                        'tanggal_akhir' => $tanggalAkhir,
                        'jumlah_baru' => $insertedCount,
                        'jumlah_dilewati' => $skippedCount,
                        'jumlah_error' => $previewData['baris_error'] ?? 0,
                        'jumlah_sep_invalid' => $previewData['sep']['tidak_valid'] ?? 0,
                        'diimport_oleh_id' => $currentUser->id,
                        'pic_id' => $targetPic->id,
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
                            'jenis_sumber' => $importBatch->jenis_sumber,
                            'jumlah_baru' => $insertedCount,
                            'jumlah_dilewati' => $skippedCount,
                            'pic_id' => $targetPic->id,
                        ],
                    ]);

                    $results[] = [
                        'import_id' => $importBatch->id,
                        'nama_file' => $importBatch->nama_file,
                        'jenis_sumber' => $importBatch->jenis_sumber,
                        'tanggal_awal' => $importBatch->tanggal_awal?->format('Y-m-d'),
                        'tanggal_akhir' => $importBatch->tanggal_akhir?->format('Y-m-d'),
                        'jumlah_baru' => $importBatch->jumlah_baru,
                        'jumlah_dilewati' => $importBatch->jumlah_dilewati,
                        'jumlah_error' => $importBatch->jumlah_error,
                        'jumlah_sep_invalid' => $importBatch->jumlah_sep_invalid,
                        'diimport_oleh' => $currentUser->name,
                        'pic' => [
                            'id' => $targetPic->id,
                            'name' => $targetPic->name,
                        ],
                        'created_at' => $importBatch->created_at->format('Y-m-d H:i:s'),
                    ];
                }

                return $results;
            });
        } catch (Exception $e) {
            if ($e->getCode() === 422) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }
            throw $e;
        }

        foreach ($tokens as $token) {
            Cache::forget('nuha_import_'.$token);
        }

        $matcher = app(\App\Services\RencanaMatcher::class);
        $totalPemberitahuanBaru = 0;
        foreach ($batchResults as &$bRes) {
            $jBaru = $matcher->matchImportBatch($bRes['import_id']);
            $bRes['pemberitahuan_rencana'] = [
                'jumlah_baru' => $jBaru,
            ];
            $totalPemberitahuanBaru += $jBaru;
        }
        unset($bRes);

        return response()->json([
            'data' => $batchResults,
            'pemberitahuan_rencana' => [
                'jumlah_baru' => $totalPemberitahuanBaru,
            ],
        ], 201);
    }

    /**
     * Get import batch history.
     */
    public function history(): JsonResponse
    {
        $history = ImportBatch::with([
            'diimportOleh:id,name',
            'dihapusOleh:id,name',
            'pic:id,name',
        ])
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'nama_file' => $b->nama_file,
                'jenis_sumber' => $b->jenis_sumber ?? 'umum',
                'tanggal_awal' => $b->tanggal_awal?->format('Y-m-d'),
                'tanggal_akhir' => $b->tanggal_akhir?->format('Y-m-d'),
                'jumlah_baru' => $b->jumlah_baru,
                'jumlah_dilewati' => $b->jumlah_dilewati,
                'status' => $b->dihapus_pada ? 'dihapus' : 'aktif',
                'dihapus_pada' => $b->dihapus_pada?->format('Y-m-d H:i:s'),
                'dihapus_oleh' => $b->dihapusOleh ? $b->dihapusOleh->name : null,
                'diimport_oleh' => $b->diimportOleh ? $b->diimportOleh->name : null,
                'pic' => $b->pic ? [
                    'id' => $b->pic->id,
                    'name' => $b->pic->name,
                ] : null,
                'created_at' => $b->created_at->toDateTimeString(),
            ]);

        return response()->json([
            'data' => $history,
        ]);
    }

    /**
     * Hitung dampak penghapusan batch import (Admin PIC).
     */
    public function dampak(int $id): JsonResponse
    {
        $batch = ImportBatch::with(['diimportOleh:id,name', 'pic:id,name'])->find($id);

        if (! $batch) {
            return response()->json([
                'message' => 'Batch import tidak ditemukan.',
            ], 404);
        }

        $visitsQuery = Kunjungan::where('import_batch_id', $id);
        $jumlahKunjungan = (clone $visitsQuery)->count();

        $stats = (clone $visitsQuery)
            ->selectRaw('MIN(tgl_registrasi) as min_tgl, MAX(tgl_registrasi) as max_tgl')
            ->first();

        $tanggalAwal = $stats && $stats->min_tgl
            ? substr((string) $stats->min_tgl, 0, 10)
            : ($batch->tanggal_awal?->format('Y-m-d') ?? null);

        $tanggalAkhir = $stats && $stats->max_tgl
            ? substr((string) $stats->max_tgl, 0, 10)
            : ($batch->tanggal_akhir?->format('Y-m-d') ?? null);

        $jumlahSudahDiisi = (clone $visitsQuery)
            ->where(function ($q) {
                $q->whereNotNull('potensi_pending_id')
                    ->orWhereNotNull('sub_kategori_id')
                    ->orWhereNotNull('status_kendala_id')
                    ->orWhereNotNull('status_klaim_id')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('kendala')->where('kendala', '!=', '');
                    })
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('tindak_lanjut')->where('tindak_lanjut', '!=', '');
                    })
                    ->orWhereNotNull('tarif')
                    ->orWhereNotNull('sep_override_status');
            })
            ->count();

        $batchVisitIds = (clone $visitsQuery)->pluck('id')->toArray();

        $inGroupVisits = (clone $visitsQuery)->whereNotNull('kelompok_id')->pluck('id')->toArray();
        $asUtamaVisits = ! empty($batchVisitIds)
            ? DB::table('kelompok_tagihan')->whereIn('kunjungan_utama_id', $batchVisitIds)->pluck('kunjungan_utama_id')->toArray()
            : [];
        $tergabungVisits = array_unique(array_merge($inGroupVisits, $asUtamaVisits));
        $jumlahTergabung = count($tergabungVisits);

        $kelompokIds1 = (clone $visitsQuery)->whereNotNull('kelompok_id')->pluck('kelompok_id')->toArray();
        $kelompokIds2 = ! empty($batchVisitIds)
            ? DB::table('kelompok_tagihan')->whereIn('kunjungan_utama_id', $batchVisitIds)->pluck('id')->toArray()
            : [];
        $kelompokTerdampakIds = array_values(array_unique(array_merge($kelompokIds1, $kelompokIds2)));
        $jumlahKelompokTerdampak = count($kelompokTerdampakIds);

        return response()->json([
            'id' => $batch->id,
            'nama_file' => $batch->nama_file,
            'diimport_oleh' => $batch->diimportOleh ? $batch->diimportOleh->name : null,
            'pic' => $batch->pic ? ['id' => $batch->pic->id, 'name' => $batch->pic->name] : null,
            'tanggal_import' => $batch->created_at->format('Y-m-d H:i:s'),
            'status' => $batch->dihapus_pada ? 'dihapus' : 'aktif',
            'jumlah_kunjungan' => $jumlahKunjungan,
            'tanggal_awal' => $tanggalAwal,
            'tanggal_akhir' => $tanggalAkhir,
            'jumlah_sudah_diisi' => $jumlahSudahDiisi,
            'jumlah_tergabung' => $jumlahTergabung,
            'jumlah_kelompok_terdampak' => $jumlahKelompokTerdampak,
        ]);
    }

    /**
     * Hapus data kunjungan milik batch import (Admin PIC).
     */
    public function destroy(Request $request, int $id, \App\Services\KelompokTagihanService $kelompokService): JsonResponse
    {
        $batch = ImportBatch::find($id);

        if (! $batch) {
            return response()->json([
                'message' => 'Batch import tidak ditemukan.',
            ], 404);
        }

        if ($batch->dihapus_pada !== null) {
            return response()->json([
                'message' => 'Batch import sudah dihapus sebelumnya.',
            ], 409);
        }

        $expectedPhrase = "HAPUS IMPORT #{$id}";
        $validated = $request->validate([
            'konfirmasi' => ['required', 'string'],
            'urai_kelompok' => ['nullable', 'boolean'],
        ], [
            'konfirmasi.required' => 'Konfirmasi teks wajib diisi.',
        ]);

        if (trim($validated['konfirmasi']) !== $expectedPhrase) {
            return response()->json([
                'message' => "Konfirmasi teks tidak sesuai. Ketik \"{$expectedPhrase}\" untuk melanjutkan.",
                'errors' => [
                    'konfirmasi' => ["Ketik \"{$expectedPhrase}\" untuk melanjutkan."],
                ],
            ], 422);
        }

        $uraiKelompok = filter_var($request->input('urai_kelompok', false), FILTER_VALIDATE_BOOLEAN);
        $currentUser = $request->user();

        return DB::transaction(function () use ($id, $currentUser, $uraiKelompok, $kelompokService) {
            $batch = ImportBatch::with('diimportOleh:id,name')->where('id', $id)->lockForUpdate()->first();

            if (! $batch) {
                return response()->json([
                    'message' => 'Batch import tidak ditemukan.',
                ], 404);
            }

            if ($batch->dihapus_pada !== null) {
                return response()->json([
                    'message' => 'Batch import sudah dihapus sebelumnya.',
                ], 409);
            }

            $visitsQuery = Kunjungan::where('import_batch_id', $id);
            $batchVisitIds = (clone $visitsQuery)->pluck('id')->toArray();

            // Cek kunjungan yang tergabung dalam kelompok tagihan
            $inGroupVisits = (clone $visitsQuery)->whereNotNull('kelompok_id')->pluck('id')->toArray();
            $asUtamaVisits = ! empty($batchVisitIds)
                ? DB::table('kelompok_tagihan')->whereIn('kunjungan_utama_id', $batchVisitIds)->pluck('kunjungan_utama_id')->toArray()
                : [];
            $tergabungVisits = array_unique(array_merge($inGroupVisits, $asUtamaVisits));
            $jumlahTergabung = count($tergabungVisits);

            $kelompokIds1 = (clone $visitsQuery)->whereNotNull('kelompok_id')->pluck('kelompok_id')->toArray();
            $kelompokIds2 = ! empty($batchVisitIds)
                ? DB::table('kelompok_tagihan')->whereIn('kunjungan_utama_id', $batchVisitIds)->pluck('id')->toArray()
                : [];
            $affectedKelompokIds = array_values(array_unique(array_merge($kelompokIds1, $kelompokIds2)));

            if ($jumlahTergabung > 0 && ! $uraiKelompok) {
                return response()->json([
                    'message' => "Terdapat {$jumlahTergabung} kunjungan yang sedang tergabung dalam kelompok tagihan. Aktifkan opsi urai kelompok untuk melanjutkan.",
                    'jumlah_tergabung' => $jumlahTergabung,
                    'kelompok_ids' => $affectedKelompokIds,
                ], 422);
            }

            $jumlahKelompokDiurai = 0;
            if ($uraiKelompok && ! empty($affectedKelompokIds)) {
                foreach ($affectedKelompokIds as $kId) {
                    $grp = \App\Models\KelompokTagihan::where('id', $kId)->lockForUpdate()->first();
                    if ($grp) {
                        $kelompokService->dissolve($grp, $currentUser);
                        $jumlahKelompokDiurai++;
                    }
                }
            }

            // Hitung jumlah_sudah_diisi sebelum kunjungan dihapus
            $jumlahSudahDiisi = (clone $visitsQuery)
                ->where(function ($q) {
                    $q->whereNotNull('potensi_pending_id')
                        ->orWhereNotNull('sub_kategori_id')
                        ->orWhereNotNull('status_kendala_id')
                        ->orWhereNotNull('status_klaim_id')
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('kendala')->where('kendala', '!=', '');
                        })
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('tindak_lanjut')->where('tindak_lanjut', '!=', '');
                        })
                        ->orWhereNotNull('tarif')
                        ->orWhereNotNull('sep_override_status');
                })
                ->count();

            // Hapus kunjungan per potongan (chunk) 500 baris
            $deletedVisitsCount = 0;
            while (true) {
                $chunkIds = Kunjungan::where('import_batch_id', $id)->limit(500)->pluck('id')->toArray();
                if (empty($chunkIds)) {
                    break;
                }
                $deleted = Kunjungan::whereIn('id', $chunkIds)->delete();
                $deletedVisitsCount += $deleted;
                if ($deleted === 0) {
                    break;
                }
            }

            // Update import_batches: dihapus_pada, dihapus_oleh_id, jumlah_dihapus (JANGAN hapus baris import_batches)
            $batch->update([
                'dihapus_pada' => now(),
                'dihapus_oleh_id' => $currentUser->id,
                'jumlah_dihapus' => $deletedVisitsCount,
            ]);

            // SATU audit log
            AuditLog::create([
                'user_id' => $currentUser->id,
                'entitas' => 'import_batch',
                'entitas_id' => $batch->id,
                'aksi' => 'hapus_import',
                'nilai_lama' => [
                    'nama_file' => $batch->nama_file,
                    'tanggal_awal' => $batch->tanggal_awal?->format('Y-m-d'),
                    'tanggal_akhir' => $batch->tanggal_akhir?->format('Y-m-d'),
                    'jumlah_kunjungan_dihapus' => $deletedVisitsCount,
                    'jumlah_sudah_diisi' => $jumlahSudahDiisi,
                    'jumlah_kelompok_diurai' => $jumlahKelompokDiurai,
                    'diimport_oleh' => $batch->diimportOleh ? $batch->diimportOleh->name : null,
                ],
                'nilai_baru' => null,
            ]);

            return response()->json([
                'message' => "Data import {$batch->nama_file} berhasil dihapus ({$deletedVisitsCount} data kunjungan).",
                'jumlah_dihapus' => $deletedVisitsCount,
                'jumlah_kelompok_diurai' => $jumlahKelompokDiurai,
            ], 200);
        });
    }
}
