<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Models\RegistrationSession;
use App\Domains\Auth\Models\UserConsent;
use App\Domains\KYC\Enums\KycDocumentType;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycDocument;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\KYC\Models\KycRequirementConfig;
use App\Models\User;
use Database\Seeders\KycRequirementSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(KycRequirementSeeder::class);
    Storage::fake('private_kyc');
});

function extractResumeToken(\Illuminate\Testing\TestResponse $response): string
{
    $page = $response->viewData('page');

    return (string) ($page['props']['resumeToken'] ?? '');
}

it('completes the full 7-stage agent onboarding wizard with encrypted bank details, private kyc storage, referral attribution, and consents', function () {
    $sponsor = User::factory()->create([
        'email'         => 'sponsor@propertypro.ng',
        'phone'         => '+2348011112222',
        'referral_code' => 'SPONS234',
    ]);
    $sponsor->assignRole('agent');

    // Stage 0: Open registration page with referral code and capture resume token
    $pageResponse = $this->get('/register?ref=SPONS234');
    $pageResponse->assertOk();
    $token = extractResumeToken($pageResponse);
    expect($token)->not->toBeEmpty();

    // Verify referral AJAX endpoint
    $this->postJson(route('register.verify-referral'), ['referral_code' => 'SPONS234'])
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('code', 'SPONS234');

    // Stage 1: Account Type + Referral
    $this->post(route('register.stage.1'), [
        'resume_token'  => $token,
        'account_type'  => 'agent',
        'referral_code' => 'SPONS234',
    ])->assertSessionHasNoErrors();

    // Stage 2: Login Credentials
    $this->post(route('register.stage.2'), [
        'resume_token'          => $token,
        'first_name'            => 'Amina',
        'last_name'             => 'Bello',
        'email'                 => 'amina.bello@example.ng',
        'phone'                 => '+2348099988776',
        'password'              => 'SecurePass#2026!',
        'password_confirmation' => 'SecurePass#2026!',
    ])->assertSessionHasNoErrors();

    // Stage 3: Personal Info + Profile Photo
    $this->post(route('register.stage.3'), [
        'resume_token'        => $token,
        'date_of_birth'       => '1991-05-14',
        'residential_address' => '14 Adeola Odeku Street, Victoria Island',
        'state'               => 'Lagos',
        'lga'                 => 'Eti-Osa',
        'city'                => 'Victoria Island',
        'nationality'         => 'Nigerian',
        'agency_name'         => 'Bello Realty Partners',
        'license_number'      => 'LASRERA-88412',
        'profile_photo'       => UploadedFile::fake()->image('amina.jpg', 300, 300),
    ])->assertSessionHasNoErrors();

    // Verify bank resolution AJAX endpoint (deterministic sandbox in testing)
    $this->postJson(route('register.verify-bank'), [
        'resume_token'   => $token,
        'bank_code'      => '058',
        'account_number' => '0123456789',
        'account_name'   => 'Amina Bello',
    ])->assertOk()->assertJsonPath('verified', true);

    // Stage 4: Agent Bank Information
    $this->post(route('register.stage.4'), [
        'resume_token'   => $token,
        'bank_code'      => '058',
        'bank_name'      => 'Guaranty Trust Bank (GTBank)',
        'account_number' => '0123456789',
        'account_name'   => 'Amina Bello',
    ])->assertSessionHasNoErrors();

    // Stage 5: Upload Agent mandatory KYC docs into private_kyc staging
    foreach ([
        KycDocumentType::NIN_EVIDENCE->value,
        KycDocumentType::GOVERNMENT_ID->value,
        KycDocumentType::PASSPORT_PHOTO->value,
        KycDocumentType::PROOF_OF_ADDRESS->value,
    ] as $docType) {
        $this->postJson(route('register.kyc.upload'), [
            'resume_token'  => $token,
            'document_type' => $docType,
            'document_file' => UploadedFile::fake()->create("{$docType}.pdf", 250, 'application/pdf'),
        ])->assertOk()->assertJsonPath('status', 'uploaded');
    }

    $this->post(route('register.stage.5'), [
        'resume_token' => $token,
        'nin_number'   => '12345678901',
    ])->assertSessionHasNoErrors();

    // Stage 6: Agent Agreements
    $this->post(route('register.stage.6'), [
        'resume_token'      => $token,
        'accepted_consents' => [
            'terms_and_conditions',
            'privacy_policy',
            'data_processing',
            'agent_affiliate_agreement',
        ],
    ])->assertSessionHasNoErrors();

    // Stage 7: Final submission
    $submitResponse = $this->post(route('register.submit'), [
        'resume_token' => $token,
    ]);
    $submitResponse->assertRedirect(route('agent.onboarding'));

    $user = User::where('email', 'amina.bello@example.ng')->firstOrFail();
    expect($user->hasRole('agent'))->toBeTrue();
    expect($user->hasRole('investor'))->toBeFalse();
    expect($user->referred_by_id)->toBe($sponsor->id);
    expect($user->city)->toBe('Victoria Island');
    expect($user->state)->toBe('Lagos');
    expect($user->profile_photo_path)->not->toBeNull();
    Storage::disk('private_kyc')->assertExists($user->profile_photo_path);

    // Agent bank details saved encrypted & masked
    $agentProfile = AgentProfile::where('user_id', $user->id)->firstOrFail();
    expect($agentProfile->agent_status)->toBe(AgentStatus::PENDING_REVIEW);
    expect($agentProfile->bank_code)->toBe('058');
    expect($agentProfile->account_number_last4)->toBe('6789');
    expect($agentProfile->account_number_encrypted)->toBe('0123456789');
    expect($agentProfile->agency_name)->toBe('Bello Realty Partners');

    // KYC profile & documents moved into permanent private vault + NIN hashed
    $kycProfile = KycProfile::with('documents')->where('user_id', $user->id)->firstOrFail();
    expect($kycProfile->kyc_status)->toBe(KycStatus::PENDING_REVIEW);
    expect($kycProfile->nin_hash)->toBe(hash_hmac('sha256', '12345678901', (string) config('app.key')));
    expect($kycProfile->documents)->toHaveCount(4);
    foreach ($kycProfile->documents as $doc) {
        Storage::disk('private_kyc')->assertExists($doc->file_path);
    }

    // Consents persisted
    expect(UserConsent::where('user_id', $user->id)->count())->toBe(4);

    // Registration session marked submitted & raw password scrubbed
    $session = RegistrationSession::where('completed_user_id', $user->id)->firstOrFail();
    expect($session->status)->toBe('submitted');
    expect($session->payload_encrypted['credentials']['password'] ?? null)->toBeNull();

    // Idempotent retry on submit does not duplicate user
    app(\App\Domains\Auth\Services\MultiStageRegistrationService::class)->submitFinal($session);
    expect(User::where('email', 'amina.bello@example.ng')->count())->toBe(1);
});

