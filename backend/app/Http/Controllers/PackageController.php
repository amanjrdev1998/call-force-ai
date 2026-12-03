<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Package;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    public function index(Request $request)
    {
        $query = Package::withCount('payments');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $query->orderBy('price')->paginate($request->integer('per_page', 15));
    }

    public function show(Package $package)
    {
        return response()->json($package);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'credits' => 'required|integer|min:0',
            'status' => 'in:active,inactive',
        ]);
        $package = Package::create($data);
        AuditLog::record($request->user(), 'package.created', $package, $data);

        return response()->json($package, 201);
    }

    public function update(Request $request, Package $package)
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'price' => 'sometimes|numeric|min:0',
            'credits' => 'sometimes|integer|min:0',
            'status' => 'in:active,inactive',
        ]);
        $package->update($data);
        AuditLog::record($request->user(), 'package.updated', $package, $data);

        return response()->json($package);
    }

    public function destroy(Request $request, Package $package)
    {
        $package->delete();
        AuditLog::record($request->user(), 'package.deleted', $package);

        return response()->json(['message' => 'Package deleted']);
    }

    /** GET /api/packages/{package}/purchases — purchase history. */
    public function purchases(Request $request, Package $package)
    {
        return $package->payments()->with('organization:id,name')
            ->orderByDesc('created_at')->paginate($request->integer('per_page', 15));
    }
}
