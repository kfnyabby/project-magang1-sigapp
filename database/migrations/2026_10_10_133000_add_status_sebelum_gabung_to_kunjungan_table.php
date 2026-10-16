<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->foreignId('status_klaim_sebelum_gabung_id')->nullable()->constrained('status_klaim')->nullOnDelete();
            $table->foreignId('potensi_pending_sebelum_gabung_id')->nullable()->constrained('potensi_pending')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->dropForeign(['status_klaim_sebelum_gabung_id']);
            $table->dropForeign(['potensi_pending_sebelum_gabung_id']);
            $table->dropColumn(['status_klaim_sebelum_gabung_id', 'potensi_pending_sebelum_gabung_id']);
        });
    }
};
