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
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('nama_file');
            $table->integer('jumlah_baru')->default(0);
            $table->integer('jumlah_dilewati')->default(0);
            $table->integer('jumlah_error')->default(0);
            $table->integer('jumlah_sep_invalid')->default(0);
            $table->foreignId('diimport_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('kelompok_tagihan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('potensi_pending_id')->constrained('potensi_pending');
            $table->bigInteger('kunjungan_utama_id')->nullable()->index();
            $table->text('catatan')->nullable();
            $table->foreignId('dibuat_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('kunjungan', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('id_kunjungan_simrs')->unique();
            $table->dateTime('tgl_registrasi');
            $table->string('no_rm', 50)->index();
            $table->string('nama_pasien');
            $table->string('jenis_kelamin', 20)->nullable();
            $table->string('umur', 50)->nullable();
            $table->string('dpjp')->nullable();
            $table->string('asuransi')->nullable();
            $table->string('no_asuransi', 50)->nullable();
            $table->string('no_sep', 100)->nullable();
            $table->boolean('sep_valid')->default(true);
            $table->foreignId('jenis_layanan_id')->constrained('jenis_layanan');
            $table->foreignId('potensi_pending_id')->nullable()->constrained('potensi_pending')->nullOnDelete();
            $table->text('kendala')->nullable();
            $table->text('tindak_lanjut')->nullable();
            $table->foreignId('status_kendala_id')->nullable()->constrained('status_kendala')->nullOnDelete();
            $table->foreignId('status_klaim_id')->nullable()->constrained('status_klaim')->nullOnDelete();
            $table->foreignId('pic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diinput_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('kelompok_id')->nullable()->constrained('kelompok_tagihan')->nullOnDelete();
            $table->string('peran_gabung', 20)->nullable(); // 'utama', 'digabung'
            $table->decimal('tarif', 15, 2)->nullable();
            $table->integer('version')->default(1);
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $table->json('detail_json')->nullable();
            $table->timestamps();
        });

        // Add foreign key constraint for kunjungan_utama_id in kelompok_tagihan after kunjungan exists
        Schema::table('kelompok_tagihan', function (Blueprint $table) {
            $table->foreign('kunjungan_utama_id')->references('id')->on('kunjungan')->nullOnDelete();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entitas', 50)->index();
            $table->bigInteger('entitas_id')->index();
            $table->string('aksi', 50);
            $table->json('nilai_lama')->nullable();
            $table->json('nilai_baru')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::table('kelompok_tagihan', function (Blueprint $table) {
            $table->dropForeign(['kunjungan_utama_id']);
        });
        Schema::dropIfExists('kunjungan');
        Schema::dropIfExists('kelompok_tagihan');
        Schema::dropIfExists('import_batches');
    }
};
