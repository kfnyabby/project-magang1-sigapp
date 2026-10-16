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
        Schema::table('status_klaim', function (Blueprint $table) {
            $table->string('kode')->nullable()->unique()->after('warna');
            $table->boolean('is_system')->default(false)->after('kode');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('status_klaim', function (Blueprint $table) {
            $table->dropColumn(['kode', 'is_system']);
        });
    }
};
