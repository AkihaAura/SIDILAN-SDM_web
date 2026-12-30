<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\JsonResponse;

class ServiceController extends Controller
{
    public function index(): JsonResponse
    {
        $services = Service::query()
            ->where('status', 'active')
            ->with([
                'steps' => fn ($q) => $q->with('division:id,code,name')->orderBy('step_order'),
                'ruleAssignments' => fn ($q) => $q->with('rule:id,code,name,type,default_config_json'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service) => [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'description' => $service->description,
                'version' => $service->version,
                'status' => $service->status,
                'steps' => $service->steps->map(fn ($step) => [
                    'id' => $step->id,
                    'step_order' => $step->step_order,
                    'name' => $step->name,
                    'instruction_text' => $step->instruction_text,
                    'allowed_actions' => $step->allowed_actions,
                    'division' => $step->division ? [
                        'id' => $step->division->id,
                        'code' => $step->division->code,
                        'name' => $step->division->name,
                    ] : null,
                ])->values(),
                'rules' => $service->ruleAssignments->map(fn ($assignment) => [
                    'id' => $assignment->id,
                    'service_step_id' => $assignment->service_step_id,
                    'rule_code' => $assignment->rule?->code,
                    'rule_name' => $assignment->rule?->name,
                    'rule_type' => $assignment->rule?->type,
                    'is_required' => $assignment->is_required,
                    'config' => $assignment->effectiveConfig(),
                ])->values(),
            ]);

        return response()->json([
            'data' => $services,
        ]);
    }
}
