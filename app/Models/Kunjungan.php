<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kunjungan extends Model
{
    use HasFactory;

    protected $table = 'kunjungan';

    protected $fillable = [
        'id_kunjungan_simrs',
        'tgl_registrasi',
        'no_rm',
        'nama_pasien',
        'jenis_kelamin',
        'umur',
        'dpjp',
        'asuransi',
        'no_asuransi',
        'no_sep',
        'sep_valid',
        'sep_jenis',
        'sep_override_status',
        'sep_override_alasan',
        'sep_override_oleh',
        'sep_override_pada',
        'jenis_layanan_id',
        'potensi_pending_id',
        'sub_kategori_id',
        'kendala',
        'tindak_lanjut',
        'status_kendala_id',
        'status_klaim_id',
        'status_klaim_sebelum_gabung_id',
        'potensi_pending_sebelum_gabung_id',
        'sub_kategori_sebelum_gabung_id',
        'pic_id',
        'diinput_oleh_id',
        'kelompok_id',
        'peran_gabung',
        'tarif',
        'version',
        'import_batch_id',
        'detail_json',
        'tanggal_rencana',
    ];

    protected $casts = [
        'tgl_registrasi' => 'datetime',
        'tanggal_rencana' => 'date:Y-m-d',
        'sep_valid' => 'boolean',
        'sep_override_pada' => 'datetime',
        'tarif' => 'decimal:2',
        'version' => 'integer',
        'detail_json' => 'array',
    ];

    protected $appends = [
        'sep_efektif',
        'sep_ditandai',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Kunjungan $kunjungan) {
            PemberitahuanRencana::where('kunjungan_rencana_id', $kunjungan->id)
                ->orWhere('kunjungan_cocok_id', $kunjungan->id)
                ->delete();
        });
    }

    /**
     * Scope filter for Kunjungan listing and export.
     */
    public function scopeFilter($query, \Illuminate\Http\Request $request)
    {
        if ($request->filled('tanggal_dari')) {
            $query->whereDate('tgl_registrasi', '>=', $request->query('tanggal_dari'));
        }
        if ($request->filled('tanggal_sampai')) {
            $query->whereDate('tgl_registrasi', '<=', $request->query('tanggal_sampai'));
        }

        if ($request->filled('jenis_layanan_id')) {
            $query->where('jenis_layanan_id', $request->query('jenis_layanan_id'));
        }
        if ($request->filled('potensi_pending_id')) {
            $query->where('potensi_pending_id', $request->query('potensi_pending_id'));
        }
        if ($request->filled('status_kendala_id')) {
            $query->where('status_kendala_id', $request->query('status_kendala_id'));
        }
        if ($request->filled('status_klaim_id')) {
            $query->where('status_klaim_id', $request->query('status_klaim_id'));
        }
        if ($request->filled('pic_id')) {
            $query->where('pic_id', $request->query('pic_id'));
        }

        if ($request->has('sep_valid')) {
            $sepValid = filter_var($request->query('sep_valid'), FILTER_VALIDATE_BOOLEAN);
            $query->where('sep_valid', $sepValid);
        }

        if ($request->has('belum_diisi') && filter_var($request->query('belum_diisi'), FILTER_VALIDATE_BOOLEAN)) {
            $query->where(function ($q) {
                $q->whereNull('potensi_pending_id')
                    ->orWhereNull('status_klaim_id');
            });
        }

        if ($request->filled('sub_kategori_id')) {
            $query->where('sub_kategori_id', $request->query('sub_kategori_id'));
        }

        if ($request->filled('sep_jenis')) {
            $query->whereSepEfektif($request->query('sep_jenis'));
        }

        if ($request->has('sep_bersama')) {
            $sepBersama = filter_var($request->query('sep_bersama'), FILTER_VALIDATE_BOOLEAN);
            $sepEfektifK2 = self::sepEfektifRawSql('k2');
            $sepEfektifMain = self::sepEfektifRawSql('kunjungan');
            if ($sepBersama) {
                $query->whereSepEfektif('valid')
                    ->whereNotNull('no_sep')
                    ->whereRaw("(SELECT count(*) FROM kunjungan as k2 WHERE k2.no_sep = kunjungan.no_sep AND {$sepEfektifK2} = 'valid') > 1");
            } else {
                $query->where(function ($q) use ($sepEfektifK2, $sepEfektifMain) {
                    $q->whereRaw("{$sepEfektifMain} != 'valid'")
                        ->orWhereNull('no_sep')
                        ->orWhereRaw("(SELECT count(*) FROM kunjungan as k2 WHERE k2.no_sep = kunjungan.no_sep AND {$sepEfektifK2} = 'valid') <= 1");
                });
            }
        }

        if ($request->filled('peran_gabung')) {
            $query->where('peran_gabung', $request->query('peran_gabung'));
        }

        if ($request->filled('kelompok_id')) {
            $query->where('kelompok_id', $request->query('kelompok_id'));
        }

        if ($request->filled('import_batch_id')) {
            $query->where('import_batch_id', $request->query('import_batch_id'));
        }

        if ($request->filled('q')) {
            $rawSearch = (string) $request->query('q');
            $lower = mb_strtolower(trim($rawSearch));
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $lower);
            $term = "%{$escaped}%";

            $isSqlite = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite';
            $escapeClause = $isSqlite ? " ESCAPE '\\'" : '';

            $query->where(function ($q) use ($term, $escapeClause) {
                $q->whereRaw("LOWER(no_rm) LIKE ?{$escapeClause}", [$term])
                    ->orWhereRaw("LOWER(nama_pasien) LIKE ?{$escapeClause}", [$term]);
            });
        }

        return $query;
    }

    /**
     * Scope to eagerly compute count of visits sharing the same SEP without N+1.
     */
    public function scopeWithSepBersamaCount($query)
    {
        if (empty($query->getQuery()->columns)) {
            $query->select('kunjungan.*');
        }

        $sepEfektifK2 = self::sepEfektifRawSql('k2');

        return $query->selectSub(function ($q) use ($sepEfektifK2) {
            $q->from('kunjungan as k2')
                ->selectRaw('count(*)')
                ->whereColumn('k2.no_sep', 'kunjungan.no_sep')
                ->whereRaw("{$sepEfektifK2} = 'valid'");
        }, 'sep_kunjungan_count');
    }

    public function jenisLayanan(): BelongsTo
    {
        return $this->belongsTo(JenisLayanan::class, 'jenis_layanan_id');
    }

    public function potensiPending(): BelongsTo
    {
        return $this->belongsTo(PotensiPending::class, 'potensi_pending_id');
    }

    public function statusKendala(): BelongsTo
    {
        return $this->belongsTo(StatusKendala::class, 'status_kendala_id');
    }

    public function statusKlaim(): BelongsTo
    {
        return $this->belongsTo(StatusKlaim::class, 'status_klaim_id');
    }

    public function statusKlaimSebelumGabung(): BelongsTo
    {
        return $this->belongsTo(StatusKlaim::class, 'status_klaim_sebelum_gabung_id');
    }

    public function potensiPendingSebelumGabung(): BelongsTo
    {
        return $this->belongsTo(PotensiPending::class, 'potensi_pending_sebelum_gabung_id');
    }

    public function subKategoriSebelumGabung(): BelongsTo
    {
        return $this->belongsTo(SubKategori::class, 'sub_kategori_sebelum_gabung_id');
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function diinputOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diinput_oleh_id');
    }

    public function kelompokTagihan(): BelongsTo
    {
        return $this->belongsTo(KelompokTagihan::class, 'kelompok_id');
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function subKategori(): BelongsTo
    {
        return $this->belongsTo(SubKategori::class, 'sub_kategori_id');
    }

    public function sepOverrideOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sep_override_oleh');
    }

    public function pemberitahuanRencana(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PemberitahuanRencana::class, 'kunjungan_rencana_id');
    }

    /**
     * Accessor for effective SEP classification considering override.
     */
    public function getSepEfektifAttribute(): string
    {
        return match ($this->sep_override_status) {
            'rawat_inap_dikecualikan' => 'rawat_inap',
            'valid_manual' => 'valid',
            default => $this->sep_jenis ?? 'tidak_valid',
        };
    }

    /**
     * Accessor to indicate if SEP has been marked/overridden by PIC.
     */
    public function getSepDitandaiAttribute(): bool
    {
        return ! empty($this->sep_override_status);
    }

    /**
     * Portable ANSI SQL expression for effective SEP classification.
     */
    public static function sepEfektifRawSql(string $table = ''): string
    {
        $p = $table !== '' ? rtrim($table, '.') . '.' : '';
        return "CASE WHEN {$p}sep_override_status = 'rawat_inap_dikecualikan' THEN 'rawat_inap' WHEN {$p}sep_override_status = 'valid_manual' THEN 'valid' ELSE {$p}sep_jenis END";
    }

    /**
     * Scope query matching the effective SEP classification.
     */
    public function scopeWhereSepEfektif($query, string $jenis, string $table = '')
    {
        return $query->whereRaw(self::sepEfektifRawSql($table) . ' = ?', [$jenis]);
    }
}
