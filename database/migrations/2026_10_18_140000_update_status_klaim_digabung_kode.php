<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('status_klaim')
            ->whereNull('kode')
            ->whereRaw("UPPER(TRIM(nama)) = 'DIGABUNG'")
            ->update([
                'kode' => 'digabung',
                'is_system' => true,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op to preserve system integrity
    }
};
