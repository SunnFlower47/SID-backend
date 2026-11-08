<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class SuratType extends Model
{
    use HasFactory, LogsActivity;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'nama',
        'kode',
        'deskripsi',
        'persyaratan',
        'has_template',
        'has_multi_template',
        'template_code',
        'file_template',
        'icon',
        'color',
        'is_active',
        'is_public',
        'form_json',
    ];

    protected $casts = [
        'has_template' => 'boolean',
        'has_multi_template' => 'boolean',
        'is_active' => 'boolean',
        'is_public' => 'boolean',
        'form_json' => 'array',
    ];

    /**
     * Get the activity log options for the model.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['id', 'nama', 'persyaratan', 'has_template', 'template_code', 'is_active', 'is_public'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get the sub-templates associated with this letter type.
     */
    public function templates()
    {
        return $this->hasMany(SuratTypeTemplate::class, 'surat_type_id')->orderBy('urutan');
    }
}
