<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditLog::with('user:id,name,email');
        if ($request->filled('action')) {
            $query->where('action', 'like', '%' . $request->string('action') . '%');
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        return $query->orderByDesc('created_at')->paginate($request->integer('per_page', 25));
    }
}
