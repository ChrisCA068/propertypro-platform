<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Models\KycProfile;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorVaultController extends Controller
{
    /**
     * Render the investor's KYC & Legal Document Vault.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $kycProfile = KycProfile::with('documents')
            ->where('user_id', $user->id)
            ->first();

        $kycDocuments = $kycProfile
            ? $kycProfile->documents->map(fn ($doc) => [
                'id'            => $doc->id,
                'document_type' => $doc->document_type?->value ?? (string) $doc->document_type,
                'original_name' => $doc->original_filename ?? 'Document',
                'status'        => $doc->status?->value ?? (string) $doc->status,
                'uploaded_at'   => $doc->created_at?->toDateTimeString(),
                'view_url'      => route('kyc.documents.show', $doc->id),
            ])->values()
            : collect();

        $allottedInvestments = Investment::with('property')
            ->where('user_id', $user->id)
            ->whereIn('status', [
                InvestmentStatus::ALLOTTED->value,
                InvestmentStatus::ACTIVE->value,
                InvestmentStatus::EXITED->value,
            ])
            ->latest('allotted_at')
            ->get()
            ->map(fn (Investment $inv) => [
                'uuid'                   => $inv->uuid,
                'property_title'         => $inv->property?->title ?? 'Property',
                'ownership_structure'    => $inv->property?->ownership_structure?->value ?? (string) ($inv->property?->ownership_structure ?? ''),
                'legal_clearance_status' => $inv->property?->legal_clearance_status?->value ?? (string) ($inv->property?->legal_clearance_status ?? ''),
                'units_count'            => $inv->units_count,
                'total_amount'           => (float) $inv->total_amount,
                'currency'               => $inv->currency,
                'allotted_at'            => $inv->allotted_at?->toDateTimeString(),
                'status'                 => $inv->status?->value ?? (string) $inv->status,
            ])->values();

        return Inertia::render('Investor/Vault', [
            'kycStatus'           => $kycProfile?->kyc_status?->value ?? 'not_started',
            'kycDocuments'        => $kycDocuments,
            'allottedInvestments' => $allottedInvestments,
        ]);
    }
}
