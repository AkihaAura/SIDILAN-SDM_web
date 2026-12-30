<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Division extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
        'active_user_id',
        'active_session_id',
        'active_since',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'active_since' => 'datetime',
        ];
    }

    public function activeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'active_user_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ServiceStep::class);
    }

    public function stepStates(): HasMany
    {
        return $this->hasMany(SubmissionStepState::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function hasActiveSession(): bool
    {
        return !is_null($this->active_user_id) && !is_null($this->active_session_id);
    }
}