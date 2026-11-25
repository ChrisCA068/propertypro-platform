<?php

namespace App\Http\Controllers\Auth;

use App\Domains\Auth\Actions\RegisterUserAction;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterAgentRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AgentRegistrationController extends Controller
{
    /**
     * Display the agent registration view.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/RegisterAgent', [
            'referralCode' => $request->query('ref'),
        ]);
    }

    /**
     * Handle an incoming agent registration request.
     */
    public function store(RegisterAgentRequest $request, RegisterUserAction $registerUserAction): RedirectResponse
    {
        $data = $request->validated();

        $agentDetails = [
            'agency_name'      => $request->input('agency_name'),
            'license_number'   => $request->input('license_number'),
            'business_address' => $request->input('business_address'),
            'city'             => $request->input('city'),
            'state'            => $request->input('state'),
            'country'          => $request->input('country'),
        ];

        $dto = new RegisterUserDTO(
            firstName: $data['first_name'],
            lastName: $data['last_name'],
            email: $data['email'],
            password: $data['password'],
            phone: $data['phone'],
            role: 'agent',
            sponsorCode: $data['ref'] ?? null,
            agentDetails: $agentDetails,
        );

        $user = $registerUserAction->execute($dto);

        Auth::login($user);

        return redirect()->route('agent.onboarding');
    }
}
