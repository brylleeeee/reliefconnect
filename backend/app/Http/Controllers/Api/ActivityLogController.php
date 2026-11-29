<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;

/** Municipal Administrator: the audit trail of every change made in the system, newest first. */
class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'role' => ['nullable', 'in:municipal_admin,barangay_admin,distribution_personnel,resident'],
            'barangay_id' => ['nullable', 'integer', 'exists:barangays,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $page = ActivityLog::query()
            ->with('barangay:id,name')
            ->when($f['role'] ?? null, fn ($q, $v) => $q->where('role', $v))
            ->when($f['barangay_id'] ?? null, fn ($q, $v) => $q->where('barangay_id', $v))
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('user_name', 'like', "%$s%")
                ->orWhere('description', 'like', "%$s%")))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();

        $page->getCollection()->transform(fn (ActivityLog $l) => [
            'id' => $l->id,
            'at' => $l->created_at,
            'user' => $l->user_name,
            'role' => $l->role,
            'barangay' => $l->barangay?->name,
            'action' => $l->action,
            'description' => $l->description,
            'ip_address' => $l->ip_address,
        ]);

        return response()->json($page);
    }
}
