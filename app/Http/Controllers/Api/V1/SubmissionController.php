<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Submission;
use App\Services\WorkflowEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SubmissionController extends Controller
{
    public function __construct(
        private readonly WorkflowEngineService $workflowEngine
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $submissions = Submission::query()
            ->where('user_id', $request->user()->id)
            ->with([
                'service:id,code,name,version',
                'currentStep.division:id,code,name',
                'stepStates' => fn ($q) => $q->with(['division:id,code,name', 'step:id,name,instruction_text'])->orderBy('step_order'),
            ])
            ->latest()
            ->get()
            ->map(fn (Submission $submission) => $this->formatSubmission($submission));

        return response()->json([
            'data' => $submissions,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'exists:services,id'],
            'payload' => ['nullable', 'array'],
            'judul' => ['nullable', 'string', 'max:255'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $service = Service::query()->findOrFail($validated['service_id']);

        $payload = $validated['payload'] ?? array_filter([
            'judul' => $validated['judul'] ?? null,
            'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
            'keterangan' => $validated['keterangan'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $attachments = [];
        foreach ($request->file('attachments', []) as $file) {
            $path = Storage::disk('local')->putFile('submissions/' . now()->format('Y/m'), $file);
            $attachments[] = [
                'name' => $file->getClientOriginalName(),
                'path' => $path,
                'disk' => 'local',
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
                'uploaded_at' => now()->toIso8601String(),
            ];
        }

        try {
            $submission = $this->workflowEngine->createAndSubmit(
                $request->user(),
                $service,
                $payload,
                $attachments
            );
        } catch (DomainActionException $e) {
            foreach ($attachments as $att) {
                Storage::disk($att['disk'])->delete($att['path']);
            }

            throw $e;
        }

        $submission->load([
            'service:id,code,name,version',
            'currentStep.division:id,code,name',
            'stepStates.division:id,code,name',
            'stepStates.step:id,name,instruction_text',
            'auditLogs',
        ]);

        return response()->json([
            'message' => 'Pengajuan berhasil dikirim.',
            'data' => $this->formatSubmission($submission, includeLogs: true),
        ], 201);
    }

    public function show(Request $request, string $ticketNumber): JsonResponse
    {
        $submission = Submission::query()
            ->where('ticket_number', $ticketNumber)
            ->where('user_id', $request->user()->id)
            ->with([
                'service:id,code,name,version',
                'currentStep.division:id,code,name',
                'stepStates' => fn ($q) => $q->with(['division:id,code,name', 'step:id,name,instruction_text', 'claimedBy:id,name'])->orderBy('step_order'),
                'auditLogs' => fn ($q) => $q->with(['actor:id,name', 'division:id,code,name'])->latest(),
            ])
            ->first();

        if (!$submission) {
            return response()->json([
                'message' => 'Tiket pengajuan tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'data' => $this->formatSubmission($submission, includeLogs: true),
        ]);
    }

    private function formatSubmission(Submission $submission, bool $includeLogs = false): array
    {
        $data = [
            'id' => $submission->id,
            'ticket_number' => $submission->ticket_number,
            'status' => $submission->status,
            'service_version' => $submission->service_version,
            'service' => $submission->service ? [
                'id' => $submission->service->id,
                'code' => $submission->service->code,
                'name' => $submission->service->name,
            ] : null,
            'payload' => $submission->payload_json ?? [],
            'attachments' => collect($submission->attachments_json ?? [])->map(fn ($att, $index) => [
                'index' => $index,
                'name' => $att['name'] ?? null,
                'mime' => $att['mime'] ?? null,
                'size' => $att['size'] ?? null,
                'uploaded_at' => $att['uploaded_at'] ?? null,
            ])->values(),
            'current_step' => $submission->currentStep ? [
                'id' => $submission->currentStep->id,
                'step_order' => $submission->currentStep->step_order,
                'name' => $submission->currentStep->name,
                'division' => $submission->currentStep->division ? [
                    'id' => $submission->currentStep->division->id,
                    'code' => $submission->currentStep->division->code,
                    'name' => $submission->currentStep->division->name,
                ] : null,
            ] : null,
            'step_states' => $submission->stepStates->map(fn ($state) => [
                'step_order' => $state->step_order,
                'step_name' => $state->step?->name,
                'status' => $state->status,
                'division' => $state->division ? [
                    'id' => $state->division->id,
                    'code' => $state->division->code,
                    'name' => $state->division->name,
                ] : null,
                'notes' => $state->notes,
                'unlocked_at' => $state->unlocked_at?->toIso8601String(),
                'completed_at' => $state->completed_at?->toIso8601String(),
            ])->values(),
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'completed_at' => $submission->completed_at?->toIso8601String(),
        ];

        if ($includeLogs) {
            $data['audit_logs'] = $submission->auditLogs->map(fn ($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'status_from' => $log->status_from,
                'status_to' => $log->status_to,
                'notes' => $log->notes,
                'actor' => $log->actor?->name,
                'division' => $log->division?->name,
                'updated_at' => $log->updated_at?->toIso8601String(),
            ])->values();
        }

        return $data;
    }
}
