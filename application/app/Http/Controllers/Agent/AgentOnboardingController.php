<?php

namespace App\Http\Controllers\Agent;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Models\Country;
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
                'country_id'       => $profile->country_id,
                'state_id'         => $profile->state_id,
                'lga_id'           => $profile->lga_id,
                'locality_id'      => $profile->locality_id,
                'district_id'      => $profile->district_id,
                'agent_status'     => $profile->agent_status->value,
                'admin_feedback'   => $profile->admin_feedback,
                'submitted_at'     => $profile->submitted_at?->toFormattedDateString(),
                'reviewed_at'      => $profile->reviewed_at?->toFormattedDateString(),
            ] : null,
            'countries'    => Country::orderBy('name')->get(['id', 'name', 'iso_code']),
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
            'country_id'       => ['nullable', 'integer', 'exists:countries,id'],
            'state_id'         => ['nullable', 'integer', 'exists:states,id'],
            'lga_id'           => ['nullable', 'integer', 'exists:lgas,id'],
            'locality_id'      => ['nullable', 'integer', 'exists:localities,id'],
            'district_id'      => ['nullable', 'integer', 'exists:districts,id'],
        ]);

        $user = $request->user();
        $profile = $user->agentProfile;

        if (! $profile) {
            abort(404, 'Agent profile not found.');
        }

        foreach (['country_id', 'state_id', 'lga_id', 'locality_id', 'district_id'] as $geoKey) {
            if (array_key_exists($geoKey, $validated)) {
                $validated[$geoKey] = ($validated[$geoKey] !== null && $validated[$geoKey] !== '')
                    ? (int) $validated[$geoKey]
                    : null;
            }
        }

        try {
            $profile->update([
                ...$validated,
                'agent_status' => AgentStatus::PENDING_REVIEW,
                'submitted_at' => now(),
            ]);
        } catch (InvalidGeographyHierarchyException $e) {
            return back()->withInput()->withErrors(['geography' => $e->getMessage()]);
        }

        return redirect()->route('agent.onboarding')->with('success', 'Application resubmitted successfully for administrator review.');
    }
}
