<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Organization;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    /** GET /api/organizations — server-side pagination + filters. */
    public function index(Request $request)
    {
        $query = Organization::withCount('agents');

        if ($search = $request->string('search')->toString()) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->date('to'));
        }
        foreach (['has_sms', 'has_call_transfer', 'has_caller_memory'] as $flag) {
            if ($request->filled($flag)) {
                $query->where($flag, $request->boolean($flag));
            }
        }

        return $query->orderByDesc('created_at')->paginate($request->integer('per_page', 15));
    }

    public function show(Organization $organization)
    {
        // Eager load: agents + latest transactions, no N+1.
        $organization->loadCount('agents');
        $agents = $organization->agents()->orderBy('name')->get();
        $transactions = $organization->callTransactions()->with('agent:id,name')
            ->orderByDesc('called_at')->paginate(15);

        return response()->json([
            'organization' => $organization,
            'agents' => $agents,
            'transactions' => $transactions,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:organizations,email',
            'phone' => 'nullable|string|max:30',
            'status' => 'in:active,inactive',
            'has_sms' => 'boolean', 'has_call_transfer' => 'boolean', 'has_caller_memory' => 'boolean',
        ]);
        $org = Organization::create($data);
        AuditLog::record($request->user(), 'organization.created', $org, $data);

        return response()->json($org, 201);
    }

    public function update(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:organizations,email,' . $organization->id,
            'phone' => 'nullable|string|max:30',
            'status' => 'in:active,inactive',
            'has_sms' => 'boolean', 'has_call_transfer' => 'boolean', 'has_caller_memory' => 'boolean',
        ]);
        $organization->update($data);
        AuditLog::record($request->user(), 'organization.updated', $organization, $data);

        return response()->json($organization);
    }

    public function destroy(Request $request, Organization $organization)
    {
        $organization->delete(); // soft delete
        AuditLog::record($request->user(), 'organization.deleted', $organization);

        return response()->json(['message' => 'Organization deleted']);
    }

    public function activate(Request $request, Organization $organization)
    {
        $organization->update(['status' => 'active']);
        AuditLog::record($request->user(), 'organization.activated', $organization);

        return response()->json($organization);
    }

    public function deactivate(Request $request, Organization $organization)
    {
        $organization->update(['status' => 'inactive']);
        AuditLog::record($request->user(), 'organization.deactivated', $organization);

        return response()->json($organization);
    }

    /** POST /api/organizations/bulk {action: activate|deactivate|delete, ids: []} */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:activate,deactivate,delete',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:organizations,id',
        ]);
        $query = Organization::whereIn('id', $data['ids']);
        $count = $query->count(); // count BEFORE the action (delete would read 0 after)
        match ($data['action']) {
            'activate' => $query->update(['status' => 'active']),
            'deactivate' => $query->update(['status' => 'inactive']),
            'delete' => $query->delete(),
        };
        AuditLog::record($request->user(), 'organization.bulk.' . $data['action'], null, ['ids' => $data['ids']]);

        return response()->json(['message' => "Bulk {$data['action']} applied", 'count' => $count]);
    }

    /** GET /api/organizations/export — CSV download (streamed, chunked). */
    public function export(Request $request)
    {
        $filename = 'organizations-' . now()->format('Y-m-d') . '.csv';
        $headers = ['Content-Type' => 'text/csv', 'Content-Disposition' => "attachment; filename=\"{$filename}\""];

        return response()->stream(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'name', 'email', 'phone', 'status', 'has_sms', 'has_call_transfer', 'has_caller_memory', 'wallet_balance', 'created_at']);
            Organization::orderBy('id')->chunk(500, function ($orgs) use ($out) {
                foreach ($orgs as $o) {
                    fputcsv($out, [$o->id, $o->name, $o->email, $o->phone, $o->status,
                        (int) $o->has_sms, (int) $o->has_call_transfer, (int) $o->has_caller_memory,
                        $o->wallet_balance, $o->created_at]);
                }
            });
            fclose($out);
        }, 200, $headers);
    }
}
