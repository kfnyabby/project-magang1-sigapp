<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PemberitahuanRencana extends Model
{
    use HasFactory;

    protected $table = 'pemberitahuan_rencana';

    protected $fillable = [
        'kunjungan_rencana_id',
        'kunjungan_cocok_id',
        'tanggal',
        'status',
        'ditangani_oleh_id',
        'ditangani_pada',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'ditangani_pada' => 'datetime',
    ];

    public function kunjunganRencana(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class, 'kunjungan_rencana_id');
    }

    public function kunjunganCocok(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class, 'kunjungan_cocok_id');
    }

    public function ditanganiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh_id');
    }
}
