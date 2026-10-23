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
        Schema::table('import_batches', function (Blueprint $table) {
            $table->date('tanggal_awal')->nullable()->after('nama_file');
            $table->date('tanggal_akhir')->nullable()->after('tanggal_awal');
            $table->timestamp('dihapus_pada')->nullable()->after('diimport_oleh_id');
            $table->foreignId('dihapus_oleh_id')->nullable()->after('dihapus_pada')->constrained('users')->nullOnDelete();
            $table->unsignedInteger('jumlah_dihapus')->nullable()->after('dihapus_oleh_id');
        });

        // Backfill tanggal_awal dan tanggal_akhir untuk batch lama dari MIN/MAX tgl_registrasi kunjungan miliknya
        $batches = DB::table('import_batches')->select('id')->get();
        foreach ($batches as $b) {
            $stats = DB::table('kunjungan')
                ->where('import_batch_id', $b->id)
                ->selectRaw('MIN(tgl_registrasi) as min_tgl, MAX(tgl_registrasi) as max_tgl')
                ->first();

            if ($stats && $stats->min_tgl) {
                DB::table('import_batches')->where('id', $b->id)->update([
                    'tanggal_awal' => substr((string) $stats->min_tgl, 0, 10),
                    'tanggal_akhir' => substr((string) $stats->max_tgl, 0, 10),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dihapus_oleh_id');
            $table->dropColumn([
                'tanggal_awal',
                'tanggal_akhir',
                'dihapus_pada',
                'jumlah_dihapus',
            ]);
        });
    }
};
