<?php

use App\Domains\Agent\Actions\ReviewAgentAction;
use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\KYC\Enums\KycDocumentType;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycDocument;
use App\Domains\KYC\Models\KycProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

test('agent approval does not automatically approve kyc status', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $agentUser = User::factory()->create();
    $agentUser->assignRole('agent');

    $agentProfile = AgentProfile::create([
        'user_id'      => $agentUser->id,
        'agency_name'  => 'Premier Realty',
        'agent_status' => AgentStatus::PENDING_REVIEW,
    ]);

    $kycProfile = KycProfile::create([
        'user_id'    => $agentUser->id,
        'kyc_status' => KycStatus::PENDING_REVIEW,
    ]);

    $reviewAction = app(ReviewAgentAction::class);
    $reviewAction->execute($agentProfile, AgentStatus::APPROVED, $admin);

    expect($agentProfile->fresh()->agent_status)->toBe(AgentStatus::APPROVED)
        ->and($kycProfile->fresh()->kyc_status)->toBe(KycStatus::PENDING_REVIEW);
});

test('document number is encrypted at rest in the database', function () {
    $user = User::factory()->create();
    $kycProfile = KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::PENDING_REVIEW,
    ]);

    $plainDocNumber = 'PASSPORT-A99887766';

    $document = KycDocument::create([
        'kyc_profile_id'            => $kycProfile->id,
        'document_type'             => KycDocumentType::PASSPORT,
        'document_number_encrypted' => $plainDocNumber,
        'file_disk'                 => 'local',
        'file_path'                 => 'kyc/passports/doc_1.pdf',
        'file_mime_type'            => 'application/pdf',
        'file_size_bytes'           => 10240,
        'document_status'           => 'submitted',
    ]);

    // Read directly from DB without Eloquent decryption
    $rawRecord = DB::table('kyc_documents')->where('id', $document->id)->first();

    expect($rawRecord->document_number_encrypted)->not->toBe($plainDocNumber)
        ->and($rawRecord->document_number_encrypted)->not->toContain('PASSPORT-A99887766')
        ->and($document->fresh()->document_number_encrypted)->toBe($plainDocNumber);
});

test('document access requires both a valid signed url and policy authorization', function () {
    Storage::fake('local');
    $filePath = 'kyc/national_id/test_id.pdf';
    Storage::disk('local')->put($filePath, 'PRIVATE_IDENTITY_DOCUMENT_CONTENT');

    $owner = User::factory()->create();
    $kycProfile = KycProfile::create([
        'user_id'    => $owner->id,
        'kyc_status' => KycStatus::PENDING_REVIEW,
    ]);

    $document = KycDocument::create([
        'kyc_profile_id'            => $kycProfile->id,
        'document_type'             => KycDocumentType::NATIONAL_ID,
        'document_number_encrypted' => 'ID-12345678',
        'file_disk'                 => 'local',
        'file_path'                 => $filePath,
        'file_mime_type'            => 'application/pdf',
        'file_size_bytes'           => 33,
        'document_status'           => 'submitted',
    ]);

    $validSignedUrl = URL::signedRoute('kyc.documents.show', ['kycDocument' => $document->id]);
    $unsignedUrl = route('kyc.documents.show', ['kycDocument' => $document->id]);

    $unauthorizedUser = User::factory()->create();

    // 1. Valid signed URL accessed by unauthorized user must be rejected with 403 by policy
    $this->actingAs($unauthorizedUser)
        ->get($validSignedUrl)
        ->assertForbidden();

    // 2. Unsigned URL accessed by document owner must be rejected with 403 by signed middleware
    $this->actingAs($owner)
        ->get($unsignedUrl)
        ->assertForbidden();

    // 3. Valid signed URL accessed by document owner must succeed
    $response = $this->actingAs($owner)
        ->get($validSignedUrl);

    $response->assertOk();

    // 4. Verify access log recorded
    $this->assertDatabaseHas('kyc_document_access_logs', [
        'kyc_document_id' => $document->id,
        'user_id'         => $owner->id,
    ]);
});

test('compliance officer with review_kyc permission can access document via signed url', function () {
    Storage::fake('local');
    $filePath = 'kyc/proof_of_address/poa.pdf';
    Storage::disk('local')->put($filePath, 'PROOF_OF_ADDRESS_CONTENT');

    $owner = User::factory()->create();
    $kycProfile = KycProfile::create([
        'user_id'    => $owner->id,
        'kyc_status' => KycStatus::PENDING_REVIEW,
    ]);

    $document = KycDocument::create([
        'kyc_profile_id'            => $kycProfile->id,
        'document_type'             => KycDocumentType::UTILITY_BILL,
        'document_number_encrypted' => 'BILL-882211',
        'file_disk'                 => 'local',
        'file_path'                 => $filePath,
        'file_mime_type'            => 'application/pdf',
        'file_size_bytes'           => 26,
        'document_status'           => 'submitted',
    ]);

    $complianceOfficer = User::factory()->create();
    $complianceOfficer->givePermissionTo('review_kyc');

    $validSignedUrl = URL::signedRoute('kyc.documents.show', ['kycDocument' => $document->id]);

    $this->actingAs($complianceOfficer)
        ->get($validSignedUrl)
        ->assertOk();

    $this->assertDatabaseHas('kyc_document_access_logs', [
        'kyc_document_id' => $document->id,
        'user_id'         => $complianceOfficer->id,
    ]);
});
