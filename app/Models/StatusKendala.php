<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StatusKendala extends Model
{
    use HasFactory;

    protected $table = 'status_kendala';

    protected $fillable = [
        'nama',
        'warna',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
