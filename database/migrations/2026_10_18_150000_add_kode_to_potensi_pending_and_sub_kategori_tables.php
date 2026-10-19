<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('potensi_pending', function (Blueprint $table) {
            $table->string('kode', 50)->nullable()->unique()->after('nama');
        });

        Schema::table('sub_kategori', function (Blueprint $table) {
            $table->string('kode', 50)->nullable()->unique()->after('nama');
        });

        // Backfill data awal
        DB::table('potensi_pending')
            ->whereRaw("UPPER(TRIM(nama)) = 'FRAGMENTASI'")
            ->update(['kode' => 'fragmentasi']);

        DB::table('sub_kategori')
            ->whereRaw("UPPER(TRIM(nama)) LIKE '%JARAK%'")
            ->update(['kode' => 'fragmentasi_jarak']);

        DB::table('sub_kategori')
            ->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(nama)) LIKE '%AKUT%'")
                    ->orWhereRaw("UPPER(TRIM(nama)) LIKE '%SEBULAN%'");
            })
            ->update(['kode' => 'fragmentasi_akut']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sub_kategori', function (Blueprint $table) {
            $table->dropColumn('kode');
        });

        Schema::table('potensi_pending', function (Blueprint $table) {
            $table->dropColumn('kode');
        });
    }
};
