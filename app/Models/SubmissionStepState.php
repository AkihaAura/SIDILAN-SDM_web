<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubmissionStepState extends Model
{
    protected $fillable = [
        'submission_id',
        'service_step_id',
        'division_id',
        'step_order',
        'status',
        'claimed_by_user_id',
        'claimed_at',
        'notes',
        'unlocked_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'claimed_at' => 'datetime',
            'unlocked_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(ServiceStep::class, 'service_step_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_user_id');
    }

    public function isClaimedBy(int $userId): bool
    {
        return $this->claimed_by_user_id === $userId;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}