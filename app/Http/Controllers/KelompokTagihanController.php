<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\JenisLayanan;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KelompokTagihanController extends Controller
{
    /**
     * Create a new group for merging bills.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'potensi_pending_id' => ['required', 'exists:potensi_pending,id'],
            'kunjungan_utama_id' => ['required', 'exists:kunjungan,id'],
            'kunjungan_ids' => ['required', 'array', 'min:2'],
            'kunjungan_ids.*' => ['integer', 'distinct', 'exists:kunjungan,id'],
            'catatan' => ['nullable', 'string'],
        ]);

        $potensi = PotensiPending::findOrFail($validated['potensi_pending_id']);

        if (! $potensi->ada_gabung) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => [
                    'potensi_pending_id' => ['Kategori ini tidak menggabungkan tagihan.'],
                ],
            ], 422);
        }

        if (! in_array($validated['kunjungan_utama_id'], $validated['kunjungan_ids'])) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => [
                    'kunjungan_utama_id' => ['Kunjungan utama harus anggota kelompok.'],
                ],
            ], 422);
        }

        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first() ?? StatusKlaim::firstOrCreate(
            ['kode' => 'digabung'],
            ['nama' => 'Digabung', 'warna' => 'gray', 'is_system' => true, 'is_active' => true]
        );

        $currentUser = $request->user();

        $group = DB::transaction(function () use ($validated, $potensi, $statusDigabung, $currentUser) {
            $visits = Kunjungan::whereIn('id', $validated['kunjungan_ids'])->lockForUpdate()->get();

            // Validate that all visits belong to same No. RM
            $rmList = $visits->pluck('no_rm')->unique();
            if ($rmList->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'kunjungan_ids' => ['Semua kunjungan harus milik No. RM yang sama.'],
                ]);
            }

            // Validate that no visit is already in another group
            foreach ($visits as $v) {
                if (! is_null($v->kelompok_id)) {
                    throw new \Illuminate\Http\Exceptions\HttpResponseException(
                        response()->json(['message' => "Kunjungan {$v->id} sudah tergabung di kelompok lain."], 409)
                    );
                }
            }

            // Validate strategi_gabung
            $strategiError = $this->validateStrategiGabung($potensi->strategi_gabung, $visits, $validated['kunjungan_utama_id']);
            if ($strategiError) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'kunjungan_utama_id' => [$strategiError],
                ]);
            }

            $kelompok = KelompokTagihan::create([
                'potensi_pending_id' => $potensi->id,
                'kunjungan_utama_id' => $validated['kunjungan_utama_id'],
                'catatan' => $validated['catatan'] ?? null,
                'dibuat_oleh_id' => $currentUser->id,
            ]);

            foreach ($visits as $visit) {
                $oldValues = [
                    'kelompok_id' => $visit->kelompok_id,
                    'peran_gabung' => $visit->peran_gabung,
                    'status_klaim_id' => $visit->status_klaim_id,
                    'potensi_pending_id' => $visit->potensi_pending_id,
                    'version' => $visit->version,
                ];

                $isUtama = ((int) $visit->id === (int) $validated['kunjungan_utama_id']);
                $visit->kelompok_id = $kelompok->id;
                $visit->peran_gabung = $isUtama ? 'utama' : 'digabung';
                $visit->status_klaim_sebelum_gabung_id = $visit->status_klaim_id;
                $visit->potensi_pending_sebelum_gabung_id = $visit->potensi_pending_id;
                $visit->potensi_pending_id = $potensi->id;

                if (! $isUtama) {
                    $visit->status_klaim_id = $statusDigabung->id;
                }

                $visit->version = $visit->version + 1;
                $visit->save();

                AuditLog::create([
                    'user_id' => $currentUser->id,
                    'entitas' => 'kunjungan',
                    'entitas_id' => $visit->id,
                    'aksi' => 'gabung_tagihan',
                    'nilai_lama' => $oldValues,
                    'nilai_baru' => [
                        'kelompok_id' => $visit->kelompok_id,
                        'peran_gabung' => $visit->peran_gabung,
                        'status_klaim_id' => $visit->status_klaim_id,
                        'potensi_pending_id' => $visit->potensi_pending_id,
                        'version' => $visit->version,
                    ],
                ]);
            }

            AuditLog::create([
                'user_id' => $currentUser->id,
                'entitas' => 'kelompok_tagihan',
                'entitas_id' => $kelompok->id,
                'aksi' => 'create',
                'nilai_lama' => null,
                'nilai_baru' => [
                    'potensi_pending' => $potensi->nama,
                    'kunjungan_utama_id' => $kelompok->kunjungan_utama_id,
                    'kunjungan_ids' => $validated['kunjungan_ids'],
                ],
            ]);

            return $kelompok;
        });

        $group->load(['potensiPending', 'anggota.statusKlaim']);

        $anggotaFormatted = $group->anggota->map(fn ($a) => [
            'id' => $a->id,
            'peran_gabung' => $a->peran_gabung,
            'status_klaim' => $a->statusKlaim ? $a->statusKlaim->nama : null,
        ]);

        return response()->json([
            'id' => $group->id,
            'potensi_pending' => $group->potensiPending ? $group->potensiPending->nama : null,
            'strategi_gabung' => $group->potensiPending ? $group->potensiPending->strategi_gabung : null,
            'kunjungan_utama_id' => $group->kunjungan_utama_id,
            'anggota' => $anggotaFormatted,
        ], 201);
    }

    /**
     * Get details of a bill merging group.
     */
    public function show(int $id): JsonResponse
    {
        $group = KelompokTagihan::with(['potensiPending', 'dibuatOleh:id,name', 'anggota.jenisLayanan'])->find($id);

        if (! $group) {
            return response()->json([
                'message' => 'Kelompok tagihan tidak ditemukan.',
            ], 404);
        }

        $anggotaFormatted = $group->anggota->map(fn ($a) => [
            'id' => $a->id,
            'peran_gabung' => $a->peran_gabung,
        ]);

        return response()->json([
            'id' => $group->id,
            'potensi_pending' => $group->potensiPending ? $group->potensiPending->nama : null,
            'kunjungan_utama_id' => $group->kunjungan_utama_id,
            'catatan' => $group->catatan,
            'dibuat_oleh' => $group->dibuatOleh ? $group->dibuatOleh->name : null,
            'anggota' => $anggotaFormatted,
        ]);
    }

    /**
     * Update members or main visit of group.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $group = KelompokTagihan::with('potensiPending')->find($id);

        if (! $group) {
            return response()->json([
                'message' => 'Kelompok tagihan tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'kunjungan_utama_id' => ['required', 'exists:kunjungan,id'],
            'kunjungan_ids' => ['required', 'array', 'min:2'],
            'kunjungan_ids.*' => ['integer', 'distinct', 'exists:kunjungan,id'],
        ]);

        if (! in_array($validated['kunjungan_utama_id'], $validated['kunjungan_ids'])) {
            return response()->json([
                'message' => 'Kunjungan utama harus anggota kelompok.',
            ], 422);
        }

        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first() ?? StatusKlaim::firstOrCreate(
            ['kode' => 'digabung'],
            ['nama' => 'Digabung', 'warna' => 'gray', 'is_system' => true, 'is_active' => true]
        );

        $currentUser = $request->user();

        DB::transaction(function () use ($group, $validated, $statusDigabung, $currentUser) {
            $visits = Kunjungan::whereIn('id', $validated['kunjungan_ids'])->lockForUpdate()->get();

            // Validate that all visits belong to same No. RM
            $rmList = $visits->pluck('no_rm')->unique();
            if ($rmList->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'kunjungan_ids' => ['Semua kunjungan harus milik No. RM yang sama.'],
                ]);
            }

            // Validate that visits do not belong to ANOTHER group
            foreach ($visits as $v) {
                if (! is_null($v->kelompok_id) && (int) $v->kelompok_id !== (int) $group->id) {
                    throw new \Illuminate\Http\Exceptions\HttpResponseException(
                        response()->json(['message' => "Kunjungan {$v->id} sudah tergabung di kelompok lain."], 409)
                    );
                }
            }

            // Validate strategi_gabung
            if ($group->potensiPending) {
                $strategiError = $this->validateStrategiGabung($group->potensiPending->strategi_gabung, $visits, $validated['kunjungan_utama_id']);
                if ($strategiError) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'kunjungan_utama_id' => [$strategiError],
                    ]);
                }
            }

            // Remove visits no longer in group and restore their original status
            $removedVisits = Kunjungan::where('kelompok_id', $group->id)
                ->whereNotIn('id', $validated['kunjungan_ids'])
                ->lockForUpdate()
                ->get();

            foreach ($removedVisits as $rv) {
                $oldRv = [
                    'kelompok_id' => $rv->kelompok_id,
                    'peran_gabung' => $rv->peran_gabung,
                    'status_klaim_id' => $rv->status_klaim_id,
                    'potensi_pending_id' => $rv->potensi_pending_id,
                    'version' => $rv->version,
                ];

                $rv->kelompok_id = null;
                $rv->peran_gabung = null;
                $rv->status_klaim_id = $rv->status_klaim_sebelum_gabung_id;
                $rv->potensi_pending_id = $rv->potensi_pending_sebelum_gabung_id;
                $rv->status_klaim_sebelum_gabung_id = null;
                $rv->potensi_pending_sebelum_gabung_id = null;
                $rv->version = $rv->version + 1;
                $rv->save();

                AuditLog::create([
                    'user_id' => $currentUser->id,
                    'entitas' => 'kunjungan',
                    'entitas_id' => $rv->id,
                    'aksi' => 'lepas_kelompok',
                    'nilai_lama' => $oldRv,
                    'nilai_baru' => [
                        'kelompok_id' => null,
                        'peran_gabung' => null,
                        'status_klaim_id' => $rv->status_klaim_id,
                        'potensi_pending_id' => $rv->potensi_pending_id,
                        'version' => $rv->version,
                    ],
                ]);
            }

            // Add or update visits in group
            foreach ($visits as $v) {
                $isUtama = ((int) $v->id === (int) $validated['kunjungan_utama_id']);

                if ((int) $v->kelompok_id !== (int) $group->id) {
                    $v->status_klaim_sebelum_gabung_id = $v->status_klaim_id;
                    $v->potensi_pending_sebelum_gabung_id = $v->potensi_pending_id;
                }

                $oldV = [
                    'kelompok_id' => $v->kelompok_id,
                    'peran_gabung' => $v->peran_gabung,
                    'status_klaim_id' => $v->status_klaim_id,
                    'potensi_pending_id' => $v->potensi_pending_id,
                    'version' => $v->version,
                ];

                $v->kelompok_id = $group->id;
                $v->peran_gabung = $isUtama ? 'utama' : 'digabung';
                $v->potensi_pending_id = $group->potensi_pending_id;

                if (! $isUtama) {
                    $v->status_klaim_id = $statusDigabung->id;
                } else {
                    // If previously digabung and now became utama, restore original status_klaim
                    if ((int) $v->status_klaim_id === (int) $statusDigabung->id && ! is_null($v->status_klaim_sebelum_gabung_id)) {
                        $v->status_klaim_id = $v->status_klaim_sebelum_gabung_id;
                    }
                }

                $v->version = $v->version + 1;
                $v->save();

                AuditLog::create([
                    'user_id' => $currentUser->id,
                    'entitas' => 'kunjungan',
                    'entitas_id' => $v->id,
                    'aksi' => 'update_kelompok',
                    'nilai_lama' => $oldV,
                    'nilai_baru' => [
                        'kelompok_id' => $v->kelompok_id,
                        'peran_gabung' => $v->peran_gabung,
                        'status_klaim_id' => $v->status_klaim_id,
                        'potensi_pending_id' => $v->potensi_pending_id,
                        'version' => $v->version,
                    ],
                ]);
            }

            // Save old value BEFORE update for accurate audit logging
            $nilaiLama = [
                'kunjungan_utama_id' => $group->kunjungan_utama_id,
            ];

            $group->update([
                'kunjungan_utama_id' => $validated['kunjungan_utama_id'],
            ]);

            AuditLog::create([
                'user_id' => $currentUser->id,
                'entitas' => 'kelompok_tagihan',
                'entitas_id' => $group->id,
                'aksi' => 'update',
                'nilai_lama' => $nilaiLama,
                'nilai_baru' => ['kunjungan_utama_id' => $validated['kunjungan_utama_id']],
            ]);
        });

        return response()->json([
            'id' => $group->id,
            'kunjungan_utama_id' => $group->kunjungan_utama_id,
        ]);
    }

    /**
     * Dissolve group (delete group and un-merge member visits, restoring pre-merge status).
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $group = KelompokTagihan::find($id);

        if (! $group) {
            return response()->json([
                'message' => 'Kelompok tagihan tidak ditemukan.',
            ], 404);
        }

        $currentUser = $request->user();

        DB::transaction(function () use ($group, $currentUser) {
            // Restore visits belonging to this group
            $visits = Kunjungan::where('kelompok_id', $group->id)->lockForUpdate()->get();
            foreach ($visits as $v) {
                $oldV = [
                    'kelompok_id' => $v->kelompok_id,
                    'peran_gabung' => $v->peran_gabung,
                    'status_klaim_id' => $v->status_klaim_id,
                    'potensi_pending_id' => $v->potensi_pending_id,
                    'version' => $v->version,
                ];

                $v->kelompok_id = null;
                $v->peran_gabung = null;
                $v->status_klaim_id = $v->status_klaim_sebelum_gabung_id;
                $v->potensi_pending_id = $v->potensi_pending_sebelum_gabung_id;
                $v->status_klaim_sebelum_gabung_id = null;
                $v->potensi_pending_sebelum_gabung_id = null;
                $v->version = $v->version + 1;
                $v->save();

                AuditLog::create([
                    'user_id' => $currentUser->id,
                    'entitas' => 'kunjungan',
                    'entitas_id' => $v->id,
                    'aksi' => 'urai_kelompok',
                    'nilai_lama' => $oldV,
                    'nilai_baru' => [
                        'kelompok_id' => null,
                        'peran_gabung' => null,
                        'status_klaim_id' => $v->status_klaim_id,
                        'potensi_pending_id' => $v->potensi_pending_id,
                        'version' => $v->version,
                    ],
                ]);
            }

            AuditLog::create([
                'user_id' => $currentUser->id,
                'entitas' => 'kelompok_tagihan',
                'entitas_id' => $group->id,
                'aksi' => 'dissolve',
                'nilai_lama' => ['id' => $group->id],
                'nilai_baru' => null,
            ]);

            $group->delete();
        });

        return response()->json([
            'message' => 'Kelompok tagihan diurai.',
        ]);
    }

    /**
     * Validate main visit against group strategy.
     */
    protected function validateStrategiGabung(?string $strategi, $visits, int $kunjunganUtamaId): ?string
    {
        if (empty($strategi) || $visits->isEmpty()) {
            return null;
        }

        if ($strategi === 'first') {
            $earliest = $visits->sortBy('tgl_registrasi')->first();
            $selected = $visits->firstWhere('id', $kunjunganUtamaId);
            if ($earliest && $selected && $selected->tgl_registrasi->gt($earliest->tgl_registrasi)) {
                return "Sesuai strategi 'first', kunjungan utama harus merupakan kunjungan paling awal (ID: {$earliest->id}).";
            }
        } elseif ($strategi === 'latest_tindakan') {
            $latest = $visits->sortByDesc('tgl_registrasi')->first();
            $selected = $visits->firstWhere('id', $kunjunganUtamaId);
            if ($latest && $selected && $selected->tgl_registrasi->lt($latest->tgl_registrasi)) {
                return "Sesuai strategi 'latest_tindakan', kunjungan utama harus merupakan kunjungan terbaru (ID: {$latest->id}).";
            }
        } elseif ($strategi === 'highest_tarif') {
            $maxTarif = $visits->max(fn ($v) => (float) ($v->tarif ?? 0));
            $selected = $visits->firstWhere('id', $kunjunganUtamaId);
            if ($maxTarif > 0 && $selected && (float) ($selected->tarif ?? 0) < $maxTarif) {
                $highestVisit = $visits->first(fn ($v) => (float) ($v->tarif ?? 0) == $maxTarif);
                return "Sesuai strategi 'highest_tarif', kunjungan utama harus memiliki tarif tertinggi (ID: {$highestVisit->id}).";
            }
        }

        return null;
    }

    /**
     * Get candidate fragmentation suggestions (Phase 2).
     */
    public function saranFragmentasi(Request $request): JsonResponse
    {
        $batasHari = (int) $request->query('batas_hari', 7);

        // Get excluded service IDs (e.g. Hemodialisa)
        $excludedLayananIds = JenisLayanan::where('exclude_fragmentasi', true)->pluck('id')->toArray();

        $query = Kunjungan::with(['jenisLayanan:id,nama'])
            ->whereNull('kelompok_id')
            ->whereNotIn('jenis_layanan_id', $excludedLayananIds);

        if ($request->filled('tanggal_dari')) {
            $query->whereDate('tgl_registrasi', '>=', $request->query('tanggal_dari'));
        }
        if ($request->filled('tanggal_sampai')) {
            $query->whereDate('tgl_registrasi', '<=', $request->query('tanggal_sampai'));
        }

        $visits = $query->orderBy('tgl_registrasi', 'asc')->get();

        // Group by no_rm
        $groupedByRm = $visits->groupBy('no_rm');
        $saranData = [];

        foreach ($groupedByRm as $noRm => $rmVisits) {
            if ($rmVisits->count() < 2) {
                continue;
            }

            // Find visit pairs with different poliklinik and date diff <= batasHari
            $count = $rmVisits->count();
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $v1 = $rmVisits[$i];
                    $v2 = $rmVisits[$j];

                    if ($v1->jenis_layanan_id === $v2->jenis_layanan_id) {
                        continue; // Same service, not fragmentation candidate
                    }

                    $d1 = Carbon::parse($v1->tgl_registrasi);
                    $d2 = Carbon::parse($v2->tgl_registrasi);
                    $diffDays = abs($d1->diffInDays($d2));

                    if ($diffDays <= $batasHari) {
                        $saranData[] = [
                            'no_rm' => $noRm,
                            'selisih_hari' => $diffDays,
                            'kunjungan' => [
                                [
                                    'id' => $v1->id,
                                    'tgl_registrasi' => $v1->tgl_registrasi->format('Y-m-d H:i'),
                                    'jenis_layanan' => $v1->jenisLayanan ? $v1->jenisLayanan->nama : null,
                                    'tarif' => $v1->tarif ? (float) $v1->tarif : null,
                                ],
                                [
                                    'id' => $v2->id,
                                    'tgl_registrasi' => $v2->tgl_registrasi->format('Y-m-d H:i'),
                                    'jenis_layanan' => $v2->jenisLayanan ? $v2->jenisLayanan->nama : null,
                                    'tarif' => $v2->tarif ? (float) $v2->tarif : null,
                                ],
                            ],
                        ];
                    }
                }
            }
        }

        return response()->json([
            'data' => $saranData,
        ]);
    }
}
