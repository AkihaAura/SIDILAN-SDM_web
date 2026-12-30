<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServicePostTemplate extends Model
{
    protected $fillable = [
        'code',
        'name',
        'default_division_id',
        'default_instruction',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function defaultDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'default_division_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ServiceStep::class, 'post_template_id');
    }
}