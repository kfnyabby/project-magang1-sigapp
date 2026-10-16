<?php

use App\Support\SepClassifier;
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
        // 1. Update potensi_pending: add prioritas & migrate strategi_gabung
        Schema::table('potensi_pending', function (Blueprint $table) {
            $table->unsignedInteger('prioritas')->default(99)->index()->after('nama');
        });

        DB::table('potensi_pending')
            ->where('strategi_gabung', 'first')
            ->update(['strategi_gabung' => 'first_or_highest_tarif']);

        // 2. Create sub_kategori table
        Schema::create('sub_kategori', function (Blueprint $table) {
            $table->id();
            $table->foreignId('potensi_pending_id')->constrained('potensi_pending')->restrictOnDelete();
            $table->string('nama');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['potensi_pending_id', 'nama']);
        });

        // 3. Update kunjungan: add sub_kategori_id, sep_jenis, and sep_override fields
        Schema::table('kunjungan', function (Blueprint $table) {
            $table->foreignId('sub_kategori_id')->nullable()->after('potensi_pending_id')->constrained('sub_kategori')->nullOnDelete();
            $table->string('sep_jenis', 30)->default('tidak_valid')->index()->after('sep_valid');
            $table->string('sep_override_status', 50)->nullable()->after('sep_jenis');
            $table->text('sep_override_alasan')->nullable()->after('sep_override_status');
            $table->foreignId('sep_override_oleh')->nullable()->after('sep_override_alasan')->constrained('users')->nullOnDelete();
            $table->timestamp('sep_override_pada')->nullable()->after('sep_override_oleh');
        });

        // Backfill sep_jenis for existing records using SepClassifier
        $kunjunganRows = DB::table('kunjungan')->select('id', 'no_sep')->get();
        foreach ($kunjunganRows as $row) {
            $jenis = SepClassifier::classify($row->no_sep);
            $isValid = ($jenis === SepClassifier::JENIS_VALID);
            DB::table('kunjungan')->where('id', $row->id)->update([
                'sep_jenis' => $jenis,
                'sep_valid' => $isValid,
            ]);
        }

        // 4. Update kelompok_tagihan: add alasan_pemilihan_utama
        Schema::table('kelompok_tagihan', function (Blueprint $table) {
            $table->text('alasan_pemilihan_utama')->nullable()->after('kunjungan_utama_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kelompok_tagihan', function (Blueprint $table) {
            $table->dropColumn('alasan_pemilihan_utama');
        });

        Schema::table('kunjungan', function (Blueprint $table) {
            $table->dropForeign(['sub_kategori_id']);
            $table->dropForeign(['sep_override_oleh']);
            $table->dropColumn([
                'sub_kategori_id',
                'sep_jenis',
                'sep_override_status',
                'sep_override_alasan',
                'sep_override_oleh',
                'sep_override_pada',
            ]);
        });

        Schema::dropIfExists('sub_kategori');

        Schema::table('potensi_pending', function (Blueprint $table) {
            $table->dropColumn('prioritas');
        });

        DB::table('potensi_pending')
            ->where('strategi_gabung', 'first_or_highest_tarif')
            ->update(['strategi_gabung' => 'first']);
    }
};
