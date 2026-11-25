<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id'             => $user->id,
                    'uuid'           => $user->uuid,
                    'first_name'     => $user->first_name,
                    'last_name'      => $user->last_name,
                    'name'           => $user->name,
                    'email'          => $user->email,
                    'phone'          => $user->phone,
                    'account_status' => $user->account_status?->value ?? 'active',
                    'referral_code'  => $user->referral_code,
                    'roles'          => $user->roles->pluck('name')->all(),
                    'permissions'    => $user->getAllPermissions()->pluck('name')->all(),
                    'agent_status'   => $user->agentProfile?->agent_status?->value,
                    'kyc_status'     => $user->kycProfile?->kyc_status?->value ?? 'unsubmitted',
                    'email_verified' => $user->hasVerifiedEmail(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
