<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PemberitahuanResource extends JsonResource
{
    /**
     * Disable default wrapping of the outer resource array when single.
     */
    public static $wrap = null;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rencana = $this->kunjunganRencana;
        $cocok = $this->kunjunganCocok;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'tanggal' => $this->tanggal ? Carbon::parse($this->tanggal)->format('Y-m-d') : null,
            'rencana' => [
                'id' => $rencana ? $rencana->id : null,
                'no_rm' => $rencana ? $rencana->no_rm : null,
                'nama_pasien' => $rencana ? $rencana->nama_pasien : null,
                'potensi_pending_id' => $rencana ? $rencana->potensi_pending_id : null,
                'kategori' => $rencana?->potensiPending ? $rencana->potensiPending->nama : null,
                'label_tanggal' => $rencana?->potensiPending ? $rencana->potensiPending->label_tanggal_rencana : null,
                'tanggal_rencana' => $rencana?->tanggal_rencana ? Carbon::parse($rencana->tanggal_rencana)->format('Y-m-d') : null,
                'pic' => $rencana?->pic ? $rencana->pic->name : null,
            ],
            'cocok' => [
                'id' => $cocok ? $cocok->id : null,
                'tgl_registrasi' => $cocok?->tgl_registrasi ? $cocok->tgl_registrasi->format('Y-m-d H:i') : null,
                'jenis_layanan' => $cocok?->jenisLayanan ? $cocok->jenisLayanan->nama : null,
                'no_sep' => $cocok ? $cocok->no_sep : null,
                'sep_efektif' => $cocok ? $cocok->sep_efektif : null,
                'kelompok_id' => $cocok ? $cocok->kelompok_id : null,
            ],
            'ditangani_oleh' => $this->ditanganiOleh ? [
                'id' => $this->ditanganiOleh->id,
                'name' => $this->ditanganiOleh->name,
            ] : null,
            'ditangani_pada' => $this->ditangani_pada ? $this->ditangani_pada->format('Y-m-d H:i:s') : null,
        ];
    }
}
