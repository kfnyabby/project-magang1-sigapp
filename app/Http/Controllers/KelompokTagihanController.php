<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\StatusKlaim;
use App\Models\SubKategori;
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
            'alasan_pemilihan_utama' => ['nullable', 'string'],
            'catatan' => ['nullable', 'string'],
        ]);

        $potensi = PotensiPending::findOrFail($validated['potensi_pending_id']);

        if (! $potensi->ada_gabung) {
            return response()->json([
                'message' => 'Kategori ini tidak menggabungkan tagihan.',
                'errors' => [
                    'potensi_pending_id' => ['Kategori ini tidak menggabungkan tagihan.'],
                ],
            ], 422);
        }

        if (! in_array($validated['kunjungan_utama_id'], $validated['kunjungan_ids'])) {
            return response()->json([
                'message' => 'Kunjungan utama harus anggota kelompok.',
                'errors' => [
                    'kunjungan_utama_id' => ['Kunjungan utama harus anggota kelompok.'],
                ],
            ], 422);
        }

        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();
        if (! $statusDigabung) {
            return response()->json([
                'message' => "Status 'Digabung' tidak ditemukan; jalankan migrasi/seeder.",
            ], 500);
        }

        $currentUser = $request->user();

        $group = DB::transaction(function () use ($validated, $potensi, $statusDigabung, $currentUser) {
            $visits = Kunjungan::whereIn('id', $validated['kunjungan_ids'])->lockForUpdate()->get();

            // Validasi aturan penggabungan
            $validationErrors = $this->validateGroupRules(
                $potensi,
                $visits,
                (int) $validated['kunjungan_utama_id'],
                $validated['alasan_pemilihan_utama'] ?? null
            );

            if (! empty($validationErrors)) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(
                    response()->json([
                        'message' => reset($validationErrors)[0] ?? 'Data yang diberikan tidak valid.',
                        'errors' => $validationErrors,
                    ], 422)
                );
            }

            $kelompok = KelompokTagihan::create([
                'potensi_pending_id' => $potensi->id,
                'kunjungan_utama_id' => $validated['kunjungan_utama_id'],
                'alasan_pemilihan_utama' => $validated['alasan_pemilihan_utama'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
                'dibuat_oleh_id' => $currentUser->id,
            ]);

            foreach ($visits as $visit) {
                $oldValues = [
                    'kelompok_id' => $visit->kelompok_id,
                    'peran_gabung' => $visit->peran_gabung,
                    'status_klaim_id' => $visit->status_klaim_id,
                    'potensi_pending_id' => $visit->potensi_pending_id,
                    'sub_kategori_id' => $visit->sub_kategori_id,
                    'version' => $visit->version,
                ];

                $isUtama = ((int) $visit->id === (int) $validated['kunjungan_utama_id']);
                $visit->kelompok_id = $kelompok->id;
                $visit->peran_gabung = $isUtama ? 'utama' : 'digabung';
                $visit->status_klaim_sebelum_gabung_id = $visit->status_klaim_id;
                $visit->potensi_pending_sebelum_gabung_id = $visit->potensi_pending_id;
                $visit->sub_kategori_sebelum_gabung_id = $visit->sub_kategori_id;

                // Ganti kategori ke kategori kelompok
                if ((int) $visit->potensi_pending_id !== (int) $potensi->id) {
                    $visit->potensi_pending_id = $potensi->id;
                    // Sub-kategori tidak berubah kecuali kategori berubah
                    if ($visit->sub_kategori_id) {
                        $subBelongs = SubKategori::where('id', $visit->sub_kategori_id)
                            ->where('potensi_pending_id', $potensi->id)
                            ->exists();
                        if (! $subBelongs) {
                            $visit->sub_kategori_id = null;
                        }
                    }
                }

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
                        'sub_kategori_id' => $visit->sub_kategori_id,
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
                    'alasan_pemilihan_utama' => $kelompok->alasan_pemilihan_utama,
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
            'alasan_pemilihan_utama' => $group->alasan_pemilihan_utama,
            'catatan' => $group->catatan,
            'anggota' => $anggotaFormatted,
        ], 201);
    }

    /**
     * Get details of a bill merging group (enriched for all authenticated users).
     */
    public function show(int $id): JsonResponse
    {
        $group = KelompokTagihan::with([
            'potensiPending:id,nama,prioritas,strategi_gabung',
            'dibuatOleh:id,name',
            'anggota' => function ($q) {
                $q->with([
                    'jenisLayanan:id,nama',
                    'statusKlaim:id,nama',
                    'statusKlaimSebelumGabung:id,nama',
                    'potensiPendingSebelumGabung:id,nama',
                    'pic:id,name',
                ])
                ->orderBy('tgl_registrasi', 'asc')
                ->orderBy('id', 'asc');
            },
        ])->find($id);

        if (! $group) {
            return response()->json([
                'message' => 'Kelompok tagihan tidak ditemukan.',
            ], 404);
        }

        $anggota = $group->anggota;
        $earliest = $anggota->min('tgl_registrasi');
        $latest = $anggota->max('tgl_registrasi');
        $tanggalAwal = $earliest ? Carbon::parse($earliest)->format('Y-m-d') : null;
        $tanggalAkhir = $latest ? Carbon::parse($latest)->format('Y-m-d') : null;

        $strategi = $group->potensiPending ? $group->potensiPending->strategi_gabung : null;
        $penjelasanStrategi = $this->getPenjelasanStrategi($strategi);

        $anggotaFormatted = $anggota->map(fn ($a) => [
            'id' => $a->id,
            'peran_gabung' => $a->peran_gabung,
            'tgl_registrasi' => $a->tgl_registrasi ? $a->tgl_registrasi->format('Y-m-d H:i') : null,
            'no_rm' => $a->no_rm,
            'nama_pasien' => $a->nama_pasien,
            'jenis_layanan' => $a->jenisLayanan ? $a->jenisLayanan->nama : null,
            'dpjp' => $a->dpjp,
            'no_sep' => $a->no_sep,
            'sep_efektif' => $a->sep_efektif,
            'tarif' => $a->tarif !== null ? (float) $a->tarif : null,
            'status_klaim' => $a->statusKlaim ? $a->statusKlaim->nama : null,
            'status_klaim_sebelum' => $a->statusKlaimSebelumGabung ? $a->statusKlaimSebelumGabung->nama : null,
            'potensi_pending_sebelum' => $a->potensiPendingSebelumGabung ? $a->potensiPendingSebelumGabung->nama : null,
            'pic' => $a->pic ? [
                'id' => $a->pic->id,
                'name' => $a->pic->name,
            ] : null,
        ])->values();

        $auditLogs = AuditLog::with('user:id,name')
            ->where('entitas', 'kelompok_tagihan')
            ->where('entitas_id', $group->id)
            ->orderBy('id', 'desc')
            ->get();

        $riwayatFormatted = $auditLogs->map(fn ($log) => [
            'aksi' => $log->aksi,
            'user' => $log->user ? $log->user->name : null,
            'waktu' => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : null,
        ])->values();

        $kelompokData = [
            'id' => $group->id,
            'potensi_pending' => $group->potensiPending ? [
                'id' => $group->potensiPending->id,
                'nama' => $group->potensiPending->nama,
                'prioritas' => $group->potensiPending->prioritas,
            ] : null,
            'strategi_gabung' => $strategi,
            'penjelasan_strategi' => $penjelasanStrategi,
            'kunjungan_utama_id' => $group->kunjungan_utama_id,
            'alasan_pemilihan_utama' => $group->alasan_pemilihan_utama,
            'catatan' => $group->catatan,
            'dibuat_oleh' => $group->dibuatOleh ? $group->dibuatOleh->name : null,
            'created_at' => $group->created_at ? $group->created_at->format('Y-m-d H:i:s') : null,
            'updated_at' => $group->updated_at ? $group->updated_at->format('Y-m-d H:i:s') : null,
            'jumlah_anggota' => $anggota->count(),
            'tanggal_awal' => $tanggalAwal,
            'tanggal_akhir' => $tanggalAkhir,
        ];

        return response()->json([
            'kelompok' => $kelompokData,
            'id' => $group->id,
            'potensi_pending' => $group->potensiPending ? $group->potensiPending->nama : null,
            'potensi_pending_id' => $group->potensi_pending_id,
            'strategi_gabung' => $strategi,
            'penjelasan_strategi' => $penjelasanStrategi,
            'kunjungan_utama_id' => $group->kunjungan_utama_id,
            'alasan_pemilihan_utama' => $group->alasan_pemilihan_utama,
            'catatan' => $group->catatan,
            'dibuat_oleh' => $group->dibuatOleh ? $group->dibuatOleh->name : null,
            'created_at' => $group->created_at ? $group->created_at->format('Y-m-d H:i:s') : null,
            'updated_at' => $group->updated_at ? $group->updated_at->format('Y-m-d H:i:s') : null,
            'jumlah_anggota' => $anggota->count(),
            'tanggal_awal' => $tanggalAwal,
            'tanggal_akhir' => $tanggalAkhir,
            'anggota' => $anggotaFormatted,
            'riwayat' => $riwayatFormatted,
        ]);
    }

    /**
     * Get human-readable Indonesian explanation for group merge strategy.
     */
    protected function getPenjelasanStrategi(?string $strategi): ?string
    {
        if (! $strategi) {
            return null;
        }

        return config("sigapp.penjelasan_strategi.{$strategi}")
            ?? 'Strategi penggabungan tagihan untuk kategori ini.';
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
            'alasan_pemilihan_utama' => ['nullable', 'string'],
            'catatan' => ['nullable', 'string'],
        ]);

        if (! in_array($validated['kunjungan_utama_id'], $validated['kunjungan_ids'])) {
            return response()->json([
                'message' => 'Kunjungan utama harus anggota kelompok.',
                'errors' => [
                    'kunjungan_utama_id' => ['Kunjungan utama harus anggota kelompok.'],
                ],
            ], 422);
        }

        $statusDigabung = StatusKlaim::where('kode', 'digabung')->first();
        if (! $statusDigabung) {
            return response()->json([
                'message' => "Status 'Digabung' tidak ditemukan; jalankan migrasi/seeder.",
            ], 500);
        }

        $alasanEfektif = array_key_exists('alasan_pemilihan_utama', $validated)
            ? $validated['alasan_pemilihan_utama']
            : $group->alasan_pemilihan_utama;

        $currentUser = $request->user();

        DB::transaction(function () use ($group, $validated, $alasanEfektif, $statusDigabung, $currentUser) {
            $visits = Kunjungan::whereIn('id', $validated['kunjungan_ids'])->lockForUpdate()->get();

            // Validasi aturan kelompok tagihan
            $validationErrors = $this->validateGroupRules(
                $group->potensiPending,
                $visits,
                (int) $validated['kunjungan_utama_id'],
                $alasanEfektif,
                (int) $group->id
            );

            if (! empty($validationErrors)) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(
                    response()->json([
                        'message' => reset($validationErrors)[0] ?? 'Data yang diberikan tidak valid.',
                        'errors' => $validationErrors,
                    ], 422)
                );
            }

            // Kunjungan yang dilepas dari kelompok dipulihkan ke kategori, sub-kategori, dan status klaim sebelumnya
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
                    'sub_kategori_id' => $rv->sub_kategori_id,
                    'version' => $rv->version,
                ];

                $wasDigabung = ($rv->peran_gabung === 'digabung');

                $rv->kelompok_id = null;
                $rv->peran_gabung = null;

                // status_klaim_id dipulihkan HANYA untuk anggota berperan 'digabung';
                // kunjungan 'utama' mempertahankan status_klaim_id saat ini
                if ($wasDigabung && ! is_null($rv->status_klaim_sebelum_gabung_id)) {
                    $rv->status_klaim_id = $rv->status_klaim_sebelum_gabung_id;
                }

                // potensi_pending_id dan sub_kategori_id dipulihkan hanya bila nilainya masih sama dengan kategori kelompok
                if ((int) $rv->potensi_pending_id === (int) $group->potensi_pending_id) {
                    $rv->potensi_pending_id = $rv->potensi_pending_sebelum_gabung_id;
                    $rv->sub_kategori_id = $rv->sub_kategori_sebelum_gabung_id;
                }

                $rv->status_klaim_sebelum_gabung_id = null;
                $rv->potensi_pending_sebelum_gabung_id = null;
                $rv->sub_kategori_sebelum_gabung_id = null;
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
                        'sub_kategori_id' => $rv->sub_kategori_id,
                        'version' => $rv->version,
                    ],
                ]);
            }

            // Perbarui anggota kelompok yang aktif
            foreach ($visits as $v) {
                $isUtama = ((int) $v->id === (int) $validated['kunjungan_utama_id']);

                if ((int) $v->kelompok_id !== (int) $group->id) {
                    $v->status_klaim_sebelum_gabung_id = $v->status_klaim_id;
                    $v->potensi_pending_sebelum_gabung_id = $v->potensi_pending_id;
                    $v->sub_kategori_sebelum_gabung_id = $v->sub_kategori_id;
                }

                $oldV = [
                    'kelompok_id' => $v->kelompok_id,
                    'peran_gabung' => $v->peran_gabung,
                    'status_klaim_id' => $v->status_klaim_id,
                    'potensi_pending_id' => $v->potensi_pending_id,
                    'sub_kategori_id' => $v->sub_kategori_id,
                    'version' => $v->version,
                ];

                $v->kelompok_id = $group->id;
                $v->peran_gabung = $isUtama ? 'utama' : 'digabung';
                if ((int) $v->potensi_pending_id !== (int) $group->potensi_pending_id) {
                    $v->potensi_pending_id = $group->potensi_pending_id;
                    if ($v->sub_kategori_id) {
                        $subBelongs = SubKategori::where('id', $v->sub_kategori_id)
                            ->where('potensi_pending_id', $group->potensi_pending_id)
                            ->exists();
                        if (! $subBelongs) {
                            $v->sub_kategori_id = null;
                        }
                    }
                }

                if (! $isUtama) {
                    if ($v->peran_gabung === 'utama') {
                        $v->status_klaim_sebelum_gabung_id = $v->status_klaim_id;
                    }
                    $v->status_klaim_id = $statusDigabung->id;
                } else {
                    // Jika sebelumnya digabung dan sekarang jadi utama, pulihkan status klaim awal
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
                        'sub_kategori_id' => $v->sub_kategori_id,
                        'version' => $v->version,
                    ],
                ]);
            }

            // Simpan old value SEBELUM update untuk audit log
            $nilaiLama = [
                'kunjungan_utama_id' => $group->kunjungan_utama_id,
                'alasan_pemilihan_utama' => $group->alasan_pemilihan_utama,
                'catatan' => $group->catatan,
            ];

            $updateGroup = [
                'kunjungan_utama_id' => $validated['kunjungan_utama_id'],
                'alasan_pemilihan_utama' => $alasanEfektif,
            ];
            if (array_key_exists('catatan', $validated)) {
                $updateGroup['catatan'] = $validated['catatan'];
            }

            $group->update($updateGroup);

            AuditLog::create([
                'user_id' => $currentUser->id,
                'entitas' => 'kelompok_tagihan',
                'entitas_id' => $group->id,
                'aksi' => 'update',
                'nilai_lama' => $nilaiLama,
                'nilai_baru' => [
                    'kunjungan_utama_id' => $group->kunjungan_utama_id,
                    'alasan_pemilihan_utama' => $group->alasan_pemilihan_utama,
                    'catatan' => $group->catatan,
                ],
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
    public function destroy(Request $request, int $id, \App\Services\KelompokTagihanService $kelompokService): JsonResponse
    {
        $group = KelompokTagihan::find($id);

        if (! $group) {
            return response()->json([
                'message' => 'Kelompok tagihan tidak ditemukan.',
            ], 404);
        }

        $currentUser = $request->user();

        DB::transaction(function () use ($group, $currentUser, $kelompokService) {
            $kelompokService->dissolve($group, $currentUser);
        });

        return response()->json([
            'message' => 'Kelompok tagihan diurai.',
        ]);
    }

    /**
     * Validate group rules according to PRD v2.
     *
     * @return array array of validation errors, empty if valid
     */
    protected function validateGroupRules(
        PotensiPending $potensi,
        $visits,
        int $kunjunganUtamaId,
        ?string $alasanPemilihanUtama,
        ?int $currentGroupId = null
    ): array {
        $errors = [];

        // 1. Semua kunjungan No. RM sama
        $rmList = $visits->pluck('no_rm')->unique();
        if ($rmList->count() > 1) {
            $errors['kunjungan_ids'] = ['Semua kunjungan harus milik No. RM yang sama.'];

            return $errors;
        }

        // 2. Kunjungan tidak boleh sudah tergabung di kelompok lain
        foreach ($visits as $v) {
            if (! is_null($v->kelompok_id) && (int) $v->kelompok_id !== (int) $currentGroupId) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(
                    response()->json(['message' => "Kunjungan {$v->id} sudah tergabung di kelompok lain."], 409)
                );
            }
        }

        // 3. Tidak boleh ada kunjungan dengan sep_efektif rawat_inap
        foreach ($visits as $v) {
            if ($v->sep_efektif === 'rawat_inap') {
                $errors['kunjungan_ids'] = ["Kunjungan {$v->id} berstatus SEP rawat inap dan tidak dapat digabung."];

                return $errors;
            }
        }

        // 4. Tidak boleh ada dua kunjungan dengan no_sep valid yang sama (sudah satu tagihan)
        $validSepsSeen = [];
        foreach ($visits as $v) {
            if ($v->sep_efektif === 'valid' && ! empty($v->no_sep)) {
                if (isset($validSepsSeen[$v->no_sep])) {
                    $vFirst = $validSepsSeen[$v->no_sep];
                    $errors['kunjungan_ids'] = ["Kunjungan {$vFirst->id} dan {$v->id} memiliki nomor SEP yang sama ({$v->no_sep}) dan sudah menjadi satu tagihan."];

                    return $errors;
                }
                $validSepsSeen[$v->no_sep] = $v;
            }
        }

        // 5. Konflik prioritas: jika kunjungan sudah berkategori yang prioritasnya lebih tinggi (angka lebih kecil), tolak
        $visits->loadMissing('potensiPending');
        foreach ($visits as $v) {
            if ($v->potensiPending) {
                if ($v->potensiPending->prioritas < $potensi->prioritas) {
                    $errors['potensi_pending_id'] = ["Kunjungan {$v->id} berkategori {$v->potensiPending->nama} (prioritas lebih tinggi). Lengkapi dan ajukan sendiri."];

                    return $errors;
                }
            }
        }

        // 6. Validasi strategi gabung
        $selected = $visits->firstWhere('id', $kunjunganUtamaId);
        if (! $selected) {
            $errors['kunjungan_utama_id'] = ['Kunjungan utama harus anggota kelompok.'];

            return $errors;
        }

        $strategi = $potensi->strategi_gabung;

        if ($strategi === 'first_or_highest_tarif') {
            $earliest = $visits->sortBy('tgl_registrasi')->first();
            $isEarliest = ((int) $kunjunganUtamaId === (int) $earliest->id)
                || ($selected->tgl_registrasi && $earliest->tgl_registrasi && $selected->tgl_registrasi->equalTo($earliest->tgl_registrasi));

            if (! $isEarliest) {
                if (empty($alasanPemilihanUtama) || strlen(trim($alasanPemilihanUtama)) < 5) {
                    $errors['alasan_pemilihan_utama'] = ['Wajib diisi bila kunjungan utama bukan kunjungan pertama.'];

                    return $errors;
                }
            }

            $allHaveTarif = $visits->every(fn ($v) => $v->tarif !== null);
            if ($allHaveTarif) {
                $maxTarif = $visits->max(fn ($v) => (float) $v->tarif);
                $selectedTarif = (float) $selected->tarif;
                $isHighestTarif = ($selectedTarif >= $maxTarif);
                if (! $isEarliest && ! $isHighestTarif) {
                    $errors['kunjungan_utama_id'] = ['Kunjungan utama bukan kunjungan pertama dan bukan yang bertarif tertinggi.'];

                    return $errors;
                }
            }
        } elseif ($strategi === 'highest_tarif') {
            if (empty($alasanPemilihanUtama) || strlen(trim($alasanPemilihanUtama)) < 5) {
                $errors['alasan_pemilihan_utama'] = ['Alasan pemilihan kunjungan utama wajib diisi (minimal 5 karakter).'];
            }

            $allHaveTarif = $visits->every(fn ($v) => $v->tarif !== null);
            if ($allHaveTarif) {
                $maxTarif = $visits->max(fn ($v) => (float) $v->tarif);
                $selectedTarif = (float) $selected->tarif;
                if ($selectedTarif < $maxTarif) {
                    $errors['kunjungan_utama_id'] = ['Kunjungan utama harus kunjungan dengan tarif tertinggi.'];
                }
            }
        } elseif ($strategi === 'latest_tindakan') {
            $latest = $visits->sortByDesc('tgl_registrasi')->first();
            $isLatest = ((int) $kunjunganUtamaId === (int) $latest->id)
                || ($selected->tgl_registrasi && $latest->tgl_registrasi && $selected->tgl_registrasi->equalTo($latest->tgl_registrasi));

            if (! $isLatest) {
                $errors['kunjungan_utama_id'] = ['Kunjungan utama harus merupakan kunjungan paling akhir.'];

                return $errors;
            }
        }

        return $errors;
    }

    /**
     * Get candidate fragmentation suggestions according to PRD v2.
     */
    public function saranFragmentasi(Request $request): JsonResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'tanggal_dari' => ['required', 'date_format:Y-m-d'],
            'tanggal_sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal_dari'],
        ], [
            'tanggal_dari.required' => 'Rentang tanggal wajib diisi.',
            'tanggal_sampai.required' => 'Rentang tanggal wajib diisi.',
            'tanggal_dari.date_format' => 'Format tanggal dari harus YYYY-MM-DD.',
            'tanggal_sampai.date_format' => 'Format tanggal sampai harus YYYY-MM-DD.',
            'tanggal_sampai.after_or_equal' => 'Tanggal sampai harus sama atau setelah tanggal dari.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $dari = Carbon::parse($request->query('tanggal_dari'));
        $sampai = Carbon::parse($request->query('tanggal_sampai'));
        $maxHari = (int) config('sigapp.fragmentasi_max_hari', 92);

        if ($dari->diffInDays($sampai) > $maxHari) {
            return response()->json([
                'message' => "Rentang tanggal maksimal {$maxHari} hari.",
                'errors' => [
                    'tanggal_sampai' => ["Rentang tanggal maksimal {$maxHari} hari."],
                ],
            ], 422);
        }

        $mode = $request->query('mode', 'semua');
        $batasHari = (int) $request->query('batas_hari', config('sigapp.fragmentasi_batas_hari', 7));
        $minKunjungan = (int) $request->query('min_kunjungan', config('sigapp.fragmentasi_min_kunjungan', 3));
        $bulanMode = config('sigapp.fragmentasi_bulan_mode', 'kalender');

        // Perluas batas query agar klaster di perbatasan terambil
        $queryStart = $dari->copy()->startOfDay()->subDays($batasHari);
        $queryEnd = $sampai->copy()->endOfDay()->addDays($batasHari);

        if ($bulanMode === 'kalender') {
            $monthStart = $dari->copy()->startOfMonth()->startOfDay();
            $monthEnd = $sampai->copy()->endOfMonth()->endOfDay();
            if ($monthStart->lt($queryStart)) {
                $queryStart = $monthStart;
            }
            if ($monthEnd->gt($queryEnd)) {
                $queryEnd = $monthEnd;
            }
        } else {
            $r30Start = $dari->copy()->subDays(30)->startOfDay();
            $r30End = $sampai->copy()->addDays(30)->endOfDay();
            if ($r30Start->lt($queryStart)) {
                $queryStart = $r30Start;
            }
            if ($r30End->gt($queryEnd)) {
                $queryEnd = $r30End;
            }
        }

        $dikecualikan = [
            'jenis_layanan' => 0,
            'sep_sama' => 0,
            'rawat_inap' => 0,
            'batal' => 0,
            'sudah_tergabung' => 0,
        ];

        $eligibleVisitsByRm = [];

        Kunjungan::with('jenisLayanan:id,nama,exclude_fragmentasi')
            ->select([
                'id',
                'tgl_registrasi',
                'no_rm',
                'nama_pasien',
                'jenis_layanan_id',
                'no_sep',
                'sep_jenis',
                'sep_override_status',
                'kelompok_id',
                'tarif',
            ])
            ->where('tgl_registrasi', '>=', $queryStart)
            ->where('tgl_registrasi', '<=', $queryEnd)
            ->orderBy('tgl_registrasi', 'asc')
            ->orderBy('id', 'asc')
            ->chunk(500, function ($chunk) use (&$eligibleVisitsByRm, &$dikecualikan) {
                foreach ($chunk as $v) {
                    if ($v->jenisLayanan && $v->jenisLayanan->exclude_fragmentasi) {
                        $dikecualikan['jenis_layanan']++;
                        continue;
                    }
                    if ($v->sep_efektif === 'rawat_inap') {
                        $dikecualikan['rawat_inap']++;
                        continue;
                    }
                    if ($v->sep_efektif === 'batal') {
                        $dikecualikan['batal']++;
                        continue;
                    }
                    if (! is_null($v->kelompok_id)) {
                        $dikecualikan['sudah_tergabung']++;
                        continue;
                    }
                    $eligibleVisitsByRm[$v->no_rm][] = $v;
                }
            });

        // Gabungkan kunjungan dengan no_sep valid yang sama menjadi satu unit
        $unitsByRm = [];
        foreach ($eligibleVisitsByRm as $noRm => $visitsList) {
            $units = [];
            $seenValidSeps = [];

            foreach ($visitsList as $v) {
                $isValidSep = ($v->sep_efektif === 'valid' && ! empty($v->no_sep));
                if ($isValidSep) {
                    if (isset($seenValidSeps[$v->no_sep])) {
                        $dikecualikan['sep_sama']++;
                        continue;
                    }
                    $seenValidSeps[$v->no_sep] = true;
                }
                $units[] = $v;
            }
            $unitsByRm[$noRm] = $units;
        }

        // Ambil sub-kategori untuk saran di bawah Fragmentasi berdasarkan kode
        $fragmentasi = PotensiPending::where('kode', 'fragmentasi')->first()
            ?? PotensiPending::where('nama', 'Fragmentasi')->first();

        $subJarak = SubKategori::where('kode', 'fragmentasi_jarak')->first();
        if (! $subJarak && $fragmentasi) {
            $subJarak = SubKategori::where('potensi_pending_id', $fragmentasi->id)
                ->where('is_active', true)
                ->where('nama', 'like', '%Jarak%')
                ->first();
        }

        $subFrekuensi = SubKategori::where('kode', 'fragmentasi_akut')->first();
        if (! $subFrekuensi && $fragmentasi) {
            $subFrekuensi = SubKategori::where('potensi_pending_id', $fragmentasi->id)
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->where('nama', 'like', '%akut%')
                        ->orWhere('nama', 'like', '%sebulan%');
                })
                ->first();
        }

        $saranResult = [];

        // MODE 1: Jarak kunjungan <= batas_hari
        if ($mode === 'jarak' || $mode === 'semua') {
            foreach ($unitsByRm as $noRm => $units) {
                if (count($units) < 2) {
                    continue;
                }

                $currentCluster = [$units[0]];

                for ($i = 1; $i < count($units); $i++) {
                    $prevUnit = $units[$i - 1];
                    $currUnit = $units[$i];

                    $dPrev = Carbon::parse($prevUnit->tgl_registrasi)->startOfDay();
                    $dCurr = Carbon::parse($currUnit->tgl_registrasi)->startOfDay();
                    $diffDays = $dPrev->diffInDays($dCurr);

                    if ($diffDays <= $batasHari) {
                        $currentCluster[] = $currUnit;
                    } else {
                        $this->evaluateAndPushJarakCluster($currentCluster, $dari, $sampai, $subJarak, $batasHari, $saranResult);
                        $currentCluster = [$currUnit];
                    }
                }
                if (! empty($currentCluster)) {
                    $this->evaluateAndPushJarakCluster($currentCluster, $dari, $sampai, $subJarak, $batasHari, $saranResult);
                }
            }
        }

        // MODE 2: Frekuensi (akut): kunjungan ke-3 dalam sebulan
        if ($mode === 'frekuensi' || $mode === 'semua') {
            foreach ($unitsByRm as $noRm => $units) {
                if (count($units) < $minKunjungan) {
                    continue;
                }

                if ($bulanMode === 'kalender') {
                    $unitsByMonth = [];
                    foreach ($units as $u) {
                        $ym = Carbon::parse($u->tgl_registrasi)->format('Y-m');
                        $unitsByMonth[$ym][] = $u;
                    }

                    foreach ($unitsByMonth as $ym => $monthUnits) {
                        if (count($monthUnits) >= $minKunjungan) {
                            $inRange = collect($monthUnits)->contains(function ($k) use ($dari, $sampai) {
                                $t = Carbon::parse($k->tgl_registrasi);

                                return $t->gte($dari->copy()->startOfDay()) && $t->lte($sampai->copy()->endOfDay());
                            });

                            if ($inRange) {
                                $kunjunganFormatted = collect($monthUnits)->map(fn ($k) => [
                                    'id' => $k->id,
                                    'tgl_registrasi' => Carbon::parse($k->tgl_registrasi)->format('Y-m-d H:i'),
                                    'jenis_layanan' => $k->jenisLayanan ? $k->jenisLayanan->nama : null,
                                    'no_sep' => $k->no_sep,
                                    'tarif' => $k->tarif !== null ? (float) $k->tarif : null,
                                ])->values()->toArray();

                                $kunjunganKe3Dst = collect($monthUnits)->slice(2)->pluck('id')->values()->toArray();

                                $saranResult[] = [
                                    'no_rm' => $monthUnits[0]->no_rm,
                                    'nama_pasien' => $monthUnits[0]->nama_pasien,
                                    'jenis' => 'frekuensi_bulanan',
                                    'sub_kategori_saran' => $subFrekuensi ? ['id' => $subFrekuensi->id, 'nama' => $subFrekuensi->nama] : null,
                                    'kunjungan_ke_3_dst' => $kunjunganKe3Dst,
                                    'kunjungan' => $kunjunganFormatted,
                                ];
                            }
                        }
                    }
                } else {
                    // rolling_30 mode
                    $count = count($units);
                    $processedIndices = [];

                    for ($i = 0; $i < $count; $i++) {
                        if (isset($processedIndices[$i])) {
                            continue;
                        }

                        $windowUnits = [$units[$i]];
                        $startTgl = Carbon::parse($units[$i]->tgl_registrasi);

                        for ($j = $i + 1; $j < $count; $j++) {
                            $currTgl = Carbon::parse($units[$j]->tgl_registrasi);
                            if ($startTgl->diffInDays($currTgl) <= 30) {
                                $windowUnits[] = $units[$j];
                            }
                        }

                        if (count($windowUnits) >= $minKunjungan) {
                            $inRange = collect($windowUnits)->contains(function ($k) use ($dari, $sampai) {
                                $t = Carbon::parse($k->tgl_registrasi);

                                return $t->gte($dari->copy()->startOfDay()) && $t->lte($sampai->copy()->endOfDay());
                            });

                            if ($inRange) {
                                $kunjunganFormatted = collect($windowUnits)->map(fn ($k) => [
                                    'id' => $k->id,
                                    'tgl_registrasi' => Carbon::parse($k->tgl_registrasi)->format('Y-m-d H:i'),
                                    'jenis_layanan' => $k->jenisLayanan ? $k->jenisLayanan->nama : null,
                                    'no_sep' => $k->no_sep,
                                    'tarif' => $k->tarif !== null ? (float) $k->tarif : null,
                                ])->values()->toArray();

                                $kunjunganKe3Dst = collect($windowUnits)->slice(2)->pluck('id')->values()->toArray();

                                $saranResult[] = [
                                    'no_rm' => $windowUnits[0]->no_rm,
                                    'nama_pasien' => $windowUnits[0]->nama_pasien,
                                    'jenis' => 'frekuensi_bulanan',
                                    'sub_kategori_saran' => $subFrekuensi ? ['id' => $subFrekuensi->id, 'nama' => $subFrekuensi->nama] : null,
                                    'kunjungan_ke_3_dst' => $kunjunganKe3Dst,
                                    'kunjungan' => $kunjunganFormatted,
                                ];

                                for ($k = $i; $k < $i + count($windowUnits); $k++) {
                                    $processedIndices[$k] = true;
                                }
                            }
                        }
                    }
                }
            }
        }

        return response()->json([
            'data' => $saranResult,
            'dikecualikan' => $dikecualikan,
        ], 200);
    }

    /**
     * Helper to evaluate consecutive distance cluster.
     */
    protected function evaluateAndPushJarakCluster(
        array $cluster,
        Carbon $dari,
        Carbon $sampai,
        ?SubKategori $subJarak,
        int $batasHari,
        array &$saranResult
    ): void {
        if (count($cluster) < 2) {
            return;
        }

        // Harus berisi >= 2 jenis_layanan berbeda
        $layananIds = collect($cluster)->pluck('jenis_layanan_id')->unique();
        if ($layananIds->count() < 2) {
            return;
        }

        // Harus ada minimal satu kunjungan yang berada dalam jendela tanggal pencarian pengguna
        $hasVisitInRange = collect($cluster)->contains(function ($k) use ($dari, $sampai) {
            $t = Carbon::parse($k->tgl_registrasi);

            return $t->gte($dari->copy()->startOfDay()) && $t->lte($sampai->copy()->endOfDay());
        });

        if (! $hasVisitInRange) {
            return;
        }

        $kunjunganFormatted = collect($cluster)->map(fn ($k) => [
            'id' => $k->id,
            'tgl_registrasi' => Carbon::parse($k->tgl_registrasi)->format('Y-m-d H:i'),
            'jenis_layanan' => $k->jenisLayanan ? $k->jenisLayanan->nama : null,
            'no_sep' => $k->no_sep,
            'tarif' => $k->tarif !== null ? (float) $k->tarif : null,
        ])->values()->toArray();

        $saranResult[] = [
            'no_rm' => $cluster[0]->no_rm,
            'nama_pasien' => $cluster[0]->nama_pasien,
            'jenis' => "jarak_{$batasHari}_hari",
            'sub_kategori_saran' => $subJarak ? ['id' => $subJarak->id, 'nama' => $subJarak->nama] : null,
            'kunjungan' => $kunjunganFormatted,
        ];
    }
}
