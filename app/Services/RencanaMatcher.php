<?php

namespace App\Services;

use App\Models\Kunjungan;
use App\Models\PemberitahuanRencana;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class RencanaMatcher
{
    /**
     * Match a single visit whose tanggal_rencana was updated or cleared.
     * Deletes obsolete 'baru' notifications and creates new ones if matching visits exist.
     */
    public function matchKunjungan(Kunjungan $kunjungan): int
    {
        $targetDate = $kunjungan->tanggal_rencana
            ? Carbon::parse($kunjungan->tanggal_rencana)->format('Y-m-d')
            : null;

        // 1. Hapus pemberitahuan berstatus 'baru' yang tidak lagi cocok
        $deleteQuery = PemberitahuanRencana::where('kunjungan_rencana_id', $kunjungan->id)
            ->where('status', 'baru');

        if ($targetDate !== null) {
            $deleteQuery->where('tanggal', '!=', $targetDate);
        }

        $deleteQuery->delete();

        if ($targetDate === null) {
            return 0;
        }

        // 2. Cari kunjungan yang cocok
        $query = Kunjungan::where('no_rm', $kunjungan->no_rm)
            ->where('id', '!=', $kunjungan->id)
            ->whereDate('tgl_registrasi', $targetDate);

        if (! is_null($kunjungan->kelompok_id)) {
            $query->where(function ($q) use ($kunjungan) {
                $q->whereNull('kelompok_id')
                    ->orWhere('kelompok_id', '!=', $kunjungan->kelompok_id);
            });
        }

        $matchingVisits = $query->get(['id', 'kelompok_id']);

        if ($matchingVisits->isEmpty()) {
            return 0;
        }

        $existingCocokIds = PemberitahuanRencana::where('kunjungan_rencana_id', $kunjungan->id)
            ->pluck('kunjungan_cocok_id')
            ->toArray();
        $existingSet = array_flip($existingCocokIds);

        $now = now();
        $newCount = 0;
        $toInsert = [];

        foreach ($matchingVisits as $cocok) {
            if (! isset($existingSet[$cocok->id])) {
                $toInsert[] = [
                    'kunjungan_rencana_id' => $kunjungan->id,
                    'kunjungan_cocok_id' => $cocok->id,
                    'tanggal' => $targetDate,
                    'status' => 'baru',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $existingSet[$cocok->id] = true;
                $newCount++;
            }
        }

        if (! empty($toInsert)) {
            PemberitahuanRencana::insert($toInsert);
        }

        return $newCount;
    }

    /**
     * Match newly imported visits for a single import batch.
     */
    public function matchImportBatch(int $importBatchId): int
    {
        $newVisits = Kunjungan::where('import_batch_id', $importBatchId)
            ->get(['id', 'no_rm', 'tgl_registrasi', 'kelompok_id', 'tanggal_rencana']);

        return $this->matchVisits($newVisits);
    }

    /**
     * Match a collection of newly inserted visits against all existing visits without N+1.
     */
    public function matchVisits(Collection $newVisits): int
    {
        if ($newVisits->isEmpty()) {
            return 0;
        }

        $candidatePairs = [];

        // A. Kunjungan baru berperan sebagai kunjungan_cocok bagi kunjungan yang memiliki tanggal_rencana
        $distinctNoRms = $newVisits->pluck('no_rm')->unique()->filter()->values()->all();

        if (! empty($distinctNoRms)) {
            $rencanaVisits = Kunjungan::whereIn('no_rm', $distinctNoRms)
                ->whereNotNull('tanggal_rencana')
                ->get(['id', 'no_rm', 'tanggal_rencana', 'kelompok_id']);

            $newVisitsByRm = $newVisits->groupBy('no_rm');

            foreach ($rencanaVisits as $rencana) {
                $targetDate = Carbon::parse($rencana->tanggal_rencana)->format('Y-m-d');
                $candidates = $newVisitsByRm->get($rencana->no_rm, collect());

                foreach ($candidates as $cocok) {
                    if ((int) $cocok->id === (int) $rencana->id) {
                        continue;
                    }

                    $cocokDate = Carbon::parse($cocok->tgl_registrasi)->format('Y-m-d');
                    if ($cocokDate !== $targetDate) {
                        continue;
                    }

                    // Keduanya tidak berada di kelompok yang sama
                    if ($rencana->kelompok_id !== null && $cocok->kelompok_id !== null && (int) $rencana->kelompok_id === (int) $cocok->kelompok_id) {
                        continue;
                    }

                    $candidatePairs[] = [
                        'kunjungan_rencana_id' => $rencana->id,
                        'kunjungan_cocok_id' => $cocok->id,
                        'tanggal' => $targetDate,
                    ];
                }
            }
        }

        // B. Kunjungan baru yang kebetulan memiliki tanggal_rencana berperan sebagai kunjungan_rencana
        $newWithRencana = $newVisits->filter(fn ($v) => ! empty($v->tanggal_rencana));
        if ($newWithRencana->isNotEmpty()) {
            foreach ($newWithRencana as $rencana) {
                $targetDate = Carbon::parse($rencana->tanggal_rencana)->format('Y-m-d');
                $query = Kunjungan::where('no_rm', $rencana->no_rm)
                    ->where('id', '!=', $rencana->id)
                    ->whereDate('tgl_registrasi', $targetDate);

                if (! is_null($rencana->kelompok_id)) {
                    $query->where(function ($q) use ($rencana) {
                        $q->whereNull('kelompok_id')
                            ->orWhere('kelompok_id', '!=', $rencana->kelompok_id);
                    });
                }

                $matchingVisits = $query->get(['id', 'kelompok_id']);
                foreach ($matchingVisits as $cocok) {
                    $candidatePairs[] = [
                        'kunjungan_rencana_id' => $rencana->id,
                        'kunjungan_cocok_id' => $cocok->id,
                        'tanggal' => $targetDate,
                    ];
                }
            }
        }

        if (empty($candidatePairs)) {
            return 0;
        }

        // Deduplikasi kandidat dan periksa data yang sudah ada di database
        $uniqueRencanaIds = array_values(array_unique(array_column($candidatePairs, 'kunjungan_rencana_id')));
        $existing = PemberitahuanRencana::whereIn('kunjungan_rencana_id', $uniqueRencanaIds)
            ->get(['kunjungan_rencana_id', 'kunjungan_cocok_id'])
            ->mapWithKeys(fn ($p) => ["{$p->kunjungan_rencana_id}_{$p->kunjungan_cocok_id}" => true])
            ->toArray();

        $seenPairs = [];
        $now = now();
        $toInsert = [];
        $newCount = 0;

        foreach ($candidatePairs as $pair) {
            $key = "{$pair['kunjungan_rencana_id']}_{$pair['kunjungan_cocok_id']}";
            if (isset($existing[$key]) || isset($seenPairs[$key])) {
                continue;
            }

            $seenPairs[$key] = true;
            $toInsert[] = [
                'kunjungan_rencana_id' => $pair['kunjungan_rencana_id'],
                'kunjungan_cocok_id' => $pair['kunjungan_cocok_id'],
                'tanggal' => $pair['tanggal'],
                'status' => 'baru',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $newCount++;
        }

        if (! empty($toInsert)) {
            foreach (array_chunk($toInsert, 200) as $chunk) {
                PemberitahuanRencana::insert($chunk);
            }
        }

        return $newCount;
    }
}
