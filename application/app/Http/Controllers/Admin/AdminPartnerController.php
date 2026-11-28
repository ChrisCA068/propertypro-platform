<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Models\Country;
use App\Domains\Partner\Enums\ImportItemStatus;
use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerUser;
use App\Domains\Partner\Services\PartnerVerificationService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminPartnerController extends Controller
{
    public function __construct(
        private readonly PartnerVerificationService $verificationService,
    ) {}

    public function index(): Response
    {
        $partners = Partner::query()
            ->select([
                'id',
                'name',
                'slug',
                'partner_type',
                'registration_number',
                'email',
                'phone',
                'business_address',
                'country_id',
                'state_id',
                'lga_id',
                'locality_id',
                'district_id',
                'verification_status',
                'verified_at',
            ])
            ->with([
                'countryRecord:id,name',
                'stateRecord:id,name',
                'lga:id,name',
                'locality:id,name',
                'district:id,name',
                'memberships.user:id,name,email',
                'listingFeeds' => fn ($query) => $query
                    ->select([
                        'id', 'uuid', 'partner_id', 'name', 'source_type', 'status', 'last_ingested_at',
                        'endpoint_url', 'auth_type', 'auth_header_name', 'encrypted_credentials',
                        'sync_interval_minutes', 'last_synced_at', 'last_sync_status', 'last_sync_error',
                    ])
                    ->withCount([
                        'imports as imported_count' => fn ($q) => $q->where('status', ImportItemStatus::IMPORTED),
                        'imports as updated_count'  => fn ($q) => $q->where('status', ImportItemStatus::UPDATED),
                        'imports as skipped_count'  => fn ($q) => $q->where('status', ImportItemStatus::SKIPPED_UNCHANGED),
                        'imports as rejected_count' => fn ($q) => $q->where('status', ImportItemStatus::REJECTED),
                    ])
                    ->orderByDesc('id'),
            ])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Partner $p) => [
                'id'                  => $p->id,
                'name'                => $p->name,
                'slug'                => $p->slug,
                'partner_type'        => $p->partner_type->value,
                'registration_number' => $p->registration_number,
                'email'               => $p->email,
                'phone'               => $p->phone,
                'business_address'    => $p->business_address,
                'country_id'          => $p->country_id,
                'state_id'            => $p->state_id,
                'lga_id'              => $p->lga_id,
                'locality_id'         => $p->locality_id,
                'district_id'         => $p->district_id,
                'location_label'      => collect([
                    $p->district?->name,
                    $p->locality?->name,
                    $p->lga?->name,
                    $p->stateRecord?->name,
                    $p->countryRecord?->name,
                ])->filter()->implode(', '),
                'verification_status' => $p->verification_status->value,
                'verified_at'         => $p->verified_at?->toDayDateTimeString(),
                'memberships'         => $p->memberships->map(fn (PartnerUser $m) => [
                    'id'     => $m->id,
                    'user_id'=> $m->user_id,
                    'name'   => $m->user?->name,
                    'email'  => $m->user?->email,
                    'role'   => $m->role->value,
                    'status' => $m->status->value,
                ])->values()->all(),
                'feeds'               => $p->listingFeeds->map(fn (PartnerListingFeed $f) => [
                    'id'               => $f->id,
                    'uuid'             => $f->uuidString(),
                    'name'             => $f->name,
                    'source_type'      => $f->source_type->value,
                    'status'           => $f->status->value,
                    'last_ingested_at' => $f->last_ingested_at?->toDayDateTimeString(),
                    'counts'           => [
                        'imported'          => (int) $f->imported_count,
                        'updated'           => (int) $f->updated_count,
                        'skipped_unchanged' => (int) $f->skipped_count,
                        'rejected'          => (int) $f->rejected_count,
                    ],
                    'api_config'       => $f->source_type->value === 'api_pull' ? [
                        'endpoint_url'          => $f->endpoint_url,
                        'auth_type'             => $f->auth_type?->value ?? 'none',
                        'auth_header_name'      => $f->auth_header_name,
                        'has_credentials'       => ! empty($f->encrypted_credentials),
                        'sync_interval_minutes' => $f->sync_interval_minutes,
                        'last_synced_at'        => $f->last_synced_at?->toDayDateTimeString(),
                        'last_sync_status'      => $f->last_sync_status,
                        'last_sync_error'       => $f->last_sync_error,
                    ] : null,
                ])->values()->all(),
            ]);

        return Inertia::render('Admin/Partners/Index', [
            'partners'             => $partners,
            'countries'            => Country::orderBy('name')->get(['id', 'name', 'iso_code']),
            'users'                => User::orderBy('name')->get(['id', 'name', 'email']),
            'partnerTypes'         => array_column(PartnerType::cases(), 'value'),
            'verificationStatuses' => array_column(PartnerVerificationStatus::cases(), 'value'),
            'memberRoles'          => array_column(PartnerMemberRole::cases(), 'value'),
            'memberStatuses'       => array_column(PartnerMemberStatus::cases(), 'value'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePartner($request);

        try {
            $name = trim($validated['name']);
            $baseSlug = Str::slug($name);
            $slug = $baseSlug;
            $counter = 1;
            while (Partner::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$counter}";
                $counter++;
            }

            $partner = Partner::create([
                ...$validated,
                'name'                => $name,
                'slug'                => $slug,
                'verification_status' => PartnerVerificationStatus::PENDING,
                'created_by_id'       => $request->user()->id,
            ]);

            $this->audit($request, 'partner.created', Partner::class, $partner->id, null, [
                'name'         => $partner->name,
                'partner_type' => $partner->partner_type->value,
            ]);

            return back()->with('success', "Partner [{$partner->name}] created.");
        } catch (InvalidGeographyHierarchyException $e) {
            return back()->withInput()->withErrors(['geography' => $e->getMessage()]);
        } catch (QueryException $e) {
            return back()->withInput()->withErrors(['partner' => 'Partner could not be created due to a constraint violation.']);
        }
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        $validated = $this->validatePartner($request);

        try {
            DB::transaction(function () use ($request, $partner, $validated): void {
                $locked = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
                $old = $locked->only(array_keys($validated));

                $locked->update([
                    ...$validated,
                    'name' => trim($validated['name']),
                ]);

                $this->audit($request, 'partner.updated', Partner::class, $locked->id, $old, $locked->only(array_keys($validated)));
            });

            return back()->with('success', "Partner [{$partner->name}] updated.");
        } catch (InvalidGeographyHierarchyException $e) {
            return back()->withInput()->withErrors(['geography' => $e->getMessage()]);
        } catch (QueryException $e) {
            return back()->withInput()->withErrors(['partner' => 'Partner could not be updated due to a constraint violation.']);
        }
    }

    public function verify(Request $request, Partner $partner): RedirectResponse
    {
        $validated = $request->validate([
            'verification_status' => ['required', Rule::in([
                PartnerVerificationStatus::VERIFIED->value,
                PartnerVerificationStatus::REJECTED->value,
                PartnerVerificationStatus::SUSPENDED->value,
            ])],
        ]);

        $status = PartnerVerificationStatus::from($validated['verification_status']);
        $this->verificationService->verify($partner, $status, $request->user());

        return back()->with('success', "Partner [{$partner->name}] status updated to {$status->value}.");
    }

    public function addMember(Request $request, Partner $partner): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role'    => ['required', Rule::enum(PartnerMemberRole::class)],
            'status'  => ['required', Rule::enum(PartnerMemberStatus::class)],
        ]);

        try {
            $membership = PartnerUser::create([
                'partner_id'    => $partner->id,
                'user_id'       => (int) $validated['user_id'],
                'role'          => $validated['role'],
                'status'        => $validated['status'],
                'invited_by_id' => $request->user()->id,
                'joined_at'     => $validated['status'] === PartnerMemberStatus::ACTIVE->value ? now() : null,
            ]);

            $this->audit($request, 'partner.member_added', PartnerUser::class, $membership->id, null, [
                'partner_id' => $partner->id,
                'user_id'    => $membership->user_id,
                'role'       => $membership->role->value,
                'status'     => $membership->status->value,
            ]);

            return back()->with('success', 'Partner member added.');
        } catch (QueryException) {
            return back()->withInput()->withErrors(['membership' => 'User is already a member of this partner.']);
        }
    }

    public function updateMember(Request $request, Partner $partner, PartnerUser $membership): RedirectResponse
    {
        abort_if($membership->partner_id !== $partner->id, 404);

        $validated = $request->validate([
            'role'   => ['required', Rule::enum(PartnerMemberRole::class)],
            'status' => ['required', Rule::enum(PartnerMemberStatus::class)],
        ]);

        $old = ['role' => $membership->role->value, 'status' => $membership->status->value];
        $membership->update([
            'role'      => $validated['role'],
            'status'    => $validated['status'],
            'joined_at' => $validated['status'] === PartnerMemberStatus::ACTIVE->value && ! $membership->joined_at ? now() : $membership->joined_at,
        ]);

        $this->audit($request, 'partner.member_updated', PartnerUser::class, $membership->id, $old, [
            'role'   => $membership->role->value,
            'status' => $membership->status->value,
        ]);

        return back()->with('success', 'Partner membership updated.');
    }

    public function removeMember(Request $request, Partner $partner, PartnerUser $membership): RedirectResponse
    {
        abort_if($membership->partner_id !== $partner->id, 404);

        $old = ['partner_id' => $partner->id, 'user_id' => $membership->user_id];
        $id = $membership->id;
        $membership->delete();

        $this->audit($request, 'partner.member_removed', PartnerUser::class, $id, $old, null);

        return back()->with('success', 'Partner member removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePartner(Request $request): array
    {
        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:200'],
            'partner_type'        => ['required', Rule::enum(PartnerType::class)],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'email'               => ['nullable', 'email', 'max:255'],
            'phone'               => ['nullable', 'string', 'max:40'],
            'business_address'    => ['nullable', 'string', 'max:1000'],
            'country_id'          => ['nullable', 'integer', 'exists:countries,id'],
            'state_id'            => ['nullable', 'integer', 'exists:states,id'],
            'lga_id'              => ['nullable', 'integer', 'exists:lgas,id'],
            'locality_id'         => ['nullable', 'integer', 'exists:localities,id'],
            'district_id'         => ['nullable', 'integer', 'exists:districts,id'],
        ]);

        foreach (['country_id', 'state_id', 'lga_id', 'locality_id', 'district_id'] as $geoKey) {
            if (array_key_exists($geoKey, $validated)) {
                $validated[$geoKey] = ($validated[$geoKey] !== null && $validated[$geoKey] !== '')
                    ? (int) $validated[$geoKey]
                    : null;
            }
        }

        return $validated;
    }

    private function audit(Request $request, string $action, string $entityType, int $entityId, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'actor_id'    => $request->user()->id,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'old_values'  => $old,
            'new_values'  => $new,
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'created_at'  => now(),
        ]);
    }
}
