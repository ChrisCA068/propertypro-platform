<?php

namespace App\Http\Controllers\Kyc;

use App\Domains\KYC\Models\KycDocument;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KycDocumentController extends Controller
{
    /**
     * Securely streams a private KYC document after verifying signature and policy authorization.
     */
    public function show(Request $request, KycDocument $kycDocument): StreamedResponse
    {
        // 1. Policy Authorization Check (signed URL does NOT replace authorization)
        Gate::authorize('view', $kycDocument);

        // 2. Audit access log
        DB::table('kyc_document_access_logs')->insert([
            'kyc_document_id' => $kycDocument->id,
            'user_id'         => $request->user()->id,
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
            'accessed_at'     => now(),
        ]);

        // 3. Verify file presence on private disk
        $disk = Storage::disk($kycDocument->file_disk ?? 'local');

        if (! $disk->exists($kycDocument->file_path)) {
            abort(404, 'Document file not found on private storage.');
        }

        return $disk->response($kycDocument->file_path);
    }
}
