<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminReconciliationController extends Controller
{
    /**
     * Display the Automated Webhook & Payment Reconciliation Monitor.
     */
    public function index(Request $request): Response
    {
        $status = (string) $request->input('status', '');

        $summary = [
            'verified_count' => Payment::where('status', PaymentStatus::VERIFIED->value)->count(),
            'verified_total' => round((float) Payment::where('status', PaymentStatus::VERIFIED->value)->sum('amount'), 2),
            'pending_count'  => Payment::whereIn('status', [PaymentStatus::INITIATED->value, PaymentStatus::PENDING_VERIFICATION->value])->count(),
            'pending_total'  => round((float) Payment::whereIn('status', [PaymentStatus::INITIATED->value, PaymentStatus::PENDING_VERIFICATION->value])->sum('amount'), 2),
            'failed_count'   => Payment::where('status', PaymentStatus::FAILED->value)->count(),
        ];

        $payments = Payment::with('user')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Admin/Reconciliation/Index', [
            'summary'  => $summary,
            'payments' => $payments,
            'filters'  => [
                'status' => $status,
            ],
        ]);
    }
}