it('skips stage 4 bank details automatically for investor onboarding and creates no agent profile', function () {
    $pageResponse = $this->get('/register');
    $token = extractResumeToken($pageResponse);

    $this->post(route('register.stage.1'), [
        'resume_token' => $token,
        'account_type' => 'investor',
    ])->assertSessionHasNoErrors();

    $this->post(route('register.stage.2'), [
        'resume_token'          => $token,
        'first_name'            => 'Chinedu',
        'last_name'             => 'Okafor',
        'email'                 => 'chinedu@investor.ng',
        'phone'                 => '+2348033334444',
        'password'              => 'InvestSafe#2026!',
        'password_confirmation' => 'InvestSafe#2026!',
    ])->assertSessionHasNoErrors();

    $this->post(route('register.stage.3'), [
        'resume_token'        => $token,
        'date_of_birth'       => '1988-09-20',
        'residential_address' => '8 Maitama Close',
        'state'               => 'FCT Abuja',
        'lga'                 => 'Abuja Municipal',
        'city'                => 'Abuja',
        'nationality'         => 'Nigerian',
    ])->assertSessionHasNoErrors();

    $session = RegistrationSession::firstOrFail();
    // Auto-advanced directly from stage 3 to stage 5
    expect($session->current_stage)->toBe(5);
    expect($session->max_completed_stage)->toBe(4);

    // Attempting to submit Stage 4 as an Investor is rejected
    $this->post(route('register.stage.4'), [
        'resume_token'   => $token,
        'bank_code'      => '058',
        'account_number' => '0123456789',
        'account_name'   => 'Chinedu Okafor',
    ])->assertSessionHasErrors('stage');

    // Investor mandatory KYC docs (NIN Evidence, Government ID, Passport Photo; Proof of Address optional)
    foreach ([
        KycDocumentType::NIN_EVIDENCE->value,
        KycDocumentType::GOVERNMENT_ID->value,
        KycDocumentType::PASSPORT_PHOTO->value,
    ] as $docType) {
        $this->postJson(route('register.kyc.upload'), [
            'resume_token'  => $token,
            'document_type' => $docType,
            'document_file' => UploadedFile::fake()->create("{$docType}.png", 120, 'image/png'),
        ])->assertOk();
    }

    $this->post(route('register.stage.5'), [
        'resume_token' => $token,
    ])->assertSessionHasNoErrors();

    $this->post(route('register.stage.6'), [
        'resume_token'      => $token,
        'accepted_consents' => [
            'terms_and_conditions',
            'privacy_policy',
            'data_processing',
            'investor_risk_declaration',
        ],
    ])->assertSessionHasNoErrors();

    $this->post(route('register.submit'), [
        'resume_token' => $token,
    ])->assertRedirect(route('dashboard'));

    $investor = User::where('email', 'chinedu@investor.ng')->firstOrFail();
    expect($investor->hasRole('investor'))->toBeTrue();
    expect(AgentProfile::where('user_id', $investor->id)->exists())->toBeFalse();
    expect(UserConsent::where('user_id', $investor->id)->pluck('consent_type')->all())
        ->toContain('investor_risk_declaration');
});

