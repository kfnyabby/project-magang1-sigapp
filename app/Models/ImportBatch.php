<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    use HasFactory;

    protected $table = 'import_batches';

    protected $fillable = [
        'nama_file',
        'jenis_sumber',
        'tanggal_awal',
        'tanggal_akhir',
        'jumlah_baru',
        'jumlah_dilewati',
        'jumlah_error',
        'jumlah_sep_invalid',
        'diimport_oleh_id',
        'pic_id',
        'dihapus_pada',
        'dihapus_oleh_id',
        'jumlah_dihapus',
    ];

    protected $casts = [
        'tanggal_awal' => 'date:Y-m-d',
        'tanggal_akhir' => 'date:Y-m-d',
        'dihapus_pada' => 'datetime',
        'jumlah_baru' => 'integer',
        'jumlah_dilewati' => 'integer',
        'jumlah_error' => 'integer',
        'jumlah_sep_invalid' => 'integer',
        'jumlah_dihapus' => 'integer',
        'pic_id' => 'integer',
    ];

    public function diimportOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diimport_oleh_id');
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function dihapusOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dihapus_oleh_id');
    }
}
