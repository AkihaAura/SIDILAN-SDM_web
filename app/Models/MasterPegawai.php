<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MasterPegawai extends Model
{
    protected $table = 'master_pegawai';

    protected $fillable = [
        'nip',
        'nama',
        'satker_id',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'agama',
        'gol_ruang',
        'tmt_golongan',
        'jabatan',
        'tmt_jabatan',
        'mk_tahun',
        'mk_bulan',
        'pendidikan',
        'tahun_lulus',
        'tingkat_ijazah',
        'tmt_pensiun',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'tmt_golongan' => 'date',
            'tmt_jabatan' => 'date',
            'tmt_pensiun' => 'date',
        ];
    }

    public function satker(): BelongsTo
    {
        return $this->belongsTo(Satker::class, 'satker_id');
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'master_pegawai_id');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(DataChangeRequest::class, 'master_pegawai_id');
    }
}