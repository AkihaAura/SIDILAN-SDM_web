<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceRuleAssignment extends Model
{
    protected $fillable = [
        'service_id',
        'service_step_id',
        'service_rule_id',
        'config_override_json',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'config_override_json' => 'array',
            'is_required' => 'boolean',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(ServiceStep::class, 'service_step_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ServiceRule::class, 'service_rule_id');
    }

    public function effectiveConfig(): array
    {
        $base = $this->rule?->default_config_json ?? [];
        $override = $this->config_override_json ?? [];

        return array_replace_recursive($base, $override);
    }
}