it('blocks invalid referrals, self-referrals, stage skipping, and supports save and resume links', function () {
    $sponsor = User::factory()->create([
        'email'         => 'selfref@example.ng',
        'phone'         => '+2348055556666',
        'referral_code' => 'SELF8888',
    ]);

    $pageResponse = $this->get('/register');
    $token = extractResumeToken($pageResponse);

    // Invalid referral fails validation without assigning fallback sponsor
    $this->post(route('register.stage.1'), [
        'resume_token'  => $token,
        'account_type'  => 'investor',
        'referral_code' => 'INVALID99',
    ])->assertSessionHasErrors('referral_code');

    // Stage skip attempt (stage 6 before stage 1/2) fails
    $this->post(route('register.stage.6'), [
        'resume_token'      => $token,
        'accepted_consents' => ['terms_and_conditions'],
    ])->assertSessionHasErrors('stage');

    // Self-referral via matching sponsor email on Stage 2 is blocked
    $this->post(route('register.stage.1'), [
        'resume_token'  => $token,
        'account_type'  => 'investor',
        'referral_code' => 'SELF8888',
    ])->assertSessionHasNoErrors();

    $this->post(route('register.stage.2'), [
        'resume_token'          => $token,
        'first_name'            => 'Self',
        'last_name'             => 'Ref',
        'email'                 => 'selfref@example.ng',
        'phone'                 => '+2348055556666',
        'password'              => 'SecurePass#2026!',
        'password_confirmation' => 'SecurePass#2026!',
    ])->assertSessionHasErrors('email');

    // Save & Resume link restores the same session
    $this->get(route('register.resume', ['token' => $token]))
        ->assertRedirect(route('register'))
        ->assertSessionHas('onboarding_token', $token);
});

