<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Submission extends Model
{
    protected $fillable = [
        'ticket_number',
        'service_id',
        'user_id',
        'service_version',
        'current_step_id',
        'status',
        'payload_json',
        'attachments_json',
        'submitted_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'service_version' => 'integer',
            'payload_json' => 'array',
            'attachments_json' => 'array',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function currentStep(): BelongsTo
    {
        return $this->belongsTo(ServiceStep::class, 'current_step_id');
    }

    public function stepStates(): HasMany
    {
        return $this->hasMany(SubmissionStepState::class)->orderBy('step_order');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class)->latest();
    }
}