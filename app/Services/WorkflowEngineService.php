<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceStep;
use App\Models\Submission;
use App\Models\SubmissionStepState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkflowEngineService
{
    /**
     * Buat & submit pengajuan baru dengan strict sequential gating:
     * hanya step_order = 1 yang berstatus 'active', sisanya 'waiting'.
     */
    public function createAndSubmit(
        User $applicant,
        Service $service,
        array $payload = [],
        array $attachments = []
    ): Submission {
        if ($service->status !== 'active') {
            throw new DomainActionException('Layanan belum aktif.', 422);
        }

        $steps = $service->steps()->with('division')->get();
        if ($steps->isEmpty()) {
            throw new DomainActionException('Layanan belum memiliki susunan pos.', 422);
        }

        return DB::transaction(function () use ($applicant, $service, $steps, $payload, $attachments): Submission {
            /** @var ServiceStep $firstStep */
            $firstStep = $steps->first();

            $submission = Submission::create([
                'ticket_number' => 'SDL-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                'service_id' => $service->id,
                'user_id' => $applicant->id,
                'service_version' => $service->version,
                'current_step_id' => $firstStep->id,
                'status' => 'in_progress',
                'payload_json' => $payload,
                'attachments_json' => $attachments,
                'submitted_at' => now(),
            ]);

            foreach ($steps as $index => $step) {
                $isFirst = $index === 0;
                SubmissionStepState::create([
                    'submission_id' => $submission->id,
                    'service_step_id' => $step->id,
                    'division_id' => $step->division_id,
                    'step_order' => $step->step_order,
                    'status' => $isFirst ? 'active' : 'waiting',
                    'unlocked_at' => $isFirst ? now() : null,
                ]);
            }

            if (!$service->is_locked_after_use) {
                $service->update(['is_locked_after_use' => true]);
            }

            AuditLog::create([
                'submission_id' => $submission->id,
                'service_step_id' => $firstStep->id,
                'actor_id' => $applicant->id,
                'division_id' => $firstStep->division_id,
                'action' => 'submitted',
                'status_from' => 'draft',
                'status_to' => 'in_progress',
                'before_snapshot' => null,
                'after_snapshot' => [
                    'attachments' => $attachments,
                    'payload' => $payload,
                ],
                'notes' => 'Pengajuan dikirim ke pos pertama.',
            ]);

            return $submission->fresh(['stepStates.division', 'currentStep.division']);
        });
    }

    /**
     * Klaim/lock tiket pada pos aktif oleh 1 pekerja divisi.
     */
    public function claimStep(User $admin, Submission $submission): SubmissionStepState
    {
        return DB::transaction(function () use ($admin, $submission): SubmissionStepState {
            $lockedSubmission = Submission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            $state = $this->resolveActiveStateForAdmin($admin, $lockedSubmission);

            if ($state->claimed_by_user_id && $state->claimed_by_user_id !== $admin->id) {
                $claimer = $state->claimedBy?->name ?? 'pekerja lain';
                throw new DomainActionException(
                    "Tiket ini sedang dikerjakan oleh {$claimer} di divisi Anda.",
                    409
                );
            }

            $before = ['claimed_by_user_id' => $state->claimed_by_user_id];

            $state->update([
                'claimed_by_user_id' => $admin->id,
                'claimed_at' => $state->claimed_at ?? now(),
            ]);

            AuditLog::create([
                'submission_id' => $lockedSubmission->id,
                'service_step_id' => $state->service_step_id,
                'actor_id' => $admin->id,
                'division_id' => $admin->division_id,
                'action' => 'claimed',
                'status_from' => $state->status,
                'status_to' => $state->status,
                'before_snapshot' => $before,
                'after_snapshot' => ['claimed_by_user_id' => $admin->id],
                'notes' => 'Pos diklaim oleh pekerja aktif.',
            ]);

            return $state->fresh(['division', 'claimedBy']);
        });
    }

    /**
     * Approve pos aktif -> geser ke pos berikutnya (atau selesai jika pos terakhir).
     * Mendukung pembaruan snapshot berkas (before/after).
     */
    public function approveStep(
        User $admin,
        Submission $submission,
        ?array $updatedAttachments = null,
        ?string $notes = null
    ): Submission {
        return DB::transaction(function () use ($admin, $submission, $updatedAttachments, $notes): Submission {
            $lockedSubmission = Submission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            $state = $this->resolveActiveStateForAdmin($admin, $lockedSubmission);
            $this->assertClaimedByAdmin($admin, $state);

            $beforeAttachments = $lockedSubmission->attachments_json ?? [];
            $afterAttachments = $updatedAttachments ?? $beforeAttachments;

            $state->update([
                'status' => 'completed',
                'notes' => $notes,
                'completed_at' => now(),
            ]);

            /** @var SubmissionStepState|null $nextState */
            $nextState = SubmissionStepState::query()
                ->where('submission_id', $lockedSubmission->id)
                ->where('step_order', '>', $state->step_order)
                ->orderBy('step_order')
                ->lockForUpdate()
                ->first();

            $submissionStatusFrom = $lockedSubmission->status;

            if ($nextState) {
                $nextState->update([
                    'status' => 'active',
                    'unlocked_at' => now(),
                ]);

                $lockedSubmission->update([
                    'current_step_id' => $nextState->service_step_id,
                    'status' => 'in_progress',
                    'attachments_json' => $afterAttachments,
                ]);
                $submissionStatusTo = 'in_progress';
            } else {
                $lockedSubmission->update([
                    'current_step_id' => null,
                    'status' => 'completed',
                    'attachments_json' => $afterAttachments,
                    'completed_at' => now(),
                ]);
                $submissionStatusTo = 'completed';
            }

            AuditLog::create([
                'submission_id' => $lockedSubmission->id,
                'service_step_id' => $state->service_step_id,
                'actor_id' => $admin->id,
                'division_id' => $admin->division_id,
                'action' => 'approved',
                'status_from' => $submissionStatusFrom,
                'status_to' => $submissionStatusTo,
                'before_snapshot' => ['attachments' => $beforeAttachments],
                'after_snapshot' => ['attachments' => $afterAttachments],
                'notes' => $notes,
            ]);

            return $lockedSubmission->fresh(['currentStep.division', 'stepStates.division']);
        });
    }

    /**
     * Reject pos aktif -> hentikan pengajuan.
     */
    public function rejectStep(User $admin, Submission $submission, string $notes): Submission
    {
        return DB::transaction(function () use ($admin, $submission, $notes): Submission {
            $lockedSubmission = Submission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            $state = $this->resolveActiveStateForAdmin($admin, $lockedSubmission);
            $this->assertClaimedByAdmin($admin, $state);

            $statusFrom = $lockedSubmission->status;
            $attachments = $lockedSubmission->attachments_json ?? [];

            $state->update([
                'status' => 'rejected',
                'notes' => $notes,
                'completed_at' => now(),
            ]);

            $lockedSubmission->update([
                'status' => 'rejected',
                'completed_at' => now(),
            ]);

            AuditLog::create([
                'submission_id' => $lockedSubmission->id,
                'service_step_id' => $state->service_step_id,
                'actor_id' => $admin->id,
                'division_id' => $admin->division_id,
                'action' => 'rejected',
                'status_from' => $statusFrom,
                'status_to' => 'rejected',
                'before_snapshot' => ['attachments' => $attachments],
                'after_snapshot' => ['attachments' => $attachments],
                'notes' => $notes,
            ]);

            return $lockedSubmission->fresh(['currentStep.division', 'stepStates.division']);
        });
    }

    private function resolveActiveStateForAdmin(User $admin, Submission $submission): SubmissionStepState
    {
        if (!$admin->isDivisionAdmin() || !$admin->division_id) {
            throw new DomainActionException('Hanya admin divisi yang berhak memproses pos.', 403);
        }

        /** @var SubmissionStepState|null $activeState */
        $activeState = SubmissionStepState::query()
            ->where('submission_id', $submission->id)
            ->where('status', 'active')
            ->with('division')
            ->lockForUpdate()
            ->first();

        if (!$activeState) {
            throw new DomainActionException('Tidak ada pos aktif pada pengajuan ini.', 409);
        }

        if ($activeState->division_id !== $admin->division_id) {
            $activeDivisionName = $activeState->division?->name ?? 'bagian lain';
            throw new DomainActionException(
                "Sedang dikerjakan oleh bagian {$activeDivisionName}, tunggu sampai giliranmu.",
                403,
                ['active_division_id' => $activeState->division_id]
            );
        }

        return $activeState;
    }

    private function assertClaimedByAdmin(User $admin, SubmissionStepState $state): void
    {
        if ($state->claimed_by_user_id !== $admin->id) {
            throw new DomainActionException(
                'Klaim pos terlebih dahulu sebelum menyetujui atau menolak pengajuan.',
                409
            );
        }
    }
}