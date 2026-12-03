<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AgentController extends Controller
{
    public function index(Request $request)
    {
        $query = Agent::with('organization:id,name');

        if ($request->filled('organization_id')) {
            $query->where('organization_id', $request->integer('organization_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('direction')) {
            $query->where('direction', $request->string('direction'));
        }
        if ($request->filled('call_type')) {
            $query->where('call_type', $request->string('call_type'));
        }
        if ($search = $request->string('search')->toString()) {
            $query->where('name', 'like', "%{$search}%");
        }

        return $query->orderByDesc('created_at')->paginate($request->integer('per_page', 15));
    }

    public function show(Agent $agent)
    {
        return response()->json($agent->load('organization:id,name'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'organization_id' => 'required|exists:organizations,id',
            'name' => 'required|string|max:255',
            'phone_number' => 'nullable|string|max:30',
            'voice' => 'nullable|string|max:100',
            'languages' => 'nullable|array',
            'languages.*' => 'string|max:10',
            'direction' => 'in:inbound,outbound',
            'call_type' => 'in:sip,web',
            'status' => 'in:active,inactive',
            'transfer_enabled' => 'boolean',
            'transfer_number' => 'nullable|string|max:30',
        ]);
        $agent = Agent::create($data);
        AuditLog::record($request->user(), 'agent.created', $agent, $data);

        return response()->json($agent->load('organization:id,name'), 201);
    }

    public function update(Request $request, Agent $agent)
    {
        $data = $request->validate([
            'organization_id' => 'sometimes|exists:organizations,id',
            'name' => 'sometimes|string|max:255',
            'phone_number' => 'nullable|string|max:30',
            'voice' => 'nullable|string|max:100',
            'languages' => 'nullable|array',
            'direction' => 'in:inbound,outbound',
            'call_type' => 'in:sip,web',
            'status' => 'in:active,inactive',
            'transfer_enabled' => 'boolean',
            'transfer_number' => 'nullable|string|max:30',
        ]);
        $agent->update($data);
        AuditLog::record($request->user(), 'agent.updated', $agent, $data);

        return response()->json($agent->load('organization:id,name'));
    }

    public function destroy(Request $request, Agent $agent)
    {
        $agent->delete();
        AuditLog::record($request->user(), 'agent.deleted', $agent);

        return response()->json(['message' => 'Agent deleted']);
    }
}
