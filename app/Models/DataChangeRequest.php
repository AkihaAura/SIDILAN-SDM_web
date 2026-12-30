<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataChangeRequest extends Model
{
    protected $fillable = [
        'master_pegawai_id',
        'data_lama',
        'data_usulan',
        'catatan_pemohon',
        'status',
        'reviewed_by',
        'catatan_admin',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'data_lama' => 'array',
            'data_usulan' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(MasterPegawai::class, 'master_pegawai_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}