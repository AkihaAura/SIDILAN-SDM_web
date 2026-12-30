<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceRule extends Model
{
    protected $fillable = [
        'code',
        'name',
        'type',
        'default_config_json',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_config_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ServiceRuleAssignment::class);
    }
}