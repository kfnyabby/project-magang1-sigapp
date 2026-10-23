<?php

namespace App\Http\Controllers;

use App\Http\Resources\KunjunganResource;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\PotensiPending;
use App\Models\SubKategori;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class KunjunganController extends Controller
{
    /**
     * Get paginated and filtered list of Kunjungan.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Kunjungan::with([
            'jenisLayanan:id,nama,exclude_fragmentasi',
            'potensiPending:id,nama',
            'subKategori:id,nama',
            'statusKendala:id,nama',
            'statusKlaim:id,nama',
            'pic:id,name,no_whatsapp',
            'sepOverrideOleh:id,name',
        ])
            ->withCount(['pemberitahuanRencana as pemberitahuan_baru_count' => function ($q) {
                $q->where('status', 'baru');
            }])
            ->withSepBersamaCount()
            ->filter($request);

        $perPage = (int) $request->query('per_page', 50);
        $perPage = max(1, min(100, $perPage));
        $paginator = $query->orderBy('tgl_registrasi', 'desc')->paginate($perPage);

        return response()->json([
            'data' => KunjunganResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Get detail of single Kunjungan.
     */
    public function show(int $id): JsonResponse
    {
        $k = Kunjungan::with([
            'jenisLayanan:id,nama,exclude_fragmentasi',
            'potensiPending:id,nama',
            'subKategori:id,nama',
            'statusKendala:id,nama',
            'statusKlaim:id,nama',
            'pic:id,name,no_whatsapp',
            'sepOverrideOleh:id,name',
            'kelompokTagihan.potensiPending:id,nama,strategi_gabung',
            'kelompokTagihan.anggota',
        ])
            ->withCount(['pemberitahuanRencana as pemberitahuan_baru_count' => function ($q) {
                $q->where('status', 'baru');
            }])
            ->withSepBersamaCount()
            ->find($id);

        if (! $k) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        return response()->json(new KunjunganResource($k));
    }

    /**
     * Update manual columns of Kunjungan with Optimistic Locking.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $kunjungan = Kunjungan::find($id);

        if (! $kunjungan) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        if ($kunjungan->peran_gabung === 'digabung') {
            $errors = [];
            if ($request->has('status_klaim_id') && (int) $request->input('status_klaim_id') !== (int) $kunjungan->status_klaim_id) {
                $errors['status_klaim_id'] = ['Kunjungan sudah digabung. Ubah melalui kelompok tagihan.'];
            }
            if ($request->has('potensi_pending_id') && (int) $request->input('potensi_pending_id') !== (int) $kunjungan->potensi_pending_id) {
                $errors['potensi_pending_id'] = ['Kunjungan sudah digabung. Ubah melalui kelompok tagihan.'];
            }
            if ($request->has('sub_kategori_id') && (int) $request->input('sub_kategori_id') !== (int) $kunjungan->sub_kategori_id) {
                $errors['sub_kategori_id'] = ['Kunjungan sudah digabung. Ubah melalui kelompok tagihan.'];
            }
            if (! empty($errors)) {
                return response()->json([
                    'message' => reset($errors)[0] ?? 'Data yang diberikan tidak valid.',
                    'errors' => $errors,
                ], 422);
            }
        }

        if ($kunjungan->peran_gabung === 'utama' && ! empty($kunjungan->kelompok_id)) {
            $kelompok = \App\Models\KelompokTagihan::find($kunjungan->kelompok_id);
            $kelompokKategoriId = $kelompok ? (int) $kelompok->potensi_pending_id : (int) $kunjungan->potensi_pending_id;

            $errorsUtama = [];
            if ($request->has('potensi_pending_id') && $request->input('potensi_pending_id') !== null && (int) $request->input('potensi_pending_id') !== $kelompokKategoriId) {
                $errorsUtama['potensi_pending_id'] = ['Kunjungan utama tidak boleh mengubah kategori yang berbeda dari kelompok tagihan.'];
            }
            if ($request->has('sub_kategori_id') && $request->input('sub_kategori_id') !== null) {
                $sub = SubKategori::find((int) $request->input('sub_kategori_id'));
                if (! $sub || (int) $sub->potensi_pending_id !== $kelompokKategoriId) {
                    $errorsUtama['sub_kategori_id'] = ['Sub-kategori bukan milik kategori kelompok tagihan.'];
                }
            }
            if (! empty($errorsUtama)) {
                return response()->json([
                    'message' => reset($errorsUtama)[0] ?? 'Data yang diberikan tidak valid.',
                    'errors' => $errorsUtama,
                ], 422);
            }
        }

        $rules = [
            'kendala' => ['nullable', 'string'],
            'tindak_lanjut' => ['nullable', 'string'],
            'sub_kategori_id' => ['nullable', 'integer'],
            'pic_id' => ['nullable', 'exists:users,id'],
            'tarif' => ['nullable', 'numeric', 'min:0'],
            'tanggal_rencana' => ['nullable', 'date_format:Y-m-d'],
            'version' => ['required', 'integer'],
        ];

        if ($request->has('potensi_pending_id')) {
            if ($request->input('potensi_pending_id') !== null && (int) $request->input('potensi_pending_id') === (int) $kunjungan->potensi_pending_id) {
                $rules['potensi_pending_id'] = ['nullable', Rule::exists('potensi_pending', 'id')];
            } else {
                $rules['potensi_pending_id'] = ['nullable', Rule::exists('potensi_pending', 'id')->where('is_active', true)];
            }
        }

        if ($request->has('status_kendala_id')) {
            if ($request->input('status_kendala_id') !== null && (int) $request->input('status_kendala_id') === (int) $kunjungan->status_kendala_id) {
                $rules['status_kendala_id'] = ['nullable', Rule::exists('status_kendala', 'id')];
            } else {
                $rules['status_kendala_id'] = ['nullable', Rule::exists('status_kendala', 'id')->where('is_active', true)];
            }
        }

        if ($request->has('status_klaim_id')) {
            if ($request->input('status_klaim_id') !== null && (int) $request->input('status_klaim_id') === (int) $kunjungan->status_klaim_id) {
                $rules['status_klaim_id'] = ['nullable', Rule::exists('status_klaim', 'id')];
            } else {
                $rules['status_klaim_id'] = ['nullable', Rule::exists('status_klaim', 'id')->where('is_active', true)];
            }
        }

        $messages = [
            'status_klaim_id.exists' => 'Status klaim tidak valid atau nonaktif.',
            'potensi_pending_id.exists' => 'Potensi pending tidak valid atau nonaktif.',
            'status_kendala_id.exists' => 'Status kendala tidak valid atau nonaktif.',
            'tanggal_rencana.date_format' => 'Format tanggal rencana harus Y-m-d.',
        ];

        $validated = $request->validate($rules, $messages);

        // Validasi sub-kategori: harus aktif (kecuali nilai sama dengan yang tersimpan) dan milik potensi_pending_id yang berlaku
        $effectivePotensiId = $request->has('potensi_pending_id')
            ? $request->input('potensi_pending_id')
            : $kunjungan->potensi_pending_id;

        $effectivePotensi = $effectivePotensiId ? PotensiPending::find($effectivePotensiId) : null;
        $butuhTanggalRencana = $effectivePotensi && (bool) $effectivePotensi->butuh_tanggal_rencana;

        if ($request->has('tanggal_rencana') && $request->input('tanggal_rencana') !== null) {
            if (! $butuhTanggalRencana) {
                return response()->json([
                    'message' => 'Kategori ini tidak memakai tanggal rencana',
                    'errors' => [
                        'tanggal_rencana' => ['Kategori ini tidak memakai tanggal rencana'],
                    ],
                ], 422);
            }

            $tglRegistrasi = $kunjungan->tgl_registrasi ? $kunjungan->tgl_registrasi->format('Y-m-d') : null;
            if ($tglRegistrasi && $request->input('tanggal_rencana') < $tglRegistrasi) {
                return response()->json([
                    'message' => 'Tanggal rencana tidak boleh sebelum tanggal registrasi.',
                    'errors' => [
                        'tanggal_rencana' => ['Tanggal rencana tidak boleh sebelum tanggal registrasi.'],
                    ],
                ], 422);
            }
        }

        if ($request->has('sub_kategori_id') && $request->input('sub_kategori_id') !== null) {
            $subId = (int) $request->input('sub_kategori_id');
            $isSameAsCurrent = ($subId === (int) $kunjungan->sub_kategori_id);
            $sub = SubKategori::find($subId);

            $isSubActive = $sub && ($sub->is_active || $isSameAsCurrent);
            $subBelongsToCategory = $sub && $effectivePotensiId && ((int) $sub->potensi_pending_id === (int) $effectivePotensiId);

            if (! $sub || ! $subBelongsToCategory) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => [
                        'sub_kategori_id' => ['Sub-kategori bukan milik kategori yang dipilih.'],
                    ],
                ], 422);
            }

            if (! $isSubActive) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => [
                        'sub_kategori_id' => ['Sub-kategori tidak valid atau nonaktif.'],
                    ],
                ], 422);
            }
        }

        $v = (int) $validated['version'];

        $oldValues = [
            'potensi_pending_id' => $kunjungan->potensi_pending_id,
            'sub_kategori_id' => $kunjungan->sub_kategori_id,
            'kendala' => $kunjungan->kendala,
            'tindak_lanjut' => $kunjungan->tindak_lanjut,
            'status_kendala_id' => $kunjungan->status_kendala_id,
            'status_klaim_id' => $kunjungan->status_klaim_id,
            'pic_id' => $kunjungan->pic_id,
            'tarif' => $kunjungan->tarif,
            'tanggal_rencana' => $kunjungan->tanggal_rencana ? \Carbon\Carbon::parse($kunjungan->tanggal_rencana)->format('Y-m-d') : null,
            'version' => $kunjungan->version,
        ];

        $updateData = [];
        if (array_key_exists('potensi_pending_id', $validated)) {
            $updateData['potensi_pending_id'] = $validated['potensi_pending_id'];
        }
        if (array_key_exists('kendala', $validated)) {
            $updateData['kendala'] = $validated['kendala'];
        }
        if (array_key_exists('tindak_lanjut', $validated)) {
            $updateData['tindak_lanjut'] = $validated['tindak_lanjut'];
        }
        if (array_key_exists('status_kendala_id', $validated)) {
            $updateData['status_kendala_id'] = $validated['status_kendala_id'];
        }
        if (array_key_exists('status_klaim_id', $validated)) {
            $updateData['status_klaim_id'] = $validated['status_klaim_id'];
        }
        if (array_key_exists('tarif', $validated)) {
            $updateData['tarif'] = $validated['tarif'];
        }

        // Jika kategori berubah dan sub_kategori_id tidak dikirim, sub_kategori dikosongkan
        $potensiChanged = $request->has('potensi_pending_id') && (int) $request->input('potensi_pending_id') !== (int) $kunjungan->potensi_pending_id;
        if ($potensiChanged && ! $request->has('sub_kategori_id')) {
            $updateData['sub_kategori_id'] = null;
        } elseif ($request->has('sub_kategori_id')) {
            $updateData['sub_kategori_id'] = $request->input('sub_kategori_id');
        }

        // Tanggal rencana: bila kategori berubah ke yang tidak memakai tanggal rencana, kosongkan
        if ($request->has('tanggal_rencana')) {
            $updateData['tanggal_rencana'] = $request->input('tanggal_rencana');
        } elseif ($potensiChanged && ! $butuhTanggalRencana) {
            $updateData['tanggal_rencana'] = null;
        }

        $updateData['pic_id'] = $validated['pic_id'] ?? $kunjungan->pic_id ?? $request->user()->id;
        $updateData['version'] = DB::raw('version + 1');
        $updateData['updated_at'] = now();

        $n = Kunjungan::where('id', $id)->where('version', $v)->update($updateData);

        if (! $n) {
            return response()->json([
                'message' => 'Data sudah diubah pengguna lain. Muat ulang sebelum menyimpan.',
            ], 409);
        }

        $kunjungan->refresh();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'kunjungan',
            'entitas_id' => $kunjungan->id,
            'aksi' => 'update',
            'nilai_lama' => $oldValues,
            'nilai_baru' => [
                'potensi_pending_id' => $kunjungan->potensi_pending_id,
                'sub_kategori_id' => $kunjungan->sub_kategori_id,
                'kendala' => $kunjungan->kendala,
                'tindak_lanjut' => $kunjungan->tindak_lanjut,
                'status_kendala_id' => $kunjungan->status_kendala_id,
                'status_klaim_id' => $kunjungan->status_klaim_id,
                'pic_id' => $kunjungan->pic_id,
                'tarif' => $kunjungan->tarif,
                'tanggal_rencana' => $kunjungan->tanggal_rencana ? \Carbon\Carbon::parse($kunjungan->tanggal_rencana)->format('Y-m-d') : null,
                'version' => $kunjungan->version,
            ],
        ]);

        // Pencocokan pemberitahuan rencana saat tanggal_rencana diisi, diubah, atau dikosongkan
        $matcher = app(\App\Services\RencanaMatcher::class);
        $jumlahBaru = $matcher->matchKunjungan($kunjungan);
        $kunjungan->pemberitahuan_baru = $jumlahBaru;

        $kunjungan->load([
            'jenisLayanan:id,nama,exclude_fragmentasi',
            'potensiPending:id,nama',
            'subKategori:id,nama',
            'statusKendala:id,nama',
            'statusKlaim:id,nama',
            'pic:id,name,no_whatsapp',
            'sepOverrideOleh:id,name',
            'kelompokTagihan.potensiPending:id,nama,strategi_gabung',
        ]);

        return response()->json(new KunjunganResource($kunjungan));
    }

    /**
     * Set SEP override (PIC / Admin PIC).
     */
    public function setSepOverride(Request $request, int $id): JsonResponse
    {
        $kunjungan = Kunjungan::find($id);

        if (! $kunjungan) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        if ($kunjungan->sep_jenis === 'valid') {
            return response()->json([
                'message' => 'Override hanya diperbolehkan untuk SEP yang tidak valid atau rawat inap.',
                'errors' => [
                    'sep_jenis' => ['Override hanya diperbolehkan untuk SEP yang tidak valid atau rawat inap.'],
                ],
            ], 422);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:rawat_inap_dikecualikan,valid_manual'],
            'alasan' => ['required', 'string', 'min:5'],
            'version' => ['required', 'integer'],
        ], [
            'status.required' => 'Status override wajib diisi.',
            'status.in' => 'Status override harus rawat_inap_dikecualikan atau valid_manual.',
            'alasan.required' => 'Alasan wajib diisi.',
            'alasan.min' => 'Alasan minimal 5 karakter.',
            'version.required' => 'Versi wajib diisi.',
        ]);

        $v = (int) $validated['version'];
        $now = now();

        $affected = Kunjungan::where('id', $id)->where('version', $v)->update([
            'sep_override_status' => $validated['status'],
            'sep_override_alasan' => $validated['alasan'],
            'sep_override_oleh' => $request->user()->id,
            'sep_override_pada' => $now,
            'version' => DB::raw('version + 1'),
            'updated_at' => $now,
        ]);

        if (! $affected) {
            return response()->json([
                'message' => 'Data sudah diubah pengguna lain. Muat ulang sebelum menyimpan.',
            ], 409);
        }

        $oldValues = [
            'sep_override_status' => $kunjungan->sep_override_status,
            'sep_override_alasan' => $kunjungan->sep_override_alasan,
            'sep_override_oleh' => $kunjungan->sep_override_oleh,
            'sep_override_pada' => $kunjungan->sep_override_pada?->toDateTimeString(),
            'version' => $kunjungan->version,
        ];

        $kunjungan->refresh();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'kunjungan',
            'entitas_id' => $kunjungan->id,
            'aksi' => 'sep_override',
            'nilai_lama' => $oldValues,
            'nilai_baru' => [
                'sep_override_status' => $kunjungan->sep_override_status,
                'sep_override_alasan' => $kunjungan->sep_override_alasan,
                'sep_override_oleh' => $kunjungan->sep_override_oleh,
                'sep_override_pada' => $kunjungan->sep_override_pada?->toDateTimeString(),
                'version' => $kunjungan->version,
            ],
        ]);

        return response()->json([
            'id' => $kunjungan->id,
            'sep_jenis' => $kunjungan->sep_jenis,
            'sep_efektif' => $kunjungan->sep_efektif,
            'sep_ditandai' => true,
            'sep_override' => [
                'status' => $kunjungan->sep_override_status,
                'alasan' => $kunjungan->sep_override_alasan,
                'oleh' => $request->user()->name,
                'pada' => $kunjungan->sep_override_pada->format('Y-m-d H:i:s'),
            ],
            'version' => $kunjungan->version,
        ], 200);
    }

    /**
     * Remove SEP override (PIC / Admin PIC).
     */
    public function removeSepOverride(Request $request, int $id): JsonResponse
    {
        $kunjungan = Kunjungan::find($id);

        if (! $kunjungan) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        $v = (int) $request->input('version', $kunjungan->version);
        $now = now();

        $affected = Kunjungan::where('id', $id)->where('version', $v)->update([
            'sep_override_status' => null,
            'sep_override_alasan' => null,
            'sep_override_oleh' => null,
            'sep_override_pada' => null,
            'version' => DB::raw('version + 1'),
            'updated_at' => $now,
        ]);

        if (! $affected) {
            return response()->json([
                'message' => 'Data sudah diubah pengguna lain. Muat ulang sebelum menyimpan.',
            ], 409);
        }

        $oldValues = [
            'sep_override_status' => $kunjungan->sep_override_status,
            'sep_override_alasan' => $kunjungan->sep_override_alasan,
            'sep_override_oleh' => $kunjungan->sep_override_oleh,
            'sep_override_pada' => $kunjungan->sep_override_pada?->toDateTimeString(),
            'version' => $kunjungan->version,
        ];

        $kunjungan->refresh();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'entitas' => 'kunjungan',
            'entitas_id' => $kunjungan->id,
            'aksi' => 'sep_override',
            'nilai_lama' => $oldValues,
            'nilai_baru' => [
                'sep_override_status' => null,
                'sep_override_alasan' => null,
                'sep_override_oleh' => null,
                'sep_override_pada' => null,
                'version' => $kunjungan->version,
            ],
        ]);

        return response()->json([
            'id' => $kunjungan->id,
            'sep_jenis' => $kunjungan->sep_jenis,
            'sep_efektif' => $kunjungan->sep_efektif,
            'sep_ditandai' => false,
            'sep_override' => null,
            'version' => $kunjungan->version,
        ], 200);
    }

    /**
     * Get patient history (visits with same No. RM).
     */
    public function riwayatPasien(Request $request, int $id): JsonResponse
    {
        $targetVisit = Kunjungan::find($id);

        if (! $targetVisit) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        $query = Kunjungan::with([
            'jenisLayanan:id,nama',
            'statusKlaim:id,nama',
            'potensiPending:id,nama,prioritas',
        ])->where('no_rm', $targetVisit->no_rm);

        if ($request->filled('dari')) {
            $query->whereDate('tgl_registrasi', '>=', $request->query('dari'));
        }
        if ($request->filled('sampai')) {
            $query->whereDate('tgl_registrasi', '<=', $request->query('sampai'));
        }

        $visits = $query->orderBy('tgl_registrasi', 'asc')->get();

        $formatted = $visits->map(fn ($v) => [
            'id' => $v->id,
            'tgl_registrasi' => $v->tgl_registrasi ? $v->tgl_registrasi->format('Y-m-d H:i') : null,
            'no_rm' => $v->no_rm,
            'nama_pasien' => $v->nama_pasien,
            'jenis_layanan' => $v->jenisLayanan ? $v->jenisLayanan->nama : null,
            'no_sep' => $v->no_sep,
            'sep_jenis' => $v->sep_jenis,
            'sep_efektif' => $v->sep_efektif,
            'status_klaim' => $v->statusKlaim ? $v->statusKlaim->nama : null,
            'kelompok_id' => $v->kelompok_id,
            'tarif' => $v->tarif !== null ? (float) $v->tarif : null,
            'potensi_pending' => $v->potensiPending ? [
                'id' => $v->potensiPending->id,
                'nama' => $v->potensiPending->nama,
                'prioritas' => $v->potensiPending->prioritas,
            ] : null,
        ]);

        return response()->json([
            'no_rm' => $targetVisit->no_rm,
            'nama_pasien' => $targetVisit->nama_pasien,
            'data' => $formatted,
        ]);
    }

    /**
     * Delete a single Kunjungan.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $kunjungan = Kunjungan::find($id);

        if (! $kunjungan) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan.',
            ], 404);
        }

        // Kunjungan yang sedang tergabung dalam kelompok tagihan tidak boleh dihapus langsung
        $isUtama = \App\Models\KelompokTagihan::where('kunjungan_utama_id', $kunjungan->id)->exists();
        if ($kunjungan->kelompok_id || $isUtama) {
            return response()->json([
                'message' => 'Kunjungan sedang tergabung dalam kelompok tagihan. Urai atau lepaskan kunjungan dari kelompok tagihan terlebih dahulu.',
            ], 422);
        }

        $currentUser = $request->user();

        DB::transaction(function () use ($kunjungan, $currentUser) {
            $oldValues = [
                'id_kunjungan_simrs' => $kunjungan->id_kunjungan_simrs,
                'no_rm' => $kunjungan->no_rm,
                'nama_pasien' => $kunjungan->nama_pasien,
                'tgl_registrasi' => $kunjungan->tgl_registrasi?->format('Y-m-d H:i:s'),
                'no_sep' => $kunjungan->no_sep,
                'sep_jenis' => $kunjungan->sep_jenis,
                'jenis_layanan_id' => $kunjungan->jenis_layanan_id,
                'potensi_pending_id' => $kunjungan->potensi_pending_id,
                'sub_kategori_id' => $kunjungan->sub_kategori_id,
                'status_kendala_id' => $kunjungan->status_kendala_id,
                'status_klaim_id' => $kunjungan->status_klaim_id,
                'kendala' => $kunjungan->kendala,
                'tindak_lanjut' => $kunjungan->tindak_lanjut,
                'pic_id' => $kunjungan->pic_id,
                'tarif' => $kunjungan->tarif,
                'version' => $kunjungan->version,
            ];

            AuditLog::create([
                'user_id' => $currentUser->id,
                'entitas' => 'kunjungan',
                'entitas_id' => $kunjungan->id,
                'aksi' => 'hapus',
                'nilai_lama' => $oldValues,
                'nilai_baru' => null,
            ]);

            $kunjungan->delete();
        });

        return response()->json([
            'message' => 'Data kunjungan berhasil dihapus.',
        ]);
    }

    /**
     * Bulk delete selected Kunjungan (Admin PIC only).
     */
    public function bulkDestroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:kunjungan,id'],
        ], [
            'ids.required' => 'Pilih minimal satu data kunjungan yang akan dihapus.',
            'ids.array' => 'Format data yang dipilih tidak valid.',
            'ids.min' => 'Pilih minimal satu data kunjungan yang akan dihapus.',
            'ids.*.integer' => 'ID kunjungan harus berupa angka.',
            'ids.*.exists' => 'Salah satu data kunjungan yang dipilih tidak ditemukan.',
        ]);

        $ids = $validated['ids'];

        // Cek apakah ada kunjungan yang sedang tergabung dalam kelompok tagihan
        $kunjunganInGroup = Kunjungan::whereIn('id', $ids)
            ->whereNotNull('kelompok_id')
            ->pluck('id')
            ->toArray();

        $utamaInGroup = \App\Models\KelompokTagihan::whereIn('kunjungan_utama_id', $ids)
            ->pluck('kunjungan_utama_id')
            ->toArray();

        $blockedIds = array_unique(array_merge($kunjunganInGroup, $utamaInGroup));

        if (! empty($blockedIds)) {
            return response()->json([
                'message' => 'Beberapa data kunjungan yang dipilih sedang tergabung dalam kelompok tagihan. Urai atau lepaskan kunjungan dari kelompok tagihan terlebih dahulu.',
                'blocked_ids' => array_values($blockedIds),
            ], 422);
        }

        $currentUser = $request->user();

        $deletedCount = DB::transaction(function () use ($ids, $currentUser) {
            $visits = Kunjungan::whereIn('id', $ids)->get();

            foreach ($visits as $kunjungan) {
                AuditLog::create([
                    'user_id' => $currentUser->id,
                    'entitas' => 'kunjungan',
                    'entitas_id' => $kunjungan->id,
                    'aksi' => 'hapus',
                    'nilai_lama' => [
                        'id_kunjungan_simrs' => $kunjungan->id_kunjungan_simrs,
                        'no_rm' => $kunjungan->no_rm,
                        'nama_pasien' => $kunjungan->nama_pasien,
                        'tgl_registrasi' => $kunjungan->tgl_registrasi?->format('Y-m-d H:i:s'),
                        'no_sep' => $kunjungan->no_sep,
                        'sep_jenis' => $kunjungan->sep_jenis,
                        'jenis_layanan_id' => $kunjungan->jenis_layanan_id,
                        'potensi_pending_id' => $kunjungan->potensi_pending_id,
                        'sub_kategori_id' => $kunjungan->sub_kategori_id,
                        'status_kendala_id' => $kunjungan->status_kendala_id,
                        'status_klaim_id' => $kunjungan->status_klaim_id,
                        'kendala' => $kunjungan->kendala,
                        'tindak_lanjut' => $kunjungan->tindak_lanjut,
                        'pic_id' => $kunjungan->pic_id,
                        'tarif' => $kunjungan->tarif,
                        'version' => $kunjungan->version,
                    ],
                    'nilai_baru' => null,
                ]);
            }

            \App\Models\PemberitahuanRencana::whereIn('kunjungan_rencana_id', $ids)
                ->orWhereIn('kunjungan_cocok_id', $ids)
                ->delete();

            return Kunjungan::whereIn('id', $ids)->delete();
        });

        return response()->json([
            'message' => "Berhasil menghapus {$deletedCount} data kunjungan.",
            'deleted_count' => $deletedCount,
        ]);
    }

    /**
     * Delete all Kunjungan records (Admin PIC only).
     */
    public function destroyAll(Request $request): JsonResponse
    {
        if (! config('sigapp.allow_delete_all', false)) {
            return response()->json([
                'message' => 'Fitur hapus semua dinonaktifkan di lingkungan ini.',
            ], 403);
        }

        $validated = $request->validate([
            'konfirmasi' => ['required', 'string'],
        ], [
            'konfirmasi.required' => 'Konfirmasi teks wajib diisi.',
        ]);

        if (trim($validated['konfirmasi']) !== 'HAPUS SEMUA DATA') {
            return response()->json([
                'message' => 'Konfirmasi teks tidak sesuai. Ketik "HAPUS SEMUA DATA" untuk melanjutkan.',
                'errors' => [
                    'konfirmasi' => ['Ketik "HAPUS SEMUA DATA" untuk melanjutkan.'],
                ],
            ], 422);
        }

        $currentUser = $request->user();

        $deletedCount = DB::transaction(function () use ($currentUser) {
            $totalKunjungan = Kunjungan::count();
            $totalKelompok = \App\Models\KelompokTagihan::count();

            // Lepaskan relasi kunjungan_utama_id pada kelompok tagihan
            DB::table('kelompok_tagihan')->update(['kunjungan_utama_id' => null]);

            // Hapus seluruh kelompok tagihan
            \App\Models\KelompokTagihan::query()->delete();

            // Hapus seluruh pemberitahuan rencana
            \App\Models\PemberitahuanRencana::query()->delete();

            // Hapus seluruh kunjungan
            Kunjungan::query()->delete();

            AuditLog::create([
                'user_id' => $currentUser->id,
                'entitas' => 'kunjungan',
                'entitas_id' => 0,
                'aksi' => 'hapus_semua',
                'nilai_lama' => [
                    'total_kunjungan_dihapus' => $totalKunjungan,
                    'total_kelompok_dihapus' => $totalKelompok,
                ],
                'nilai_baru' => null,
            ]);

            return $totalKunjungan;
        });

        return response()->json([
            'message' => "Seluruh data kunjungan ({$deletedCount} data) berhasil dihapus.",
            'deleted_count' => $deletedCount,
        ]);
    }
}

