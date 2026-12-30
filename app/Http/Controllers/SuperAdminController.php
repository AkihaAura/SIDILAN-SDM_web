<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Service;
use App\Models\ServicePostTemplate;
use App\Models\ServiceRule;
use App\Models\ServiceRuleAssignment;
use App\Models\ServiceStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function index(): View
    {
        $services = Service::query()
            ->with([
                'steps' => fn ($q) => $q->with(['division', 'postTemplate'])->orderBy('step_order'),
                'ruleAssignments' => fn ($q) => $q->with(['rule', 'step'])->orderBy('id'),
            ])
            ->withCount('submissions')
            ->orderBy('name')
            ->get();

        $divisions = Division::query()->orderBy('name')->get();
        $postTemplates = ServicePostTemplate::query()->with('defaultDivision')->where('is_active', true)->orderBy('name')->get();
        $rules = ServiceRule::query()->where('is_active', true)->orderBy('code')->get();
        $auditLogs = AuditLog::query()
            ->with(['submission', 'step', 'actor', 'division'])
            ->latest()
            ->limit(50)
            ->get();

        return view('super-admin.index', compact(
            'services',
            'divisions',
            'postTemplates',
            'rules',
            'auditLogs'
        ));
    }

    public function storeService(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:services,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:draft,active,inactive'],
        ]);

        $validated['code'] = Str::upper(trim($validated['code']));
        $validated['version'] = 1;
        $validated['is_locked_after_use'] = false;
        $validated['created_by'] = $request->user()->id;

        Service::create($validated);

        return back()->with('status', "Layanan {$validated['name']} berhasil ditambahkan.");
    }

    public function updateService(Request $request, Service $service): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:draft,active,inactive'],
        ]);

        $service->update($validated);

        return back()->with('status', "Layanan {$service->name} berhasil diperbarui.");
    }

    public function destroyService(Service $service): RedirectResponse
    {
        if ($service->is_locked_after_use || $service->submissions()->exists()) {
            return back()->withErrors([
                'service' => "Layanan {$service->name} sudah digunakan oleh tiket dan terkunci. Ubah status menjadi inactive atau buat versi baru.",
            ]);
        }

        $name = $service->name;
        $service->delete();

        return back()->with('status', "Layanan {$name} berhasil dihapus.");
    }

    public function newVersion(Request $request, Service $service): RedirectResponse
    {
        $newService = DB::transaction(function () use ($request, $service): Service {
            $nextVersion = $service->version + 1;
            $baseCode = preg_replace('/_V\d+$/', '', $service->code);
            $newCode = Str::limit($baseCode, 42, '') . '_V' . $nextVersion;

            while (Service::query()->where('code', $newCode)->exists()) {
                $nextVersion++;
                $newCode = Str::limit($baseCode, 42, '') . '_V' . $nextVersion;
            }

            $clone = Service::create([
                'code' => $newCode,
                'name' => $service->name,
                'description' => $service->description,
                'status' => 'draft',
                'version' => $nextVersion,
                'is_locked_after_use' => false,
                'created_by' => $request->user()->id,
            ]);

            $stepMap = [];
            foreach ($service->steps()->orderBy('step_order')->get() as $step) {
                $clonedStep = ServiceStep::create([
                    'service_id' => $clone->id,
                    'post_template_id' => $step->post_template_id,
                    'division_id' => $step->division_id,
                    'step_order' => $step->step_order,
                    'name' => $step->name,
                    'instruction_text' => $step->instruction_text,
                    'allowed_actions' => $step->allowed_actions,
                ]);
                $stepMap[$step->id] = $clonedStep->id;
            }

            foreach ($service->ruleAssignments()->get() as $assignment) {
                ServiceRuleAssignment::create([
                    'service_id' => $clone->id,
                    'service_step_id' => $assignment->service_step_id ? ($stepMap[$assignment->service_step_id] ?? null) : null,
                    'service_rule_id' => $assignment->service_rule_id,
                    'config_override_json' => $assignment->config_override_json,
                    'is_required' => $assignment->is_required,
                ]);
            }

            return $clone;
        });

        return back()->with('status', "Versi baru {$newService->code} (v{$newService->version}) berhasil dibuat sebagai draft.");
    }

    public function storeStep(Request $request, Service $service): RedirectResponse
    {
        if ($service->is_locked_after_use) {
            return back()->withErrors([
                'step' => "Layanan {$service->name} terkunci karena sudah dipakai tiket. Buat versi baru terlebih dahulu.",
            ]);
        }

        $validated = $request->validate([
            'step_order' => ['required', 'integer', 'min:1'],
            'division_id' => ['required', 'exists:divisions,id'],
            'post_template_id' => ['nullable', 'exists:service_post_templates,id'],
            'name' => ['required', 'string', 'max:255'],
            'instruction_text' => ['nullable', 'string', 'max:2000'],
            'allowed_actions' => ['nullable', 'array'],
            'allowed_actions.*' => ['in:verify,approve,reject,return'],
        ]);

        if ($service->steps()->where('step_order', $validated['step_order'])->exists()) {
            return back()->withErrors([
                'step' => "Urutan pos {$validated['step_order']} sudah ada pada layanan {$service->name}.",
            ]);
        }

        $service->steps()->create([
            'step_order' => $validated['step_order'],
            'division_id' => $validated['division_id'],
            'post_template_id' => $validated['post_template_id'] ?? null,
            'name' => $validated['name'],
            'instruction_text' => $validated['instruction_text'] ?? null,
            'allowed_actions' => $validated['allowed_actions'] ?? ['verify', 'approve', 'reject'],
        ]);

        return back()->with('status', "Pos '{$validated['name']}' berhasil ditambahkan ke {$service->name}.");
    }

    public function updateStep(Request $request, Service $service, ServiceStep $step): RedirectResponse
    {
        if ($step->service_id !== $service->id) {
            abort(404);
        }

        if ($service->is_locked_after_use) {
            return back()->withErrors([
                'step' => "Layanan {$service->name} terkunci karena sudah dipakai tiket. Buat versi baru terlebih dahulu.",
            ]);
        }

        $validated = $request->validate([
            'step_order' => ['required', 'integer', 'min:1'],
            'division_id' => ['required', 'exists:divisions,id'],
            'post_template_id' => ['nullable', 'exists:service_post_templates,id'],
            'name' => ['required', 'string', 'max:255'],
            'instruction_text' => ['nullable', 'string', 'max:2000'],
        ]);

        $duplicate = $service->steps()
            ->where('step_order', $validated['step_order'])
            ->where('id', '!=', $step->id)
            ->exists();

        if ($duplicate) {
            return back()->withErrors([
                'step' => "Urutan pos {$validated['step_order']} sudah digunakan pos lain.",
            ]);
        }

        $step->update($validated);

        return back()->with('status', "Pos '{$step->name}' berhasil diperbarui.");
    }

    public function destroyStep(Service $service, ServiceStep $step): RedirectResponse
    {
        if ($step->service_id !== $service->id) {
            abort(404);
        }

        if ($service->is_locked_after_use) {
            return back()->withErrors([
                'step' => "Layanan {$service->name} terkunci karena sudah dipakai tiket. Buat versi baru terlebih dahulu.",
            ]);
        }

        $step->delete();

        return back()->with('status', "Pos berhasil dihapus dari {$service->name}.");
    }

    public function storeRuleAssignment(Request $request, Service $service): RedirectResponse
    {
        if ($service->is_locked_after_use) {
            return back()->withErrors([
                'rule' => "Layanan {$service->name} terkunci karena sudah dipakai tiket. Buat versi baru terlebih dahulu.",
            ]);
        }

        $validated = $request->validate([
            'service_rule_id' => ['required', 'exists:service_rules,id'],
            'service_step_id' => ['nullable', 'exists:service_steps,id'],
            'config_override_json' => ['nullable', 'string'],
            'is_required' => ['nullable', 'boolean'],
        ]);

        if (!empty($validated['service_step_id'])) {
            $belongs = $service->steps()->whereKey($validated['service_step_id'])->exists();
            if (!$belongs) {
                return back()->withErrors(['rule' => 'Pos yang dipilih tidak termasuk dalam layanan ini.']);
            }
        }

        $override = null;
        if (!empty(trim($validated['config_override_json'] ?? ''))) {
            $decoded = json_decode($validated['config_override_json'], true);
            if (!is_array($decoded)) {
                return back()->withErrors(['rule' => 'Format JSON override rule tidak valid.']);
            }
            $override = $decoded;
        }

        $service->ruleAssignments()->create([
            'service_rule_id' => $validated['service_rule_id'],
            'service_step_id' => $validated['service_step_id'] ?: null,
            'config_override_json' => $override,
            'is_required' => $request->boolean('is_required'),
        ]);

        return back()->with('status', "Rule berhasil dipasang pada {$service->name}.");
    }

    public function updateRuleAssignment(Request $request, Service $service, ServiceRuleAssignment $assignment): RedirectResponse
    {
        if ($assignment->service_id !== $service->id) {
            abort(404);
        }

        if ($service->is_locked_after_use) {
            return back()->withErrors([
                'rule' => "Layanan {$service->name} terkunci karena sudah dipakai tiket. Buat versi baru terlebih dahulu.",
            ]);
        }

        $validated = $request->validate([
            'config_override_json' => ['nullable', 'string'],
            'is_required' => ['nullable', 'boolean'],
        ]);

        $override = null;
        if (!empty(trim($validated['config_override_json'] ?? ''))) {
            $decoded = json_decode($validated['config_override_json'], true);
            if (!is_array($decoded)) {
                return back()->withErrors(['rule' => 'Format JSON override rule tidak valid.']);
            }
            $override = $decoded;
        }

        $assignment->update([
            'config_override_json' => $override,
            'is_required' => $request->boolean('is_required'),
        ]);

        return back()->with('status', "Rule assignment berhasil diperbarui.");
    }

    public function destroyRuleAssignment(Service $service, ServiceRuleAssignment $assignment): RedirectResponse
    {
        if ($assignment->service_id !== $service->id) {
            abort(404);
        }

        if ($service->is_locked_after_use) {
            return back()->withErrors([
                'rule' => "Layanan {$service->name} terkunci karena sudah dipakai tiket. Buat versi baru terlebih dahulu.",
            ]);
        }

        $assignment->delete();

        return back()->with('status', "Rule assignment berhasil dihapus.");
    }
}
