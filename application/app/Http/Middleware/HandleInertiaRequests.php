<?php

namespace App\Http\Middleware;

use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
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
        $roles = $user ? $user->roles->pluck('name')->all() : [];
        $sessionRole = $user ? $request->session()->get('active_role') : null;

        $activeRole = null;
        if ($user) {
            if ($sessionRole && in_array($sessionRole, $roles, true) && in_array($sessionRole, ['agent', 'investor'], true)) {
                $activeRole = $sessionRole;
            } elseif (in_array('super_admin', $roles, true)) {
                $activeRole = 'super_admin';
            } elseif (in_array('admin', $roles, true)) {
                $activeRole = 'admin';
            } elseif (in_array('compliance_officer', $roles, true)) {
                $activeRole = 'compliance_officer';
            } elseif (in_array('agent', $roles, true)) {
                $activeRole = 'agent';
            } else {
                $activeRole = 'investor';
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'activeRole'     => $activeRole,
                'availableRoles' => array_values(array_intersect(['investor', 'agent'], $roles)),
                'notifications'  => $user ? [
                    'unread_count' => $user->unreadNotifications()->count(),
                    'recent'       => $user->notifications()
                        ->latest()
                        ->take(5)
                        ->get()
                        ->map(fn (DatabaseNotification $n) => [
                            'id'         => $n->id,
                            'data'       => $n->data,
                            'read_at'    => $n->read_at?->toIso8601String(),
                            'created_at' => $n->created_at?->diffForHumans(),
                        ])
                        ->values()
                        ->all(),
                ] : ['unread_count' => 0, 'recent' => []],
                'user' => $user ? [
                    'id'                  => $user->id,
                    'uuid'                => $user->uuid,
                    'first_name'          => $user->first_name,
                    'last_name'           => $user->last_name,
                    'name'                => $user->name,
                    'email'               => $user->email,
                    'avatar_url'          => $user->avatar_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($user->avatar_path) : null,
                    'phone'               => $user->phone,
                    'date_of_birth'       => $user->date_of_birth?->format('Y-m-d'),
                    'residential_address' => $user->residential_address,
                    'state'               => $user->state,
                    'lga'                 => $user->lga,
                    'city'                => $user->city,
                    'nationality'         => $user->nationality,
                    'account_status'      => $user->account_status?->value ?? 'active',
                    'referral_code'       => $user->referral_code,
                    'roles'               => $roles,
                    'permissions'         => $user->getAllPermissions()->pluck('name')->all(),
                    'agent_status'        => $user->agentProfile?->agent_status?->value,
                    'kyc_status'          => $user->kycProfile?->kyc_status?->value ?? 'unsubmitted',
                    'email_verified'      => $user->hasVerifiedEmail(),
                    'has_partner_portal'  => $user->partnerMemberships()
                        ->where('status', PartnerMemberStatus::ACTIVE)
                        ->whereHas('partner', fn ($q) => $q->where('verification_status', PartnerVerificationStatus::VERIFIED))
                        ->exists(),
                ] : null,
            ],
            'siteBranding' => function () {
                try {
                    $svc = app(\App\Domains\Settings\Services\PlatformSettingsService::class);
                    $logoPath = $svc->getValue('branding', 'site_logo_path');
                    $menuJson = $svc->getValue('frontend', 'header_menu');

                    return [
                        'logo_url'    => $logoPath ? \Illuminate\Support\Facades\Storage::disk('public')->url($logoPath) : null,
                        'header_menu' => $menuJson ? (json_decode((string) $menuJson, true) ?: []) : [],
                    ];
                } catch (\Throwable) {
                    return ['logo_url' => null, 'header_menu' => []];
                }
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
