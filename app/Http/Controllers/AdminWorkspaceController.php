<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainActionException;
use App\Models\Submission;
use App\Services\WorkflowEngineService;
use App\Support\PrivateAttachmentResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminWorkspaceController extends Controller
{
    public function __construct(
        private readonly WorkflowEngineService $workflowEngine
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user()->load('division');
        $divisionId = $user->division_id;

        $activeQueue = Submission::query()
            ->whereHas('stepStates', function ($q) use ($divisionId) {
                $q->where('division_id', $divisionId)->where('status', 'active');
            })
            ->with([
                'service',
                'applicant',
                'currentStep.division',
                'stepStates' => fn ($q) => $q->with(['division', 'claimedBy', 'step'])->orderBy('step_order'),
            ])
            ->latest()
            ->get();

        $divisionHistory = Submission::query()
            ->whereHas('stepStates', fn ($q) => $q->where('division_id', $divisionId))
            ->whereDoesntHave('stepStates', function ($q) use ($divisionId) {
                $q->where('division_id', $divisionId)->where('status', 'active');
            })
            ->with([
                'service',
                'applicant',
                'currentStep.division',
                'stepStates' => fn ($q) => $q->with(['division', 'claimedBy', 'step'])->orderBy('step_order'),
            ])
            ->latest()
            ->get();

        return view('admin.workspace', [
            'user' => $user,
            'division' => $user->division,
            'sessionId' => $request->session()->getId(),
            'activeQueue' => $activeQueue,
            'divisionHistory' => $divisionHistory,
        ]);
    }

    public function claim(Request $request, Submission $submission): RedirectResponse
    {
        try {
            $this->workflowEngine->claimStep($request->user(), $submission);
        } catch (DomainActionException $e) {
            return back()->withErrors(['workflow' => $e->getMessage()]);
        }

        return back()->with('status', "Tiket {$submission->ticket_number} berhasil diklaim.");
    }

    public function approve(Request $request, Submission $submission): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $newAttachments = [];
        $updatedAttachments = null;

        if ($request->hasFile('attachments')) {
            $existing = $submission->attachments_json ?? [];
            foreach ($request->file('attachments') as $file) {
                $path = Storage::disk('local')->putFile('submissions/' . now()->format('Y/m'), $file);
                $newAttachments[] = [
                    'name' => $file->getClientOriginalName(),
                    'path' => $path,
                    'disk' => 'local',
                    'mime' => $file->getClientMimeType(),
                    'size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                    'uploaded_at' => now()->toIso8601String(),
                ];
            }
            $updatedAttachments = array_merge($existing, $newAttachments);
        }

        try {
            $this->workflowEngine->approveStep(
                $request->user(),
                $submission,
                $updatedAttachments,
                $validated['notes'] ?? null
            );
        } catch (DomainActionException $e) {
            foreach ($newAttachments as $att) {
                Storage::disk($att['disk'])->delete($att['path']);
            }

            return back()->withErrors(['workflow' => $e->getMessage()]);
        }

        return back()->with('status', "Pos aktif tiket {$submission->ticket_number} berhasil disetujui.");
    }

    public function reject(Request $request, Submission $submission): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $this->workflowEngine->rejectStep($request->user(), $submission, $validated['notes']);
        } catch (DomainActionException $e) {
            return back()->withErrors(['workflow' => $e->getMessage()]);
        }

        return back()->with('status', "Tiket {$submission->ticket_number} telah ditolak.");
    }

    public function downloadAttachment(Request $request, Submission $submission, int $index): StreamedResponse
    {
        $user = $request->user();

        if (!$user->isSuperAdmin()) {
            if (!$user->isDivisionAdmin() || !$user->division_id) {
                abort(403, 'Anda tidak berhak mengunduh lampiran tiket ini.');
            }

            $isInvolved = $submission->stepStates()
                ->where('division_id', $user->division_id)
                ->exists();

            $isCurrentDivision = $submission->currentStep()
                ->where('division_id', $user->division_id)
                ->exists();

            if (!$isInvolved && !$isCurrentDivision) {
                abort(403, 'Anda tidak berhak mengunduh lampiran tiket di luar divisi Anda.');
            }
        }

        return PrivateAttachmentResponse::download($submission->attachments_json, $index);
    }
}
