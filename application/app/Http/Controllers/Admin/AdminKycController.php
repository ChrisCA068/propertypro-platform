<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Models\RegistrationSession;
use App\Domains\KYC\Actions\ReviewKycAction;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\KYC\Models\KycRequirementConfig;
use App\Http\Controllers\Controller;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminKycController extends Controller
{
    public function __construct(
        protected ReviewKycAction $reviewKycAction
    ) {}

    /**
     * Display Admin / Compliance KYC review desk, requirement policy settings, and incomplete onboarding stats.
     */
    public function index(Request $request): Response
    {
        $statusFilter = $request->query('status', KycStatus::PENDING_REVIEW->value);

        $profiles = KycProfile::with(['user.agentProfile', 'user.roles', 'documents', 'reviewer'])
            ->when($statusFilter && $statusFilter !== 'all', fn ($q) => $q->where('kyc_status', $statusFilter))
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString()
            ->through(function (KycProfile $profile) {
                $user = $profile->user;
                $agent = $user?->agentProfile;

                return [
                    'id'              => $profile->id,
                    'user_name'       => $user?->name,
                    'user_email'      => $user?->email,
                    'user_phone'      => $user?->phone,
                    'roles'           => $user?->roles?->pluck('name')->all() ?? [],
                    'kyc_status'      => $profile->kyc_status->value,
                    'submitted_at'    => $profile->submitted_at?->toDayDateTimeString(),
                    'reviewed_at'     => $profile->reviewed_at?->toDayDateTimeString(),
                    'reviewer_name'   => $profile->reviewer?->name,
                    'reviewer_notes'  => $profile->reviewer_notes,
                    'agent_bank'      => $agent ? [
                        'bank_name'                => $agent->bank_name,
                        'account_name'             => $agent->account_name,
                        'account_number_last4'     => $agent->account_number_last4,
                        'bank_verification_status' => $agent->bank_verification_status,
                        'agent_status'             => $agent->agent_status?->value,
                    ] : null,
                    'documents'       => $profile->documents->map(fn ($doc) => [
                        'id'              => $doc->id,
                        'document_type'   => $doc->document_type->value,
                        'label'           => $doc->document_type->label(),
                        'document_status' => $doc->document_status,
                        'mime_type'       => $doc->file_mime_type,
                        'download_url'    => URL::temporarySignedRoute('kyc.documents.show', now()->addMinutes(15), ['kycDocument' => $doc->id]),
                    ])->values(),
                ];
            });

        $stats = [
            'pending_kyc'              => KycProfile::where('kyc_status', KycStatus::PENDING_REVIEW)->count(),
            'approved_kyc'             => KycProfile::where('kyc_status', KycStatus::APPROVED)->count(),
            'rejected_kyc'             => KycProfile::where('kyc_status', KycStatus::REJECTED)->count(),
            'incomplete_registrations' => RegistrationSession::where('status', 'in_progress')->where('expires_at', '>', now())->count(),
            'expired_registrations'    => RegistrationSession::where('status', 'expired')->count(),
        ];

        $requirements = [
            'investor' => KycRequirementConfig::forAccountType('investor')->values(),
            'agent'    => KycRequirementConfig::forAccountType('agent')->values(),
        ];

        return Inertia::render('Admin/Kyc/Index', [
            'profiles'     => $profiles,
            'statusFilter' => $statusFilter,
            'stats'        => $stats,
            'requirements' => $requirements,
            'isSuperAdmin' => $request->user()->hasRole('super_admin'),
        ]);
    }

    /**
     * Approve, request corrections on, or reject a user's KYC submission.
     */
    public function update(Request $request, KycProfile $kycProfile): RedirectResponse
    {
        $validated = $request->validate([
            'kyc_status'     => ['required', Rule::in([
                KycStatus::APPROVED->value,
                KycStatus::CORRECTION_REQUIRED->value,
                KycStatus::REJECTED->value,
            ])],
            'reviewer_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $newStatus = KycStatus::from($validated['kyc_status']);
        if (in_array($newStatus, [KycStatus::CORRECTION_REQUIRED, KycStatus::REJECTED], true) && empty($validated['reviewer_notes'])) {
            return back()->withErrors(['reviewer_notes' => 'Reviewer notes are required when rejecting or requesting KYC corrections.']);
        }

        $this->reviewKycAction->execute($kycProfile, $newStatus, $request->user(), $validated['reviewer_notes'] ?? null);

        $kycUser = $kycProfile->user;
        if ($kycUser !== null) {
            app(SafeNotificationDispatcher::class)->sendUnique($kycUser, new PlatformAlertNotification(
                title: 'KYC Submission Reviewed',
                message: "Your KYC verification status has been updated to {$newStatus->label()}.",
                category: 'kyc',
                actionUrl: route('kyc.index'),
                dedupKey: "kyc:{$kycProfile->id}:status:{$newStatus->value}:" . now()->timestamp,
                entityType: KycProfile::class,
                entityId: $kycProfile->id,
            ));
        }

        return back()->with('success', "KYC submission updated to {$newStatus->label()}.");
    }

    /**
     * Update Super Admin configurable mandatory/optional KYC document matrix.
     */
    public function updateRequirements(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $validated = $request->validate([
            'requirements'                 => ['required', 'array', 'min:1'],
            'requirements.*.account_type'  => ['required', Rule::in(['investor', 'agent'])],
            'requirements.*.document_type' => ['required', 'string', 'max:60'],
            'requirements.*.label'         => ['required', 'string', 'max:120'],
            'requirements.*.description'   => ['nullable', 'string', 'max:255'],
            'requirements.*.is_required'   => ['required', 'boolean'],
            'requirements.*.is_active'     => ['required', 'boolean'],
            'requirements.*.sort_order'    => ['required', 'integer', 'min:1'],
        ]);

        foreach ($validated['requirements'] as $item) {
            KycRequirementConfig::updateOrCreate(
                [
                    'account_type'  => $item['account_type'],
                    'document_type' => $item['document_type'],
                ],
                [
                    'label'         => $item['label'],
                    'description'   => $item['description'] ?? null,
                    'is_required'   => (bool) $item['is_required'],
                    'is_active'     => (bool) $item['is_active'],
                    'sort_order'    => (int) $item['sort_order'],
                    'updated_by_id' => $request->user()->id,
                ]
            );
        }

        AuditLog::create([
            'actor_id'    => $request->user()->id,
            'action'      => 'kyc_requirements_updated',
            'entity_type' => KycRequirementConfig::class,
            'new_values'  => ['count' => count($validated['requirements'])],
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
        ]);

        return back()->with('success', 'KYC document policy requirements saved.');
    }
}
