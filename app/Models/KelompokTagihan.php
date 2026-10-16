<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KelompokTagihan extends Model
{
    use HasFactory;

    protected $table = 'kelompok_tagihan';

    protected $fillable = [
        'potensi_pending_id',
        'kunjungan_utama_id',
        'alasan_pemilihan_utama',
        'catatan',
        'dibuat_oleh_id',
    ];

    public function potensiPending(): BelongsTo
    {
        return $this->belongsTo(PotensiPending::class, 'potensi_pending_id');
    }

    public function kunjunganUtama(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class, 'kunjungan_utama_id');
    }

    public function anggota(): HasMany
    {
        return $this->hasMany(Kunjungan::class, 'kelompok_id');
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh_id');
    }
}
