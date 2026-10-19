<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->foreignId('sub_kategori_sebelum_gabung_id')->nullable()->constrained('sub_kategori')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->dropForeign(['sub_kategori_sebelum_gabung_id']);
            $table->dropColumn(['sub_kategori_sebelum_gabung_id']);
        });
    }
};
