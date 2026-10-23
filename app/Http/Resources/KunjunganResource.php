<?php

namespace App\Http\Resources;

use App\Models\Kunjungan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KunjunganResource extends JsonResource
{
    /**
     * Disable default wrapping of the outer resource array.
     */
    public static $wrap = null;
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // sep_bersama: jumlah kunjungan dengan no_sep yang sama.
        // Hanya dihitung bila sep_efektif valid, selainnya 1.
        $jumlahKunjungan = 1;
        if ($this->sep_efektif === 'valid' && ! empty($this->no_sep)) {
            if (isset($this->sep_kunjungan_count)) {
                $jumlahKunjungan = (int) $this->sep_kunjungan_count;
            } else {
                $jumlahKunjungan = Kunjungan::where('no_sep', $this->no_sep)->whereSepEfektif('valid')->count();
            }
        }

        $sepOverride = null;
        if ($this->sep_override_status) {
            $sepOverride = [
                'status' => $this->sep_override_status,
                'alasan' => $this->sep_override_alasan,
                'oleh' => $this->sepOverrideOleh ? $this->sepOverrideOleh->name : null,
                'pada' => $this->sep_override_pada ? $this->sep_override_pada->format('Y-m-d H:i:s') : null,
            ];
        }

        return [
            'id' => $this->id,
            'id_kunjungan_simrs' => $this->id_kunjungan_simrs,
            'tgl_registrasi' => $this->tgl_registrasi ? $this->tgl_registrasi->format('Y-m-d H:i') : null,
            'no_rm' => $this->no_rm,
            'nama_pasien' => $this->nama_pasien,
            'jenis_layanan' => $this->jenisLayanan ? [
                'id' => $this->jenisLayanan->id,
                'nama' => $this->jenisLayanan->nama,
                'exclude_fragmentasi' => (bool) $this->jenisLayanan->exclude_fragmentasi,
            ] : null,
            'no_sep' => $this->no_sep,
            'sep_valid' => (bool) $this->sep_valid,
            'sep_jenis' => $this->sep_jenis,
            'sep_efektif' => $this->sep_efektif,
            'sep_ditandai' => (bool) $this->sep_override_status,
            'sep_override' => $sepOverride,
            'sep_bersama' => [
                'jumlah_kunjungan' => $jumlahKunjungan,
            ],
            'potensi_pending' => $this->potensiPending ? [
                'id' => $this->potensiPending->id,
                'nama' => $this->potensiPending->nama,
            ] : null,
            'sub_kategori' => $this->subKategori ? [
                'id' => $this->subKategori->id,
                'nama' => $this->subKategori->nama,
            ] : null,
            'kendala' => $this->kendala,
            'tindak_lanjut' => $this->tindak_lanjut,
            'status_kendala' => $this->statusKendala ? [
                'id' => $this->statusKendala->id,
                'nama' => $this->statusKendala->nama,
            ] : null,
            'status_klaim' => $this->statusKlaim ? [
                'id' => $this->statusKlaim->id,
                'nama' => $this->statusKlaim->nama,
            ] : null,
            'pic' => $this->pic ? [
                'id' => $this->pic->id,
                'name' => $this->pic->name,
                'no_whatsapp' => $this->pic->no_whatsapp,
            ] : null,
            'kelompok_id' => $this->kelompok_id,
            'peran_gabung' => $this->peran_gabung,
            'kelompok' => $this->when($this->relationLoaded('kelompokTagihan'), function () {
                if (! $this->kelompok_id || ! $this->kelompokTagihan) {
                    return null;
                }
                $kt = $this->kelompokTagihan;
                return [
                    'id' => $kt->id,
                    'potensi_pending' => $kt->potensiPending ? [
                        'id' => $kt->potensiPending->id,
                        'nama' => $kt->potensiPending->nama,
                    ] : null,
                    'strategi_gabung' => $kt->potensiPending?->strategi_gabung,
                    'kunjungan_utama_id' => $kt->kunjungan_utama_id,
                    'alasan_pemilihan_utama' => $kt->alasan_pemilihan_utama,
                ];
            }),
            'tarif' => $this->tarif !== null ? (float) $this->tarif : null,
            'tanggal_rencana' => $this->tanggal_rencana ? \Carbon\Carbon::parse($this->tanggal_rencana)->format('Y-m-d') : null,
            'pemberitahuan_baru' => isset($this->pemberitahuan_baru)
                ? (int) $this->pemberitahuan_baru
                : (isset($this->pemberitahuan_baru_count) ? (int) $this->pemberitahuan_baru_count : $this->when(isset($this->pemberitahuan_baru), fn () => (int) $this->pemberitahuan_baru)),
            'version' => (int) $this->version,
        ];
    }
}
