<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Agent\StoreAgentRequest;
use App\Http\Requests\Agent\UpdateAgentRequest;
use App\Models\Agent;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Agent::query()
            ->with('organization:id,name,slug,status')
            ->orderByDesc('id');

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('voice', 'like', "%{$search}%")
                    ->orWhereHas('organization', fn ($oq) => $oq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($direction = $request->string('direction')->trim()->value()) {
            $query->where('direction', $direction);
        }

        if ($callType = $request->string('call_type')->trim()->value()) {
            $query->where('call_type', $callType);
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function store(StoreAgentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] = $data['status'] ?? 'active';
        $data['call_transfer_enabled'] = $data['call_transfer_enabled'] ?? false;

        if (! $data['call_transfer_enabled']) {
            $data['transfer_phone_number'] = null;
        }

        $agent = Agent::create($data)->load('organization:id,name,slug,status');

        AuditLogger::log('agent.created', $agent, null, $agent->only(['organization_id', 'name', 'phone_number', 'direction', 'call_type', 'status']));

        return response()->json(['data' => $agent], 201);
    }

    public function show(Agent $agent): JsonResponse
    {
        $agent->load('organization:id,name,slug,status,email,phone_number');

        return response()->json(['data' => $agent]);
    }

    public function update(UpdateAgentRequest $request, Agent $agent): JsonResponse
    {
        $data = $request->validated();

        if (array_key_exists('call_transfer_enabled', $data) && ! $data['call_transfer_enabled']) {
            $data['transfer_phone_number'] = null;
        }

        $oldValues = $agent->only(['organization_id', 'name', 'phone_number', 'voice', 'direction', 'call_type', 'status', 'call_transfer_enabled', 'transfer_phone_number']);
        $agent->update($data);
        $agent->load('organization:id,name,slug,status');

        AuditLogger::log('agent.updated', $agent, $oldValues, $agent->only(array_keys($oldValues)));

        return response()->json(['data' => $agent]);
    }

    public function updateStatus(Request $request, Agent $agent): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $oldStatus = $agent->status;
        $agent->update(['status' => $validated['status']]);

        AuditLogger::log('agent.status_updated', $agent, ['status' => $oldStatus], ['status' => $agent->status]);

        return response()->json(['data' => $agent]);
    }

    public function destroy(Agent $agent): JsonResponse
    {
        $oldValues = $agent->only(['id', 'organization_id', 'name', 'status']);
        $agent->delete();

        AuditLogger::log('agent.deleted', $agent, $oldValues, null);

        return response()->json([
            'message' => 'AI Agent deleted successfully.',
        ]);
    }
}
