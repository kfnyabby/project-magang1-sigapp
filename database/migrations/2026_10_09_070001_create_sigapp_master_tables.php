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
        Schema::create('jenis_layanan', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->boolean('is_kemo')->default(false);
            $table->boolean('exclude_fragmentasi')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('potensi_pending', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->boolean('ada_gabung')->default(false);
            $table->string('strategi_gabung')->nullable(); // 'first', 'latest_tindakan', 'highest_tarif'
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('status_kendala', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->string('warna')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('status_klaim', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->string('warna')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('status_klaim');
        Schema::dropIfExists('status_kendala');
        Schema::dropIfExists('potensi_pending');
        Schema::dropIfExists('jenis_layanan');
    }
};
