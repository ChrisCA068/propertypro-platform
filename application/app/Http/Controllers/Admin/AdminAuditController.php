<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminAuditController extends Controller
{
    /**
     * Display the Admin Audit Log & Activity Explorer.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $logs = AuditLog::with('user')
            ->when($search !== '', function ($query) use ($search) {
                $query->where('action', 'like', "%{$search}%")
                    ->orWhere('auditable_type', 'like', "%{$search}%");
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Admin/Audit/Index', [
            'logs'    => $logs,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }
}
