<?php

namespace App\Http\Controllers;

use App\Domains\LegalOwnership\Enums\DocumentAccessAction;
use App\Domains\LegalOwnership\Models\OwnershipDocument;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\LegalOwnership\Policies\OwnershipDocumentPolicy;
use App\Domains\LegalOwnership\Services\LegalOwnershipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class LegalOwnershipController extends Controller
{
    public function __construct(
        protected LegalOwnershipService $legalOwnershipService
    ) {}

    /**
     * Display the investor's legal ownership register and title certificates.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $records = PropertyOwnershipRecord::with(['property', 'documents', 'transferredToRecord'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('Investor/OwnershipRegister', [
            'records' => $records,
        ]);
    }

    /**
     * Securely download or preview an ownership legal document, logging access.
     */
    public function downloadDocument(Request $request, OwnershipDocument $document): HttpResponse
    {
        $user = $request->user();

        $policy = new OwnershipDocumentPolicy();
        abort_unless(
            $user && $policy->download($user, $document),
            403,
            'Unauthorized access to proprietary ownership instrument.'
        );

        // Record document access and verify policy
        $this->legalOwnershipService->recordDocumentAccess(
            document: $document,
            user: $user,
            action: DocumentAccessAction::FILE_DOWNLOAD,
            ipAddress: $request->ip() ?? '127.0.0.1',
            userAgent: $request->userAgent() ?? 'Unknown Agent',
            reason: 'Investor certificate vault download'
        );

        if (!Storage::disk($document->file_disk)->exists($document->file_path)) {
            // Return generated mock certificate stream for demonstration if file on disk was seeded
            return response(
                "PropertyPro Legal Document Vault\nDocument: {$document->title}\nCertificate: {$document->ownershipRecord?->certificate_number}\nIntegrity Hash: {$document->file_hash_sha256}",
                200,
                [
                    'Content-Type'        => 'text/plain',
                    'Content-Disposition' => 'attachment; filename="' . basename($document->file_path) . '"',
                ]
            );
        }

        return Storage::disk($document->file_disk)->download(
            $document->file_path,
            $document->title . '.' . pathinfo($document->file_path, PATHINFO_EXTENSION)
        );
    }
}
