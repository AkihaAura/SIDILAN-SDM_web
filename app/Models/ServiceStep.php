<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceStep extends Model
{
    protected $fillable = [
        'service_id',
        'post_template_id',
        'division_id',
        'step_order',
        'name',
        'instruction_text',
        'allowed_actions',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'allowed_actions' => 'array',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function postTemplate(): BelongsTo
    {
        return $this->belongsTo(ServicePostTemplate::class, 'post_template_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function ruleAssignments(): HasMany
    {
        return $this->hasMany(ServiceRuleAssignment::class, 'service_step_id');
    }

    public function stepStates(): HasMany
    {
        return $this->hasMany(SubmissionStepState::class);
    }
}