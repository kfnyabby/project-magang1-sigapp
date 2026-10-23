<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\KelompokTagihan;
use App\Models\Kunjungan;
use App\Models\User;

class KelompokTagihanService
{
    /**
     * Dissolve a kelompok tagihan: restore member visits to their pre-merge state,
     * bump version, write audit logs for visits and group, and delete the group.
     */
    public function dissolve(KelompokTagihan $group, User $actor): void
    {
        $visits = Kunjungan::where('kelompok_id', $group->id)
            ->orWhere('id', $group->kunjungan_utama_id)
            ->lockForUpdate()
            ->get();

        $anggotaIds = $visits->pluck('id')->toArray();

        foreach ($visits as $v) {
            $oldV = [
                'kelompok_id' => $v->kelompok_id,
                'peran_gabung' => $v->peran_gabung,
                'status_klaim_id' => $v->status_klaim_id,
                'potensi_pending_id' => $v->potensi_pending_id,
                'sub_kategori_id' => $v->sub_kategori_id,
                'version' => $v->version,
            ];

            $wasDigabung = ($v->peran_gabung === 'digabung');

            $v->kelompok_id = null;
            $v->peran_gabung = null;

            // status_klaim_id dipulihkan HANYA untuk anggota berperan 'digabung';
            // kunjungan 'utama' mempertahankan status_klaim_id saat ini
            if ($wasDigabung && ! is_null($v->status_klaim_sebelum_gabung_id)) {
                $v->status_klaim_id = $v->status_klaim_sebelum_gabung_id;
            }

            // potensi_pending_id dan sub_kategori_id dipulihkan hanya bila nilainya masih sama dengan kategori kelompok
            if ((int) $v->potensi_pending_id === (int) $group->potensi_pending_id) {
                $v->potensi_pending_id = $v->potensi_pending_sebelum_gabung_id;
                $v->sub_kategori_id = $v->sub_kategori_sebelum_gabung_id;
            }

            $v->status_klaim_sebelum_gabung_id = null;
            $v->potensi_pending_sebelum_gabung_id = null;
            $v->sub_kategori_sebelum_gabung_id = null;
            $v->version = $v->version + 1;
            $v->save();

            AuditLog::create([
                'user_id' => $actor->id,
                'entitas' => 'kunjungan',
                'entitas_id' => $v->id,
                'aksi' => 'urai_kelompok',
                'nilai_lama' => $oldV,
                'nilai_baru' => [
                    'kelompok_id' => null,
                    'peran_gabung' => null,
                    'status_klaim_id' => $v->status_klaim_id,
                    'potensi_pending_id' => $v->potensi_pending_id,
                    'sub_kategori_id' => $v->sub_kategori_id,
                    'version' => $v->version,
                ],
            ]);
        }

        AuditLog::create([
            'user_id' => $actor->id,
            'entitas' => 'kelompok_tagihan',
            'entitas_id' => $group->id,
            'aksi' => 'dissolve',
            'nilai_lama' => [
                'id' => $group->id,
                'anggota_ids' => $anggotaIds,
            ],
            'nilai_baru' => null,
        ]);

        // Putuskan relasi kunjungan utama sebelum menghapus kelompok
        $group->update(['kunjungan_utama_id' => null]);
        $group->delete();
    }
}
