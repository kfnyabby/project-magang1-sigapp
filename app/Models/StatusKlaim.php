<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StatusKlaim extends Model
{
    use HasFactory;

    protected $table = 'status_klaim';

    protected $fillable = [
        'nama',
        'warna',
        'kode',
        'is_system',
        'is_active',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];
}
