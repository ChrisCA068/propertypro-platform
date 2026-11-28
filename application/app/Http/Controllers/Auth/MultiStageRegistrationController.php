<?php

namespace App\Http\Controllers\Auth;

use App\Domains\Auth\Services\BankAccountVerificationService;
use App\Domains\Auth\Services\MultiStageRegistrationService;
use App\Domains\KYC\Enums\KycDocumentType;
use App\Domains\KYC\Models\KycRequirementConfig;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class MultiStageRegistrationController extends Controller
{
    public const SESSION_COOKIE = 'propertypro_onboarding_token';

    public function __construct(
        protected MultiStageRegistrationService $registrationService,
        protected BankAccountVerificationService $bankService,
    ) {}

    /**
     * Render the unified dynamic multi-stage registration wizard (Save & Resume aware).
     */
    public function show(Request $request, ?string $defaultType = null): Response
    {
        $rawToken = $request->cookie(self::SESSION_COOKIE) ?? $request->session()->get('onboarding_token');
        $ref = $request->query('ref');
        $preferred = $defaultType ?? ($request->routeIs('register.agent') ? 'agent' : null);

        $started = $this->registrationService->startOrResume($rawToken, $preferred, $ref);
        $session = $started['session'];
        $token = $started['raw_token'];

        $request->session()->put('onboarding_token', $token);
        cookie()->queue(cookie(self::SESSION_COOKIE, $token, 60 * 24 * 7, null, null, $request->isSecure(), true, false, 'lax'));

        // If URL explicitly targeted /register/agent while still at stage 1, align account_type
        if ($preferred === 'agent' && $session->max_completed_stage === 0 && $session->account_type !== 'agent') {
            $session->update(['account_type' => 'agent']);
        }

        $referralPreview = $session->referral_code
            ? $this->registrationService->validateReferralCode($session->referral_code)
            : null;

        return Inertia::render('Auth/OnboardingWizard', [
            'onboarding'        => $this->registrationService->sanitizeForFrontend($session),
            'resumeToken'       => $token,
            'referralPreview'   => $referralPreview,
            'supportedBanks'    => $this->bankService->supportedBanks(),
            'kycRequirements'   => [
                'investor' => KycRequirementConfig::forAccountType('investor')->values(),
                'agent'    => KycRequirementConfig::forAccountType('agent')->values(),
            ],
            'agreementsByType'  => [
                'investor' => $this->registrationService->requiredAgreementsFor('investor'),
                'agent'    => $this->registrationService->requiredAgreementsFor('agent'),
            ],
        ]);
    }

    /**
     * Resume a previously started onboarding session using a token link.
     */
    public function resume(Request $request, string $token): RedirectResponse
    {
        $session = $this->registrationService->findActiveByToken($token);
        if (! $session) {
            return redirect()->route('register')->with('error', 'Your onboarding session expired or could not be found.');
        }

        $request->session()->put('onboarding_token', $token);
        cookie()->queue(cookie(self::SESSION_COOKIE, $token, 60 * 24 * 7, null, null, $request->isSecure(), true, false, 'lax'));

        return redirect()->route('register');
    }

    /**
     * Validate a referral code asynchronously on Stage 1.
     */
    public function verifyReferral(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'referral_code' => ['nullable', 'string', 'max:32'],
        ]);

        return response()->json(
            $this->registrationService->validateReferralCode((string) ($validated['referral_code'] ?? ''))
        );
    }

    /**
     * Verify a Nigerian bank account number on Stage 4 (Agent only).
     */
    public function verifyBank(Request $request): JsonResponse
    {
        $session = $this->resolveActiveSession($request);
        if ($session->account_type !== 'agent') {
            return response()->json(['verified' => false, 'message' => 'Bank verification applies only to Agent accounts.'], 422);
        }

        $validated = $request->validate([
            'bank_code'      => ['required', 'string', 'max:20'],
            'account_number' => ['required', 'digits:10'],
            'account_name'   => ['nullable', 'string', 'max:180'],
        ]);

        $fallbackName = $validated['account_name']
            ?? trim(($session->payload_encrypted['credentials']['first_name'] ?? '') . ' ' . ($session->payload_encrypted['credentials']['last_name'] ?? ''));

        $result = $this->bankService->resolveAccount($validated['account_number'], $validated['bank_code'], $fallbackName);

        return response()->json($result, $result['verified'] ? 200 : 422);
    }

    /**
     * Stage 1: Save Account Type & Optional Referral Code.
     */
    public function saveStage1(Request $request): RedirectResponse
    {
        $session = $this->resolveActiveSession($request);

        $validated = $request->validate([
            'account_type'  => ['required', 'string', Rule::in(['agent', 'investor'])],
            'referral_code' => ['nullable', 'string', 'max:32'],
        ]);

        $this->registrationService->saveStage1($session, $validated);

        return back();
    }

    /**
     * Stage 2: Save Login Credentials.
     */
    public function saveStage2(Request $request): RedirectResponse
    {
        $session = $this->resolveActiveSession($request);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['required', 'string', 'max:100'],
            'email'      => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'phone'      => ['required', 'string', 'max:30'],
            'password'   => ['required', 'confirmed', Password::defaults()],
        ]);

        $this->registrationService->saveStage2($session, $validated);

        return back();
    }

    /**
     * Stage 3: Save Personal Information & Optional Profile Photograph.
     */
    public function saveStage3(Request $request): RedirectResponse
    {
        $session = $this->resolveActiveSession($request);

        $validated = $request->validate([
            'date_of_birth'       => ['required', 'date', 'before:-18 years'],
            'residential_address' => ['required', 'string', 'max:500'],
            'state'               => ['required', 'string', 'max:100'],
            'lga'                 => ['required', 'string', 'max:100'],
            'city'                => ['required', 'string', 'max:100'],
            'nationality'         => ['required', 'string', 'max:100'],
            'agency_name'         => ['nullable', 'string', 'max:200'],
            'license_number'      => ['nullable', 'string', 'max:100'],
            'profile_photo'       => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $this->registrationService->saveStage3($session, $validated, $request->file('profile_photo'));

        return back();
    }

    /**
     * Stage 4: Save Agent Bank Information.
     */
    public function saveStage4(Request $request): RedirectResponse
    {
        $session = $this->resolveActiveSession($request);

        $validated = $request->validate([
            'bank_code'      => ['required', 'string', 'max:20'],
            'bank_name'      => ['nullable', 'string', 'max:120'],
            'account_number' => ['required', 'digits:10'],
            'account_name'   => ['required', 'string', 'max:180'],
        ]);

        $this->registrationService->saveStage4Bank($session, $validated);

        return back();
    }

    /**
     * Upload/replace a staged KYC document for Stage 5.
     */
    public function uploadKycDocument(Request $request): JsonResponse
    {
        $session = $this->resolveActiveSession($request);

        $validated = $request->validate([
            'document_type'   => ['required', Rule::enum(KycDocumentType::class)],
            'document_file'   => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'document_number' => ['nullable', 'string', 'max:64'],
        ]);

        $meta = $this->registrationService->uploadStagingKycDocument(
            $session,
            $validated['document_type'],
            $request->file('document_file'),
            $validated['document_number'] ?? null
        );

        return response()->json(['status' => 'uploaded', 'document' => $meta]);
    }

    /**
     * Remove a staged KYC document.
     */
    public function removeKycDocument(Request $request, string $documentType): JsonResponse
    {
        $session = $this->resolveActiveSession($request);
        $this->registrationService->removeStagingKycDocument($session, $documentType);

        return response()->json(['status' => 'removed']);
    }

    /**
     * Stage 5: Validate mandatory KYC documents and proceed to Agreements.
     */
    public function saveStage5(Request $request): RedirectResponse
    {
        $session = $this->resolveActiveSession($request);

        $validated = $request->validate([
            'nin_number' => ['nullable', 'digits:11'],
        ]);

        $this->registrationService->saveStage5Kyc($session, $validated['nin_number'] ?? null);

        return back();
    }

    /**
     * Stage 6: Record accepted Terms & Agreements.
     */
    public function saveStage6(Request $request): RedirectResponse
    {
        $session = $this->resolveActiveSession($request);

        $validated = $request->validate([
            'accepted_consents'   => ['required', 'array', 'min:1'],
            'accepted_consents.*' => ['required', 'string', 'max:60'],
        ]);

        $this->registrationService->saveStage6Agreements(
            $session,
            $validated['accepted_consents'],
            $request->ip(),
            $request->userAgent()
        );

        return back();
    }

    /**
     * Stage 7: Final Review & Submission.
     */
    public function submit(Request $request): RedirectResponse
    {
        $session = $this->resolveActiveSession($request);
        $user = $this->registrationService->submitFinal($session, $request->ip(), $request->userAgent());

        Auth::login($user);

        $request->session()->forget('onboarding_token');
        cookie()->queue(cookie()->forget(self::SESSION_COOKIE));

        if ($user->hasRole('agent')) {
            return redirect()->route('agent.onboarding')->with('success', 'Your Agent application and KYC documents have been submitted for review.');
        }

        return redirect()->route('dashboard')->with('success', 'Welcome to PropertyPro! Please verify your email while your KYC is reviewed.');
    }

    /**
     * Resolve active RegistrationSession from cookie/session/header or abort safely.
     */
    protected function resolveActiveSession(Request $request)
    {
        $rawToken = $request->input('resume_token')
            ?? $request->cookie(self::SESSION_COOKIE)
            ?? $request->session()->get('onboarding_token');

        $session = $this->registrationService->findActiveByToken($rawToken);
        abort_unless($session !== null, 419, 'Your registration session has expired or is invalid.');

        return $session;
    }
}
