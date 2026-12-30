<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Satker extends Model
{
    protected $fillable = ['nama_satker'];

    public function pegawais(): HasMany
    {
        return $this->hasMany(MasterPegawai::class, 'satker_id');
    }
}