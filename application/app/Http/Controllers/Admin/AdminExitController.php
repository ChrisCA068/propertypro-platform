<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class AdminExitController extends Controller
{
    /**
     * Display the Admin Exit & Secondary Market Approval Desk.
     */
    public function index(): Response
    {
        $investments = Investment::with(['user', 'property'])
            ->whereIn('status', [
                InvestmentStatus::ALLOTTED->value,
                InvestmentStatus::ACTIVE->value,
                InvestmentStatus::EXITED->value,
            ])
            ->latest('allotted_at')
            ->get()
            ->map(fn (Investment $inv) => [
                'uuid'           => $inv->uuid,
                'investor_name'  => $inv->user?->name ?? 'Investor',
                'investor_email' => $inv->user?->email ?? '',
                'property_title' => $inv->property?->title ?? 'Property',
                'units_count'    => $inv->units_count,
                'total_amount'   => (float) $inv->total_amount,
                'currency'       => $inv->currency,
                'status'         => $inv->status?->value ?? (string) $inv->status,
                'allotted_at'    => $inv->allotted_at?->toDateTimeString(),
                'can_approve'    => in_array($inv->status, [InvestmentStatus::ALLOTTED, InvestmentStatus::ACTIVE], true),
            ])->values();

        return Inertia::render('Admin/Exits/Index', [
            'investments' => $investments,
        ]);
    }

    /**
     * Approve an investment exit and transition status to EXITED.
     */
    public function approve(Request $request, Investment $investment): RedirectResponse
    {
        if (! in_array($investment->status, [InvestmentStatus::ALLOTTED, InvestmentStatus::ACTIVE], true)) {
            return back()->with('error', 'Only allotted or active investments can be exited.');
        }

        $investment->update([
            'status' => InvestmentStatus::EXITED,
        ]);

        Log::info('admin.investment.exit_approved', [
            'investment_uuid' => $investment->uuid,
            'approved_by'     => $request->user()->id,
            'property_id'     => $investment->property_id,
            'total_amount'    => (float) $investment->total_amount,
        ]);

        return back()->with('success', 'Investment exit approved and position marked as exited.');
    }
}
