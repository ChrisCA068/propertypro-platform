<?php

namespace App\Http\Controllers\Agent;

use App\Domains\Agent\Enums\AgentStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentOnboardingController extends Controller
{
    /**
     * Display the agent's onboarding status.
     */
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $profile = $user->agentProfile;

        if ($profile && $profile->agent_status === AgentStatus::APPROVED) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Agent/OnboardingStatus', [
            'agentProfile' => $profile ? [
                'agency_name'      => $profile->agency_name,
                'license_number'   => $profile->license_number,
                'business_address' => $profile->business_address,
                'city'             => $profile->city,
                'state'            => $profile->state,
                'country'          => $profile->country,
                'agent_status'     => $profile->agent_status->value,
                'admin_feedback'   => $profile->admin_feedback,
                'submitted_at'     => $profile->submitted_at?->toFormattedDateString(),
                'reviewed_at'      => $profile->reviewed_at?->toFormattedDateString(),
            ] : null,
        ]);
    }

    /**
     * Handle resubmission of corrected agent details.
     */
    public function resubmit(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'agency_name'      => ['required', 'string', 'max:200'],
            'license_number'   => ['nullable', 'string', 'max:100'],
            'business_address' => ['required', 'string', 'max:500'],
            'city'             => ['required', 'string', 'max:100'],
            'state'            => ['required', 'string', 'max:100'],
            'country'          => ['required', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $profile = $user->agentProfile;

        if (! $profile) {
            abort(404, 'Agent profile not found.');
        }

        $profile->update([
            ...$validated,
            'agent_status' => AgentStatus::PENDING_REVIEW,
            'submitted_at' => now(),
        ]);

        return redirect()->route('agent.onboarding')->with('success', 'Application resubmitted successfully for administrator review.');
    }
}
