<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JenisLayanan extends Model
{
    use HasFactory;

    protected $table = 'jenis_layanan';

    protected $fillable = [
        'nama',
        'is_kemo',
        'exclude_fragmentasi',
        'is_active',
    ];

    protected $casts = [
        'is_kemo' => 'boolean',
        'exclude_fragmentasi' => 'boolean',
        'is_active' => 'boolean',
    ];
}