it('enforces self-service kyc, compliance desk rbac, super admin requirement configuration, and hybrid role switching', function () {
    $investor = User::factory()->create(['email' => 'hybrid@example.ng']);
    $investor->assignRole('investor');

    // Self-service KYC upload & submit
    $this->actingAs($investor)->get(route('kyc.index'))->assertOk();

    foreach ([
        KycDocumentType::NIN_EVIDENCE->value,
        KycDocumentType::GOVERNMENT_ID->value,
        KycDocumentType::PASSPORT_PHOTO->value,
    ] as $docType) {
        $this->actingAs($investor)->post(route('kyc.upload'), [
            'document_type' => $docType,
            'document_file' => UploadedFile::fake()->create("{$docType}.pdf", 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();
    }

    $this->actingAs($investor)->post(route('kyc.submit'))
        ->assertSessionHasNoErrors();

    $kycProfile = KycProfile::where('user_id', $investor->id)->firstOrFail();
    expect($kycProfile->kyc_status)->toBe(KycStatus::PENDING_REVIEW);

    // Regular investor cannot access Admin KYC desk
    $this->actingAs($investor)->get(route('admin.kyc.index'))->assertForbidden();

    // Compliance Officer can view and approve KYC, but cannot change global requirement matrix
    $complianceOfficer = User::factory()->create(['email' => 'compliance@propertypro.ng']);
    $complianceOfficer->assignRole('compliance_officer');

    $this->actingAs($complianceOfficer)->get(route('admin.kyc.index'))->assertOk();
    $this->actingAs($complianceOfficer)->patch(route('admin.kyc.update', $kycProfile->id), [
        'kyc_status'     => KycStatus::APPROVED->value,
        'reviewer_notes' => 'All Nigerian identity documents verified.',
    ])->assertSessionHasNoErrors();

    expect($kycProfile->fresh()->kyc_status)->toBe(KycStatus::APPROVED);

    $this->actingAs($complianceOfficer)->post(route('admin.kyc.requirements'), [
        'requirements' => [[
            'account_type'  => 'investor',
            'document_type' => 'nin_evidence',
            'label'         => 'NIN Slip',
            'is_required'   => true,
            'is_active'     => true,
            'sort_order'    => 1,
        ]],
    ])->assertForbidden();

    // Super Admin can configure KYC requirement matrix
    $superAdmin = User::factory()->create(['email' => 'superadmin@propertypro.ng']);
    $superAdmin->assignRole('super_admin');

    $this->actingAs($superAdmin)->post(route('admin.kyc.requirements'), [
        'requirements' => [[
            'account_type'  => 'investor',
            'document_type' => 'proof_of_address',
            'label'         => 'Utility Bill (Mandatory)',
            'description'   => 'Recent NECO/PHCN bill',
            'is_required'   => true,
            'is_active'     => true,
            'sort_order'    => 4,
        ]],
    ])->assertSessionHasNoErrors();

    expect(
        KycRequirementConfig::where('account_type', 'investor')
            ->where('document_type', 'proof_of_address')
            ->value('is_required')
    )->toBeTruthy();

    // Hybrid role switching: single-role investor gets 403 trying to switch to agent
    $this->actingAs($investor)->post(route('role.switch'), ['role' => 'agent'])
        ->assertForbidden();

    // Grant agent role to make user hybrid Agent + Investor
    $investor->assignRole('agent');
    AgentProfile::create([
        'user_id'      => $investor->id,
        'agent_status' => AgentStatus::APPROVED,
    ]);
    $investor = $investor->fresh(['roles', 'agentProfile']);

    $this->actingAs($investor)
        ->post(route('role.switch'), ['role' => 'agent'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('active_role', 'agent');

    $dashboardAgent = $this->actingAs($investor)->get(route('dashboard'));
    $dashboardAgent->assertOk();
    expect($dashboardAgent->viewData('page')['component'])->toBe('Agent/Dashboard');

    $this->actingAs($investor)
        ->post(route('role.switch'), ['role' => 'investor'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('active_role', 'investor');

    $dashboardInvestor = $this->actingAs($investor)->get(route('dashboard'));
    $dashboardInvestor->assertOk();
    expect($dashboardInvestor->viewData('page')['component'])->toBe('Investor/Dashboard');
});

it('prunes expired onboarding sessions and temp files via artisan command', function () {
    Storage::disk('private_kyc')->put('temp/onboarding/expired-test/nin.pdf', 'dummy');

    RegistrationSession::create([
        'uuid'            => (string) Str::uuid(),
        'token_hash'      => hash('sha256', 'expired-token-value'),
        'account_type'    => 'investor',
        'temp_files_json' => [
            'kyc_documents' => [
                'nin_evidence' => [
                    'file_disk' => 'private_kyc',
                    'file_path' => 'temp/onboarding/expired-test/nin.pdf',
                ],
            ],
        ],
        'status'          => 'in_progress',
        'expires_at'      => now()->subDay(),
    ]);

    $this->artisan('onboarding:prune-expired')->assertSuccessful();

    $session = RegistrationSession::firstOrFail();
    expect($session->status)->toBe('expired');
    Storage::disk('private_kyc')->assertMissing('temp/onboarding/expired-test/nin.pdf');
});
