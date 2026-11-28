<?php

namespace App\Http\Controllers\Kyc;

use App\Domains\KYC\Actions\SubmitUserKycAction;
use App\Domains\KYC\Enums\KycDocumentType;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\KYC\Models\KycRequirementConfig;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserKycController extends Controller
{
    public function __construct(
        protected SubmitUserKycAction $submitKycAction
    ) {}

    /**
     * Show authenticated Investor/Agent post-registration KYC portal.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $accountType = $user->hasRole('agent') ? 'agent' : 'investor';
        $profile = KycProfile::with('documents')->firstOrCreate(
            ['user_id' => $user->id],
            ['kyc_status' => 'unsubmitted', 'verification_level' => 'tier_1']
        );

        $documents = $profile->documents->map(fn ($doc) => [
            'id'              => $doc->id,
            'document_type'   => $doc->document_type->value,
            'label'           => $doc->document_type->label(),
            'document_status' => $doc->document_status,
            'rejection_reason'=> $doc->rejection_reason,
            'mime_type'       => $doc->file_mime_type,
            'size_bytes'      => $doc->file_size_bytes,
            'download_url'    => URL::temporarySignedRoute('kyc.documents.show', now()->addMinutes(15), ['kycDocument' => $doc->id]),
            'updated_at'      => $doc->updated_at?->toDayDateTimeString(),
        ]);

        return Inertia::render('Kyc/Index', [
            'kycProfile' => [
                'kyc_status'     => $profile->kyc_status->value,
                'reviewer_notes' => $profile->reviewer_notes,
                'submitted_at'   => $profile->submitted_at?->toDayDateTimeString(),
                'reviewed_at'    => $profile->reviewed_at?->toDayDateTimeString(),
            ],
            'documents'    => $documents,
            'requirements' => KycRequirementConfig::forAccountType($accountType)->values(),
        ]);
    }

    /**
     * Upload or replace a KYC document.
     */
    public function upload(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'document_type'   => ['required', Rule::enum(KycDocumentType::class)],
            'document_file'   => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'document_number' => ['nullable', 'string', 'max:64'],
        ]);

        $this->submitKycAction->uploadDocument(
            $request->user(),
            $validated['document_type'],
            $request->file('document_file'),
            $validated['document_number'] ?? null
        );

        return back()->with('success', 'KYC document uploaded securely to private vault.');
    }

    /**
     * Submit or resubmit uploaded KYC documents for compliance review.
     */
    public function submit(Request $request): RedirectResponse
    {
        $user = $request->user();
        $accountType = $user->hasRole('agent') ? 'agent' : 'investor';
        $profile = KycProfile::with('documents')->where('user_id', $user->id)->firstOrFail();
        $uploadedTypes = $profile->documents->pluck('document_type')->map(fn ($t) => $t->value)->all();

        foreach (KycRequirementConfig::forAccountType($accountType) as $req) {
            if ($req->is_required && ! in_array($req->document_type, $uploadedTypes, true)) {
                return back()->withErrors([
                    'kyc' => "Please upload the required document: {$req->label} before submitting.",
                ]);
            }
        }

        $this->submitKycAction->submitForReview($user);

        return back()->with('success', 'KYC profile submitted for compliance review.');
    }
}
