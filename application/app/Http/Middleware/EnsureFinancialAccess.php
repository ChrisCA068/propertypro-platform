<?php

namespace App\Http\Middleware;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\KYC\Enums\KycStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFinancialAccess
{
    /**
     * Handle an incoming request for financial or investment execution.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // 1. Account Status Check
        if ($user->account_status !== AccountStatus::ACTIVE) {
            abort(Response::HTTP_FORBIDDEN, 'Your account is not active for financial transactions.');
        }

        // 2. Email Verification Check
        if (config('propertypro.auth.require_email_verification_for_financials', true) && ! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        // 3. KYC Verification Check
        $kycRequired = config('propertypro.kyc.required_for_investment', true) || config('propertypro.kyc.required_for_withdrawal', true);
        if ($kycRequired && $user->kycProfile?->kyc_status !== KycStatus::APPROVED) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message'    => 'KYC identity verification is required before executing financial transactions.',
                    'kyc_status' => $user->kycProfile?->kyc_status?->value ?? 'unsubmitted',
                ], Response::HTTP_FORBIDDEN);
            }

            return redirect()->route('dashboard')->with('error', 'KYC identity verification is required before executing financial transactions.');
        }

        // 4. Agent Status Check (if performing affiliate transactions)
        if ($user->hasRole('agent') && $user->agentProfile?->agent_status !== AgentStatus::APPROVED) {
            abort(Response::HTTP_FORBIDDEN, 'Your agent account must be approved before performing affiliate financial transactions.');
        }

        return $next($request);
    }
}
