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
        'jumlah_baru',
        'jumlah_dilewati',
        'jumlah_error',
        'jumlah_sep_invalid',
        'diimport_oleh_id',
    ];

    public function diimportOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diimport_oleh_id');
    }
}
