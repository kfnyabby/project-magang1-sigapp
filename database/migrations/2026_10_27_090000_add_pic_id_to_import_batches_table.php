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
            $table->foreignId('pic_id')->nullable()->after('diimport_oleh_id')->constrained('users')->nullOnDelete();
        });

        // Backfill batch lama: pic_id = diimport_oleh_id
        DB::table('import_batches')->whereNull('pic_id')->update([
            'pic_id' => DB::raw('diimport_oleh_id'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropForeign(['pic_id']);
            $table->dropColumn('pic_id');
        });
    }
};
