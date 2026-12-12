<?php

namespace App\Models;

use App\Traits\HasWilayahLabels;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class KartuKeluarga extends Model
{
    use HasFactory, HasWilayahLabels, LogsActivity, SoftDeletes;

    protected $fillable = [
        'nkk',
        'nama_kepala_keluarga',
        'nik_kepala_keluarga',
        'alamat',
        'tempat_dikeluarkan',
        'tanggal_dikeluarkan',
        'rt_id',
        'rw_id',
        'dusun_id',
        'jumlah_anggota',
        'anggota_aktif',
        'anggota_mutasi',
        'anggota_meninggal',
        'anggota_pindah',
        'anggota_pisah_kk',
        // Kolom fitur KK Bermasalah
        'status_kk',
        'mutasi_penyebab_id',
        'kk_sementara_id',
        'kk_bermasalah_sejak',
        'catatan_bermasalah',
        'history_nkk',
    ];

    protected $casts = [
        'kk_bermasalah_sejak' => 'datetime',
        'rt_id' => 'integer',
        'rw_id' => 'integer',
        'dusun_id' => 'integer',
        'kk_sementara_id' => 'integer',
        'mutasi_penyebab_id' => 'integer',
        'history_nkk' => 'array',
    ];

    protected $appends = ['rt_label', 'rw_label', 'dusun_label'];

    // =========================================================
    // RELATIONS - WILAYAH MASTER
    // =========================================================

    public function rtMaster(): BelongsTo
    {
        return $this->belongsTo(Rt::class, 'rt_id');
    }

    public function rwMaster(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function dusunMaster(): BelongsTo
    {
        return $this->belongsTo(Dusun::class, 'dusun_id');
    }

    /**
     * Scope for Eager Loading Wilayah Master (High Performance)
     */
    public function scopeWithWilayah($query)
    {
        return $query->with(['rtMaster', 'rwMaster', 'dusunMaster']);
    }

    // =========================================================
    // RELATIONS — existing
    // =========================================================

    /**
     * Get the penduduks for the kartu keluarga.
     */
    public function penduduks(): HasMany
    {
        return $this->hasMany(Penduduk::class, 'kartu_keluarga_id');
    }

    /**
     * Get the active penduduks (not soft-deleted).
     */
    public function anggotaAktif(): HasMany
    {
        return $this->penduduks()->whereNull('deleted_at');
    }

    // =========================================================
    // RELATIONS — KK Bermasalah
    // =========================================================

    /**
     * Mutasi yang menjadi penyebab KK bermasalah.
     * Disimpan langsung oleh MutasiObserver saat flagging — 100% akurat.
     */
    public function mutasiPenyebab(): BelongsTo
    {
        return $this->belongsTo(Mutasi::class, 'mutasi_penyebab_id');
    }

    /**
     * Penduduk yang ditunjuk sebagai Kepala Keluarga sementara.
     */
    public function kkSementara(): BelongsTo
    {
        return $this->belongsTo(Penduduk::class, 'kk_sementara_id');
    }

    // =========================================================
    // SCOPES — KK Bermasalah
    // =========================================================

    /**
     * KK yang memiliki masalah (bermasalah atau bermasalah_sementara).
     * Menggantikan query lama: anggota_aktif > 0 AND anggota_mutasi > 0
     */
    public function scopeBermasalah($query)
    {
        return $query->whereIn('status_kk', ['bermasalah', 'bermasalah_sementara']);
    }

    /**
     * KK yang sudah diselesaikan secara permanen.
     */
    public function scopeResolved($query)
    {
        return $query->where('status_kk', 'resolved');
    }

    /**
     * KK yang statusnya normal (tidak bermasalah).
     */
    public function scopeNormal($query)
    {
        return $query->where('status_kk', 'normal');
    }

    // =========================================================
    // HELPERS
    // =========================================================

    /**
     * Berapa hari KK sudah bermasalah.
     */
    public function harisBermasalah(): ?int
    {
        if (! $this->kk_bermasalah_sejak) {
            return null;
        }

        return (int) $this->kk_bermasalah_sejak->diffInDays(now());
    }

    /**
     * Apakah KK ini sedang bermasalah (belum diselesaikan).
     */
    public function isBermasalah(): bool
    {
        return in_array($this->status_kk, ['bermasalah', 'bermasalah_sementara']);
    }

    /**
     * Get the activity log options for the model.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
