<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class InvestorExitController extends Controller
{

    /**
     * Display the investor's Secondary Market & Investment Exit console.
     */
    public function index(Request $request): Response
    {
        $investments = Investment::with('property')
            ->where('user_id', $request->user()->id)
            ->whereIn('status', [
                InvestmentStatus::ALLOTTED->value,
                InvestmentStatus::ACTIVE->value,
                InvestmentStatus::EXITED->value,
            ])
            ->latest('allotted_at')
            ->get()
            ->map(fn (Investment $inv) => [
                'uuid'           => $inv->uuid,
                'property_title' => $inv->property?->title ?? 'Property',
                'units_count'    => $inv->units_count,
                'total_amount'   => (float) $inv->total_amount,
                'currency'       => $inv->currency,
                'status'         => $inv->status?->value ?? (string) $inv->status,
                'allotted_at'    => $inv->allotted_at?->toDateTimeString(),
                'can_request_exit' => in_array($inv->status, [InvestmentStatus::ALLOTTED, InvestmentStatus::ACTIVE], true),
            ])->values();

        return Inertia::render('Investor/Exits', [
            'investments' => $investments,
        ]);
    }

    /**
     * Submit a secondary market / investment exit request for review.
     */
    public function requestExit(Request $request, Investment $investment): RedirectResponse
    {
        if ($investment->user_id !== $request->user()->id) {
            abort(403, 'Unauthorized investment access.');
        }

        if (! in_array($investment->status, [InvestmentStatus::ALLOTTED, InvestmentStatus::ACTIVE], true)) {
            return back()->with('error', 'Only allotted or active investments are eligible for an exit request.');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        Log::info('investment.exit_requested', [
            'investment_uuid' => $investment->uuid,
            'user_id'         => $request->user()->id,
            'property_id'     => $investment->property_id,
            'units_count'     => $investment->units_count,
            'total_amount'    => (float) $investment->total_amount,
            'reason'          => $validated['reason'] ?? 'Investor liquidity request',
        ]);

        return back()->with('success', 'Your investment exit request has been submitted for compliance and liquidity review.');
    }
}
