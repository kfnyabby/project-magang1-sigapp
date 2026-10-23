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
        // 1. Tambah kolom butuh_tanggal_rencana & label_tanggal_rencana pada tabel potensi_pending
        Schema::table('potensi_pending', function (Blueprint $table) {
            $table->boolean('butuh_tanggal_rencana')->default(false);
            $table->string('label_tanggal_rencana')->nullable();
        });

        // 2. Tambah kolom tanggal_rencana dan index gabungan (no_rm, tanggal_rencana) pada tabel kunjungan
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->date('tanggal_rencana')->nullable();
            $table->index(['no_rm', 'tanggal_rencana']);
        });

        // 3. Tabel pemberitahuan_rencana
        Schema::create('pemberitahuan_rencana', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kunjungan_rencana_id')->constrained('kunjungan')->cascadeOnDelete();
            $table->foreignId('kunjungan_cocok_id')->constrained('kunjungan')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('status')->default('baru');
            $table->foreignId('ditangani_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditangani_pada')->nullable();
            $table->timestamps();

            $table->unique(['kunjungan_rencana_id', 'kunjungan_cocok_id']);
        });

        // 4. Update data bawaan kategori potensi_pending yang sudah ada
        DB::table('potensi_pending')->where('nama', 'Pre Kemoterapi')->update([
            'butuh_tanggal_rencana' => true,
            'label_tanggal_rencana' => 'Tanggal rencana kemoterapi',
        ]);
        DB::table('potensi_pending')->where('nama', 'Pre Operasi')->update([
            'butuh_tanggal_rencana' => true,
            'label_tanggal_rencana' => 'Tanggal rencana operasi',
        ]);
        DB::table('potensi_pending')->where('nama', 'Fragmentasi')->update([
            'butuh_tanggal_rencana' => true,
            'label_tanggal_rencana' => 'Tanggal kunjungan terkait',
        ]);
        DB::table('potensi_pending')->where('nama', 'Kunjungan Berulang')->update([
            'butuh_tanggal_rencana' => true,
            'label_tanggal_rencana' => 'Tanggal kontrol berikutnya',
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pemberitahuan_rencana');

        Schema::table('kunjungan', function (Blueprint $table) {
            $table->dropIndex(['no_rm', 'tanggal_rencana']);
            $table->dropColumn('tanggal_rencana');
        });

        Schema::table('potensi_pending', function (Blueprint $table) {
            $table->dropColumn(['butuh_tanggal_rencana', 'label_tanggal_rencana']);
        });
    }
};
