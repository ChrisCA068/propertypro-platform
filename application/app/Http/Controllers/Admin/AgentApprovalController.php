<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Agent\Actions\ReviewAgentAction;
use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Geography\Models\Country;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewAgentRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentApprovalController extends Controller
{
    /**
     * Display a listing of agent applications for administrator review.
     */
    public function index(Request $request): Response
    {
        $statusFilter = $request->query('status', AgentStatus::PENDING_REVIEW->value);

        $agents = AgentProfile::with([
            'user',
            'reviewer',
            'territories.countryRecord:id,name',
            'territories.stateRecord:id,name',
            'territories.lga:id,name',
            'territories.locality:id,name',
            'territories.district:id,name',
        ])
            ->when($statusFilter, function ($query, $status) {
                return $query->where('agent_status', $status);
            })
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($profile) => [
                'id'               => $profile->id,
                'user_uuid'        => $profile->user->uuid,
                'name'             => $profile->user->name,
                'email'            => $profile->user->email,
                'phone'            => $profile->user->phone,
                'agency_name'      => $profile->agency_name,
                'license_number'   => $profile->license_number,
                'business_address' => $profile->business_address,
                'city'             => $profile->city,
                'state'                    => $profile->state,
                'country'                  => $profile->country,
                'bank_name'                => $profile->bank_name,
                'account_name'             => $profile->account_name,
                'account_number_last4'     => $profile->account_number_last4,
                'bank_verification_status' => $profile->bank_verification_status,
                'agent_status'             => $profile->agent_status->value,
                'admin_feedback'   => $profile->admin_feedback,
                'submitted_at'     => $profile->submitted_at?->toDayDateTimeString(),
                'reviewed_at'      => $profile->reviewed_at?->toDayDateTimeString(),
                'reviewer_name'    => $profile->reviewer?->name,
                'territories'      => $profile->territories->map(fn ($t) => [
                    'id'         => $t->id,
                    'is_primary' => $t->is_primary,
                    'status'     => $t->status->value,
                    'label'      => collect([
                        $t->district?->name,
                        $t->locality?->name,
                        $t->lga?->name,
                        $t->stateRecord?->name,
                        $t->countryRecord?->name,
                    ])->filter()->implode(', '),
                ])->values()->all(),
            ]);

        return Inertia::render('Admin/Agents/Index', [
            'agents'       => $agents,
            'statusFilter' => $statusFilter,
            'countries'    => Country::orderBy('name')->get(['id', 'name', 'iso_code']),
            'statuses'     => [
                ['value' => AgentStatus::PENDING_REVIEW->value, 'label' => 'Pending Review'],
                ['value' => AgentStatus::CORRECTION_REQUIRED->value, 'label' => 'Correction Required'],
                ['value' => AgentStatus::APPROVED->value, 'label' => 'Approved'],
                ['value' => AgentStatus::REJECTED->value, 'label' => 'Rejected'],
            ],
        ]);
    }

    /**
     * Review, approve, reject, or request corrections on an agent's application.
     */
    public function update(
        ReviewAgentRequest $request,
        AgentProfile $agentProfile,
        ReviewAgentAction $reviewAgentAction
    ): RedirectResponse {
        $newStatus = AgentStatus::from($request->validated('agent_status'));
        $feedback = $request->validated('feedback');

        $reviewAgentAction->execute(
            $agentProfile,
            $newStatus,
            $request->user(),
            $feedback
        );

        return redirect()->back()->with('success', "Agent application successfully updated to {$newStatus->label()}.");
    }
}
