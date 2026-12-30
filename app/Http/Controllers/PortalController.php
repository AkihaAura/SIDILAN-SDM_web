<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainActionException;
use App\Models\Service;
use App\Models\Submission;
use App\Services\WorkflowEngineService;
use App\Support\PrivateAttachmentResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalController extends Controller
{
    public function __construct(
        private readonly WorkflowEngineService $workflowEngine
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $services = Service::query()
            ->where('status', 'active')
            ->with(['steps' => fn ($q) => $q->with('division')->orderBy('step_order')])
            ->orderBy('name')
            ->get();

        $submissions = Submission::query()
            ->where('user_id', $user->id)
            ->with([
                'service',
                'currentStep.division',
                'stepStates' => fn ($q) => $q->with(['division', 'claimedBy', 'step'])->orderBy('step_order'),
            ])
            ->latest()
            ->get();

        return view('portal.index', [
            'user' => $user,
            'services' => $services,
            'submissions' => $submissions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'exists:services,id'],
            'judul' => ['required', 'string', 'max:255'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $service = Service::query()->findOrFail($validated['service_id']);

        $payload = array_filter([
            'judul' => $validated['judul'],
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

            return back()->withInput()->withErrors(['workflow' => $e->getMessage()]);
        }

        return redirect()
            ->route('portal.index')
            ->with('status', "Pengajuan berhasil dikirim dengan nomor tiket {$submission->ticket_number}.");
    }

    public function downloadAttachment(Request $request, Submission $submission, int $index): StreamedResponse
    {
        if ($submission->user_id !== $request->user()->id) {
            abort(403, 'Anda tidak berhak mengunduh lampiran tiket ini.');
        }

        return PrivateAttachmentResponse::download($submission->attachments_json, $index);
    }
}
