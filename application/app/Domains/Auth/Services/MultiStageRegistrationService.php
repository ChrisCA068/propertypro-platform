<?php

namespace App\Domains\Auth\Services;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Actions\RegisterUserAction;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Domains\Auth\Models\RegistrationSession;
use App\Domains\Auth\Models\UserConsent;
use App\Domains\KYC\Enums\KycDocumentType;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycDocument;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\KYC\Models\KycRequirementConfig;
use App\Domains\Referral\Services\ReferralService;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MultiStageRegistrationService
{
    public function __construct(
        protected ReferralService $referralService,
        protected BankAccountVerificationService $bankVerificationService,
        protected RegisterUserAction $registerUserAction,
    ) {}

    /**
     * Find an active, unexpired registration session by raw resume token.
     */
    public function findActiveByToken(?string $rawToken): ?RegistrationSession
    {
        if (! $rawToken || trim($rawToken) === '') {
            return null;
        }

        $tokenHash = hash('sha256', trim($rawToken));
        $session = RegistrationSession::where('token_hash', $tokenHash)->first();

        if (! $session || $session->status !== 'in_progress' || $session->expires_at->isPast()) {
            return null;
        }

        return $session;
    }

    /**
     * Start a new registration session or return an existing active one.
     *
     * @return array{session: RegistrationSession, raw_token: ?string}
     */
    public function startOrResume(
        ?string $rawToken,
        ?string $preferredType = null,
        ?string $referralCode = null
    ): array {
        if ($rawToken) {
            $existing = $this->findActiveByToken($rawToken);
            if ($existing) {
                return ['session' => $existing, 'raw_token' => $rawToken];
            }
        }

        $newRawToken = Str::random(64);
        $ttlDays = max(1, (int) config('propertypro.auth.registration_session_ttl_days', 7));
        $accountType = in_array($preferredType, ['agent', 'investor'], true) ? $preferredType : 'investor';

        $cleanRef = $referralCode ? strtoupper(trim($referralCode)) : null;
        $sponsorId = null;
        if ($cleanRef) {
            $sponsor = User::where('referral_code', $cleanRef)->first();
            if ($sponsor) {
                $sponsorId = $sponsor->id;
            }
        }

        $session = RegistrationSession::create([
            'uuid'                => (string) Str::uuid(),
            'token_hash'          => hash('sha256', $newRawToken),
            'account_type'        => $accountType,
            'referral_code'       => $cleanRef ?: null,
            'sponsor_user_id'     => $sponsorId,
            'current_stage'       => 1,
            'max_completed_stage' => 0,
            'payload_encrypted'   => [],
            'temp_files_json'     => [],
            'status'              => 'in_progress',
            'expires_at'          => now()->addDays($ttlDays),
        ]);

        return ['session' => $session, 'raw_token' => $newRawToken];
    }

    /**
     * Validate a referral code without exposing sponsor PII beyond masked display name.
     *
     * @return array{valid: bool, code: string, sponsor_name: ?string, message: string}
     */
    public function validateReferralCode(string $code): array
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return ['valid' => true, 'code' => '', 'sponsor_name' => null, 'message' => ''];
        }

        $sponsor = User::where('referral_code', $clean)->first();
        if (! $sponsor) {
            return [
                'valid'        => false,
                'code'         => $clean,
                'sponsor_name' => null,
                'message'      => 'The referral code entered could not be matched to an active sponsor.',
            ];
        }

        return [
            'valid'        => true,
            'code'         => $clean,
            'sponsor_name' => $sponsor->first_name . ' ' . substr((string) $sponsor->last_name, 0, 1) . '.',
            'message'      => 'Referral sponsor verified.',
        ];
    }

    /**
     * Guard against manual URL or API stage-skipping.
     */
    public function assertStageAccessible(RegistrationSession $session, int $targetStage): void
    {
        if ($targetStage < 1 || $targetStage > 7) {
            throw ValidationException::withMessages(['stage' => 'Invalid onboarding stage requested.']);
        }

        if ($targetStage === 4 && $session->account_type !== 'agent') {
            throw ValidationException::withMessages([
                'stage' => 'Bank verification stage is applicable exclusively to Agent registrations.',
            ]);
        }

        $maxAllowed = $session->max_completed_stage + 1;
        // Investors jump directly from stage 3 to stage 5
        if ($session->account_type === 'investor' && $session->max_completed_stage === 3) {
            $maxAllowed = 5;
        }

        if ($targetStage > $maxAllowed) {
            throw ValidationException::withMessages([
                'stage' => 'Please complete prior registration steps before proceeding to this stage.',
            ]);
        }
    }

    /**
     * Stage 1: Account Type Selection & Referral Attribution.
     */
    public function saveStage1(RegistrationSession $session, array $data): RegistrationSession
    {
        $accountType = (string) $data['account_type'];
        $ref = isset($data['referral_code']) ? strtoupper(trim((string) $data['referral_code'])) : '';

        $sponsorId = null;
        if ($ref !== '') {
            $sponsor = User::where('referral_code', $ref)->first();
            if (! $sponsor) {
                throw ValidationException::withMessages([
                    'referral_code' => 'The referral code provided is invalid or does not exist. Clear the field or enter a valid code.',
                ]);
            }
            $sponsorId = $sponsor->id;
        }

        $payload = $session->payload_encrypted ?? [];
        $payload['account_type'] = $accountType;
        $payload['referral_code'] = $ref !== '' ? $ref : null;

        // If switching from agent to investor, clear any prior bank stage data
        if ($accountType === 'investor') {
            unset($payload['bank']);
        }

        $session->update([
            'account_type'        => $accountType,
            'referral_code'       => $ref !== '' ? $ref : null,
            'sponsor_user_id'     => $sponsorId,
            'payload_encrypted'   => $payload,
            'max_completed_stage' => max($session->max_completed_stage, 1),
            'current_stage'       => 2,
        ]);

        return $session->fresh();
    }

    /**
     * Stage 2: Login Credentials.
     */
    public function saveStage2(RegistrationSession $session, array $data): RegistrationSession
    {
        $this->assertStageAccessible($session, 2);

        $email = strtolower(trim((string) $data['email']));
        $phone = isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null;

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'An account with this email address already exists.']);
        }

        if ($phone && User::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'An account with this phone number already exists.']);
        }

        // Prevent self-referral using matching sponsor email/phone
        if ($session->sponsor_user_id) {
            $sponsor = User::find($session->sponsor_user_id);
            if ($sponsor && ($sponsor->email === $email || ($phone && $sponsor->phone === $phone))) {
                throw ValidationException::withMessages([
                    'email' => 'Self-referral is prohibited. You cannot use a referral code belonging to your own email or phone.',
                ]);
            }
        }

        $payload = $session->payload_encrypted ?? [];
        $payload['credentials'] = [
            'first_name' => trim((string) $data['first_name']),
            'last_name'  => trim((string) $data['last_name']),
            'email'      => $email,
            'phone'      => $phone,
            'password'   => (string) $data['password'],
        ];

        $session->update([
            'email'               => $email,
            'phone'               => $phone,
            'payload_encrypted'   => $payload,
            'max_completed_stage' => max($session->max_completed_stage, 2),
            'current_stage'       => 3,
        ]);

        return $session->fresh();
    }

    /**
     * Stage 3: Personal Information & Optional Profile Photograph.
     */
    public function saveStage3(RegistrationSession $session, array $data, ?UploadedFile $profilePhoto = null): RegistrationSession
    {
        $this->assertStageAccessible($session, 3);

        $tempFiles = $session->temp_files_json ?? [];
        if ($profilePhoto) {
            if (! empty($tempFiles['profile_photo']['file_path'])) {
                Storage::disk($tempFiles['profile_photo']['file_disk'] ?? 'private_kyc')
                    ->delete($tempFiles['profile_photo']['file_path']);
            }
            $photoPath = $profilePhoto->store("staging/{$session->uuid}/photo", 'private_kyc');
            $tempFiles['profile_photo'] = [
                'file_disk' => 'private_kyc',
                'file_path' => $photoPath,
                'mime_type' => $profilePhoto->getMimeType() ?: $profilePhoto->getClientMimeType(),
                'size'      => $profilePhoto->getSize(),
                'name'      => $profilePhoto->getClientOriginalName(),
            ];
        }

        $payload = $session->payload_encrypted ?? [];
        $payload['personal'] = [
            'date_of_birth'       => $data['date_of_birth'] ?? null,
            'residential_address' => trim((string) $data['residential_address']),
            'state'               => trim((string) $data['state']),
            'lga'                 => trim((string) $data['lga']),
            'city'                => trim((string) $data['city']),
            'nationality'         => trim((string) ($data['nationality'] ?? 'Nigeria')),
            'agency_name'         => $session->account_type === 'agent' ? trim((string) ($data['agency_name'] ?? '')) : null,
            'license_number'      => $session->account_type === 'agent' ? trim((string) ($data['license_number'] ?? '')) : null,
        ];

        $nextStage = $session->account_type === 'agent' ? 4 : 5;
        $maxCompleted = $session->account_type === 'agent' ? 3 : 4;

        $session->update([
            'payload_encrypted'   => $payload,
            'temp_files_json'     => $tempFiles,
            'max_completed_stage' => max($session->max_completed_stage, $maxCompleted),
            'current_stage'       => $nextStage,
        ]);

        return $session->fresh();
    }

    /**
     * Stage 4: Bank Information (Agent Only).
     */
    public function saveStage4Bank(RegistrationSession $session, array $data): RegistrationSession
    {
        $this->assertStageAccessible($session, 4);

        $accountNumber = preg_replace('/\D/', '', (string) $data['account_number']);
        $bankCode = trim((string) $data['bank_code']);
        $fallbackName = trim((string) ($data['account_name'] ?? ''));

        $verification = $this->bankVerificationService->resolveAccount($accountNumber, $bankCode, $fallbackName);
        if (! $verification['verified']) {
            throw ValidationException::withMessages([
                'account_number' => $verification['message'],
            ]);
        }

        $payload = $session->payload_encrypted ?? [];
        $payload['bank'] = [
            'bank_code'                   => $bankCode,
            'bank_name'                   => $verification['bank_name'] ?? trim((string) ($data['bank_name'] ?? '')),
            'account_number'              => $accountNumber,
            'account_number_last4'        => substr($accountNumber, -4),
            'account_name'                => $verification['account_name'] ?: $fallbackName,
            'bank_verification_status'    => $verification['status'],
            'bank_verified_at'            => now()->toIso8601String(),
            'bank_verification_reference' => $verification['reference'],
        ];

        $session->update([
            'payload_encrypted'   => $payload,
            'max_completed_stage' => max($session->max_completed_stage, 4),
            'current_stage'       => 5,
        ]);

        return $session->fresh();
    }

    /**
     * Upload/replace a staged KYC document in private storage for Stage 5.
     */
    public function uploadStagingKycDocument(
        RegistrationSession $session,
        string $documentType,
        UploadedFile $file,
        ?string $documentNumber = null
    ): array {
        $this->assertStageAccessible($session, 5);

        $docEnum = KycDocumentType::from($documentType);
        $tempFiles = $session->temp_files_json ?? [];
        $docs = $tempFiles['kyc_documents'] ?? [];

        if (! empty($docs[$docEnum->value]['file_path'])) {
            Storage::disk($docs[$docEnum->value]['file_disk'] ?? 'private_kyc')
                ->delete($docs[$docEnum->value]['file_path']);
        }

        $storedPath = $file->store("staging/{$session->uuid}/kyc", 'private_kyc');

        $entry = [
            'document_type'  => $docEnum->value,
            'file_disk'      => 'private_kyc',
            'file_path'      => $storedPath,
            'file_mime_type' => $file->getMimeType() ?: $file->getClientMimeType(),
            'file_size_bytes'=> $file->getSize(),
            'original_name'  => $file->getClientOriginalName(),
            'document_number'=> $documentNumber ? trim($documentNumber) : null,
        ];

        $docs[$docEnum->value] = $entry;
        $tempFiles['kyc_documents'] = $docs;

        $session->update(['temp_files_json' => $tempFiles]);

        return [
            'document_type'   => $docEnum->value,
            'original_name'   => $entry['original_name'],
            'file_mime_type'  => $entry['file_mime_type'],
            'file_size_bytes' => $entry['file_size_bytes'],
            'uploaded'        => true,
        ];
    }

    /**
     * Remove a staged KYC document.
     */
    public function removeStagingKycDocument(RegistrationSession $session, string $documentType): void
    {
        $tempFiles = $session->temp_files_json ?? [];
        $docs = $tempFiles['kyc_documents'] ?? [];

        if (isset($docs[$documentType])) {
            if (! empty($docs[$documentType]['file_path'])) {
                Storage::disk($docs[$documentType]['file_disk'] ?? 'private_kyc')
                    ->delete($docs[$documentType]['file_path']);
            }
            unset($docs[$documentType]);
            $tempFiles['kyc_documents'] = $docs;
            $session->update(['temp_files_json' => $tempFiles]);
        }
    }

    /**
     * Stage 5: Validate mandatory configured KYC requirements & NIN hash before advancing.
     */
    public function saveStage5Kyc(RegistrationSession $session, ?string $ninNumber = null): RegistrationSession
    {
        $this->assertStageAccessible($session, 5);

        $requirements = KycRequirementConfig::forAccountType($session->account_type);
        $uploadedDocs = ($session->temp_files_json ?? [])['kyc_documents'] ?? [];

        foreach ($requirements as $req) {
            if ($req->is_required && empty($uploadedDocs[$req->document_type]['file_path'])) {
                throw ValidationException::withMessages([
                    'kyc_documents' => "Required KYC document missing: {$req->label}.",
                ]);
            }
        }

        $payload = $session->payload_encrypted ?? [];
        if ($ninNumber !== null && trim($ninNumber) !== '') {
            $cleanNin = preg_replace('/\D/', '', $ninNumber);
            if (strlen($cleanNin) !== 11) {
                throw ValidationException::withMessages(['nin_number' => 'NIN must be 11 digits.']);
            }
            $payload['kyc'] = [
                'nin_hash' => hash_hmac('sha256', $cleanNin, (string) config('app.key')),
                'nin_last4'=> substr($cleanNin, -4),
            ];
        }

        $session->update([
            'payload_encrypted'   => $payload,
            'max_completed_stage' => max($session->max_completed_stage, 5),
            'current_stage'       => 6,
        ]);

        return $session->fresh();
    }

    /**
     * Return required consent keys for the given account type.
     *
     * @return array<int, array{type: string, title: string, version: string}>
     */
    public function requiredAgreementsFor(string $accountType): array
    {
        $versions = config('propertypro.auth.agreement_versions', []);

        $common = [
            [
                'type'    => 'terms_and_conditions',
                'title'   => 'Platform Terms and Conditions',
                'version' => $versions['terms_and_conditions'] ?? '2026.1',
            ],
            [
                'type'    => 'privacy_policy',
                'title'   => 'Privacy Policy',
                'version' => $versions['privacy_policy'] ?? '2026.1',
            ],
            [
                'type'    => 'data_processing',
                'title'   => 'NDPA Data Processing Consent',
                'version' => $versions['data_processing'] ?? '2026.1',
            ],
        ];

        if ($accountType === 'agent') {
            $common[] = [
                'type'    => 'agent_affiliate_agreement',
                'title'   => 'Agent & Affiliate Partner Agreement',
                'version' => $versions['agent_affiliate_agreement'] ?? '2026.1',
            ];
        } else {
            $common[] = [
                'type'    => 'investor_risk_declaration',
                'title'   => 'Investor Declaration & Risk Acknowledgement',
                'version' => $versions['investor_risk_declaration'] ?? '2026.1',
            ];
        }

        return $common;
    }

    /**
     * Stage 6: Agreements & Consent Recording.
     */
    public function saveStage6Agreements(
        RegistrationSession $session,
        array $acceptedTypes,
        ?string $ip = null,
        ?string $userAgent = null
    ): RegistrationSession {
        $this->assertStageAccessible($session, 6);

        $required = $this->requiredAgreementsFor($session->account_type);
        foreach ($required as $agreement) {
            if (! in_array($agreement['type'], $acceptedTypes, true)) {
                throw ValidationException::withMessages([
                    'agreements' => "You must accept the {$agreement['title']} to continue.",
                ]);
            }
        }

        $payload = $session->payload_encrypted ?? [];
        $payload['agreements'] = collect($required)->map(fn ($item) => [
            'consent_type'      => $item['type'],
            'agreement_version' => $item['version'],
            'accepted_at'       => now()->toIso8601String(),
            'ip_address'        => $ip,
            'user_agent'        => $userAgent,
        ])->all();

        $session->update([
            'payload_encrypted'   => $payload,
            'max_completed_stage' => max($session->max_completed_stage, 6),
            'current_stage'       => 7,
        ]);

        return $session->fresh();
    }

    /**
     * Stage 7: Final Review & Atomic User Provisioning (Idempotent on retry).
     */
    public function submitFinal(RegistrationSession $session, ?string $ip = null, ?string $userAgent = null): User
    {
        return DB::transaction(function () use ($session, $ip, $userAgent) {
            $lockedSession = RegistrationSession::lockForUpdate()->findOrFail($session->id);

            // Idempotency guard against duplicate submissions / retries
            if ($lockedSession->status === 'submitted' && $lockedSession->completed_user_id) {
                return User::findOrFail($lockedSession->completed_user_id);
            }

            if ($lockedSession->isExpired()) {
                throw ValidationException::withMessages([
                    'session' => 'This registration session has expired. Please start a fresh application.',
                ]);
            }

            $this->assertStageAccessible($lockedSession, 7);

            $payload = $lockedSession->payload_encrypted ?? [];
            $creds = $payload['credentials'] ?? [];
            $personal = $payload['personal'] ?? [];
            $bank = $payload['bank'] ?? [];
            $kycPayload = $payload['kyc'] ?? [];
            $agreements = $payload['agreements'] ?? [];

            if (empty($creds['email']) || empty($creds['password']) || empty($creds['first_name'])) {
                throw ValidationException::withMessages(['stage' => 'Missing login credential details.']);
            }

            if (User::where('email', $creds['email'])->exists()) {
                throw ValidationException::withMessages(['email' => 'An account with this email address already exists.']);
            }

            if (! empty($creds['phone']) && User::where('phone', $creds['phone'])->exists()) {
                throw ValidationException::withMessages(['phone' => 'An account with this phone number already exists.']);
            }

            // Re-validate KYC & agreement completeness server-side
            $uploadedDocs = ($lockedSession->temp_files_json ?? [])['kyc_documents'] ?? [];
            foreach (KycRequirementConfig::forAccountType($lockedSession->account_type) as $req) {
                if ($req->is_required && empty($uploadedDocs[$req->document_type]['file_path'])) {
                    throw ValidationException::withMessages([
                        'kyc_documents' => "Required KYC document missing: {$req->label}.",
                    ]);
                }
            }

            $requiredConsentTypes = collect($this->requiredAgreementsFor($lockedSession->account_type))->pluck('type')->all();
            $acceptedConsentTypes = collect($agreements)->pluck('consent_type')->all();
            if (count(array_diff($requiredConsentTypes, $acceptedConsentTypes)) > 0) {
                throw ValidationException::withMessages(['agreements' => 'All required legal agreements must be accepted.']);
            }

            $dto = new RegisterUserDTO(
                firstName: $creds['first_name'],
                lastName: $creds['last_name'],
                email: $creds['email'],
                password: $creds['password'],
                phone: $creds['phone'] ?? null,
                role: $lockedSession->account_type,
                sponsorCode: $lockedSession->referral_code,
                agentDetails: $lockedSession->account_type === 'agent' ? [
                    'agency_name'                 => $personal['agency_name'] ?: null,
                    'license_number'              => $personal['license_number'] ?: null,
                    'business_address'            => $personal['residential_address'] ?? null,
                    'city'                        => $personal['city'] ?? null,
                    'state'                       => $personal['state'] ?? null,
                    'country'                     => $personal['nationality'] ?? 'Nigeria',
                    'bank_name'                   => $bank['bank_name'] ?? null,
                    'bank_code'                   => $bank['bank_code'] ?? null,
                    'account_number'              => $bank['account_number'] ?? null,
                    'account_name'                => $bank['account_name'] ?? null,
                    'bank_verification_status'    => $bank['bank_verification_status'] ?? 'unverified',
                    'bank_verified_at'            => $bank['bank_verified_at'] ?? null,
                    'bank_verification_reference' => $bank['bank_verification_reference'] ?? null,
                ] : [],
                profileDetails: [
                    'date_of_birth'       => $personal['date_of_birth'] ?? null,
                    'residential_address' => $personal['residential_address'] ?? null,
                    'state'               => $personal['state'] ?? null,
                    'lga'                 => $personal['lga'] ?? null,
                    'city'                => $personal['city'] ?? null,
                    'nationality'         => $personal['nationality'] ?? 'Nigeria',
                ],
            );

            $user = $this->registerUserAction->execute($dto);

            // Move optional profile photograph from staging -> users/{user->id}/photo
            $tempPhoto = ($lockedSession->temp_files_json ?? [])['profile_photo'] ?? null;
            if ($tempPhoto && ! empty($tempPhoto['file_path'])) {
                $disk = $tempPhoto['file_disk'] ?? 'private_kyc';
                if (Storage::disk($disk)->exists($tempPhoto['file_path'])) {
                    $ext = pathinfo($tempPhoto['file_path'], PATHINFO_EXTENSION) ?: 'jpg';
                    $destPhoto = "users/{$user->id}/profile/avatar." . $ext;
                    Storage::disk($disk)->move($tempPhoto['file_path'], $destPhoto);
                    $user->update([
                        'profile_photo_disk' => $disk,
                        'profile_photo_path' => $destPhoto,
                    ]);
                }
            }

            // Move staged KYC documents -> private_kyc/users/{user->id}/kyc and update KycProfile
            $kycProfile = KycProfile::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            foreach ($uploadedDocs as $docType => $docMeta) {
                $srcPath = $docMeta['file_path'] ?? null;
                $disk = $docMeta['file_disk'] ?? 'private_kyc';
                if (! $srcPath || ! Storage::disk($disk)->exists($srcPath)) {
                    continue;
                }

                $filename = basename($srcPath);
                $destPath = "users/{$user->id}/kyc/{$filename}";
                Storage::disk($disk)->move($srcPath, $destPath);

                KycDocument::create([
                    'kyc_profile_id'            => $kycProfile->id,
                    'document_type'             => $docType,
                    'document_number_encrypted' => $docMeta['document_number'] ?? null,
                    'file_disk'                 => $disk,
                    'file_path'                 => $destPath,
                    'file_mime_type'            => $docMeta['file_mime_type'] ?? null,
                    'file_size_bytes'           => $docMeta['file_size_bytes'] ?? null,
                    'document_status'           => 'pending_review',
                ]);
            }

            $kycProfile->update([
                'kyc_status'   => KycStatus::PENDING_REVIEW,
                'nin_hash'     => $kycPayload['nin_hash'] ?? null,
                'submitted_at' => now(),
            ]);

            // Persist immutable Consent audit trail
            foreach ($agreements as $consent) {
                UserConsent::create([
                    'uuid'                    => (string) Str::uuid(),
                    'user_id'                 => $user->id,
                    'registration_session_id' => $lockedSession->id,
                    'consent_type'            => $consent['consent_type'],
                    'agreement_version'       => $consent['agreement_version'],
                    'accepted'                => true,
                    'accepted_at'             => $consent['accepted_at'] ?? now(),
                    'ip_address'              => $consent['ip_address'] ?? $ip,
                    'user_agent'              => $consent['user_agent'] ?? $userAgent,
                ]);
            }

            AuditLog::create([
                'actor_id'    => $user->id,
                'action'      => 'multi_stage_registration_completed',
                'entity_type' => User::class,
                'entity_id'   => $user->id,
                'new_values'  => [
                    'account_type'   => $lockedSession->account_type,
                    'referred_by_id' => $user->referred_by_id,
                    'kyc_status'     => KycStatus::PENDING_REVIEW->value,
                ],
                'ip_address'  => $ip,
                'user_agent'  => $userAgent,
            ]);

            // Scrub plaintext password & mark registration session submitted
            unset($payload['credentials']['password']);
            $lockedSession->update([
                'status'            => 'submitted',
                'completed_user_id' => $user->id,
                'payload_encrypted' => $payload,
                'temp_files_json'   => null,
            ]);

            return $user;
        });
    }

    /**
     * Build sanitized review summary for frontend consumption (never includes passwords or encrypted numbers).
     *
     * @return array<string, mixed>
     */
    public function sanitizeForFrontend(RegistrationSession $session): array
    {
        $payload = $session->payload_encrypted ?? [];
        $creds = $payload['credentials'] ?? [];
        $personal = $payload['personal'] ?? [];
        $bank = $payload['bank'] ?? [];
        $kyc = $payload['kyc'] ?? [];
        $tempFiles = $session->temp_files_json ?? [];
        $docs = [];
        foreach (($tempFiles['kyc_documents'] ?? []) as $docType => $meta) {
            $docs[$docType] = [
                'document_type'   => $docType,
                'original_name'   => $meta['original_name'] ?? 'document',
                'file_mime_type'  => $meta['file_mime_type'] ?? '',
                'file_size_bytes' => $meta['file_size_bytes'] ?? 0,
                'uploaded'        => true,
            ];
        }

        return [
            'uuid'                => $session->uuid,
            'account_type'        => $session->account_type,
            'referral_code'       => $session->referral_code ?? '',
            'current_stage'       => $session->current_stage,
            'max_completed_stage' => $session->max_completed_stage,
            'credentials'         => [
                'first_name' => $creds['first_name'] ?? '',
                'last_name'  => $creds['last_name'] ?? '',
                'email'      => $creds['email'] ?? '',
                'phone'      => $creds['phone'] ?? '',
            ],
            'personal' => [
                'date_of_birth'       => $personal['date_of_birth'] ?? '',
                'residential_address' => $personal['residential_address'] ?? '',
                'state'               => $personal['state'] ?? '',
                'lga'                 => $personal['lga'] ?? '',
                'city'                => $personal['city'] ?? '',
                'nationality'         => $personal['nationality'] ?? 'Nigeria',
                'agency_name'         => $personal['agency_name'] ?? '',
                'license_number'      => $personal['license_number'] ?? '',
                'has_profile_photo'   => ! empty($tempFiles['profile_photo']['file_path']),
                'profile_photo_name'  => $tempFiles['profile_photo']['name'] ?? null,
            ],
            'bank' => [
                'bank_code'                => $bank['bank_code'] ?? '',
                'bank_name'                => $bank['bank_name'] ?? '',
                'account_number_last4'     => $bank['account_number_last4'] ?? '',
                'account_name'             => $bank['account_name'] ?? '',
                'bank_verification_status' => $bank['bank_verification_status'] ?? 'unverified',
            ],
            'kyc' => [
                'nin_last4'     => $kyc['nin_last4'] ?? '',
                'kyc_documents' => $docs,
            ],
            'accepted_agreements' => collect($payload['agreements'] ?? [])->pluck('consent_type')->all(),
        ];
    }
}
