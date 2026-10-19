<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PotensiPending extends Model
{
    use HasFactory;

    protected $table = 'potensi_pending';

    protected $fillable = [
        'nama',
        'kode',
        'prioritas',
        'ada_gabung',
        'strategi_gabung',
        'is_active',
    ];

    protected $casts = [
        'prioritas' => 'integer',
        'ada_gabung' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function subKategori(): HasMany
    {
        return $this->hasMany(SubKategori::class, 'potensi_pending_id');
    }
}
