<?php

namespace App\Http\Controllers\Investor;

use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorDividendController extends Controller
{
    /**
     * Display the authenticated investor's rental dividend earnings and settlement ledger.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = PropertyRentalSettlement::with(['distribution.property', 'ownershipRecord'])
            ->where('user_id', $user->id);

        $settlements = (clone $query)
            ->orderByDesc('created_at')
            ->paginate(15);

        // Aggregated metric summaries
        $totalGross = (float) PropertyRentalSettlement::where('user_id', $user->id)
            ->where('status', RentalSettlementStatus::CREDITED)
            ->sum('gross_dividend');

        $totalTaxWithheld = (float) PropertyRentalSettlement::where('user_id', $user->id)
            ->where('status', RentalSettlementStatus::CREDITED)
            ->sum('withholding_tax');

        $totalNetReceived = (float) PropertyRentalSettlement::where('user_id', $user->id)
            ->where('status', RentalSettlementStatus::CREDITED)
            ->sum('net_dividend_payable');

        $pendingPayout = (float) PropertyRentalSettlement::where('user_id', $user->id)
            ->where('status', RentalSettlementStatus::PENDING)
            ->sum('net_dividend_payable');

        return Inertia::render('Investor/Dividends', [
            'settlements'      => $settlements,
            'totalGross'       => $totalGross,
            'totalTaxWithheld' => $totalTaxWithheld,
            'totalNetReceived' => $totalNetReceived,
            'pendingPayout'    => $pendingPayout,
        ]);
    }

    /**
     * Generate an itemized dividend payout voucher statement for tax and accounting records.
     */
    public function voucher(Request $request, PropertyRentalSettlement $settlement): JsonResponse
    {
        abort_unless((int) $settlement->user_id === (int) $request->user()->id, 403, 'Unauthorized access to dividend voucher.');

        $settlement->load(['distribution.property', 'ownershipRecord', 'user.kycProfile']);

        $distribution = $settlement->distribution;
        $property = $distribution->property;

        return response()->json([
            'voucher_number'       => 'VOUCH-' . strtoupper(substr($settlement->uuid, 0, 8)),
            'settlement_uuid'      => $settlement->uuid,
            'distribution_uuid'    => $distribution->uuid,
            'status'               => $settlement->status->value,
            'credited_at'          => $settlement->credited_at?->toIso8601String(),
            'investor'             => [
                'name'  => $settlement->user->name,
                'email' => $settlement->user->email,
            ],
            'property'             => [
                'title'            => $property->title,
                'location_address' => $property->location_address,
                'location_city'    => $property->location_city,
                'location_state'   => $property->location_state,
            ],
            'period'               => [
                'start_date'        => $distribution->period_start_date->toDateString(),
                'end_date'          => $distribution->period_end_date->toDateString(),
                'distribution_date' => $distribution->distribution_date->toDateString(),
            ],
            'financials'           => [
                'currency'             => $distribution->currency,
                'ownership_percentage' => (float) $settlement->ownership_percentage,
                'gross_dividend'       => (float) $settlement->gross_dividend,
                'statutory_wht_rate'   => (float) $distribution->statutory_tax_rate * 100 . '%',
                'withholding_tax'      => (float) $settlement->withholding_tax,
                'net_dividend_payable' => (float) $settlement->net_dividend_payable,
            ],
            'legal_reference'      => [
                'certificate_number' => $settlement->ownershipRecord?->certificate_number,
                'legal_instrument'   => $settlement->ownershipRecord?->legal_instrument_type,
            ],
        ]);
    }
}
