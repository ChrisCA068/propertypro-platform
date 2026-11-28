<?php

namespace App\Http\Controllers\Partner;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\ImportItemStatus;
use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerListingImport;
use App\Domains\Partner\Models\PartnerUser;
use App\Domains\Partner\Services\PartnerCsvFeedParserService;
use App\Domains\Partner\Services\PartnerListingFeedIngestionService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\CsvExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerPortalController extends Controller
{
    public function __construct(
        private readonly PartnerListingFeedIngestionService $ingestionService,
        private readonly PartnerCsvFeedParserService $csvParser,
        private readonly CsvExportService $csvExport,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $memberships = PartnerUser::query()
            ->where('user_id', $user->id)
            ->where('status', PartnerMemberStatus::ACTIVE)
            ->whereHas('partner', fn ($q) => $q->where('verification_status', PartnerVerificationStatus::VERIFIED))
            ->with([
                'partner' => fn ($q) => $q
                    ->select(['id', 'name', 'slug', 'partner_type', 'verification_status'])
                    ->with([
                        'listingFeeds' => fn ($fq) => $fq
                            ->select(['id', 'uuid', 'partner_id', 'name', 'source_type', 'status', 'last_ingested_at'])
                            ->withCount([
                                'imports as imported_count' => fn ($iq) => $iq->where('status', ImportItemStatus::IMPORTED),
                                'imports as updated_count'  => fn ($iq) => $iq->where('status', ImportItemStatus::UPDATED),
                                'imports as skipped_count'  => fn ($iq) => $iq->where('status', ImportItemStatus::SKIPPED_UNCHANGED),
                                'imports as rejected_count' => fn ($iq) => $iq->where('status', ImportItemStatus::REJECTED),
                            ])
                            ->orderByDesc('id'),
                    ]),
            ])
            ->orderBy('partner_id')
            ->get();

        $requestedPartnerId = $request->integer('partner_id');
        if ($requestedPartnerId > 0) {
            $requestedPartner = Partner::find($requestedPartnerId);
            if ($requestedPartner !== null) {
                $this->authorizeMembership($user, $requestedPartner, false);
            } else {
                abort(403, 'You do not have active access to the requested partner workspace.');
            }
        }

        $partnersData = $memberships->map(function (PartnerUser $m): array {
            $p = $m->partner;
            $canSubmit = in_array($m->role, [PartnerMemberRole::OWNER, PartnerMemberRole::ADMIN], true);

            return [
                'id'           => $p->id,
                'name'         => $p->name,
                'partner_type' => $p->partner_type->value,
                'member_role'  => $m->role->value,
                'can_submit'   => $canSubmit,
                'feeds'        => $p->listingFeeds->map(fn (PartnerListingFeed $f) => [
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
                ])->values()->all(),
            ];
        })->values()->all();

        $selectedPartnerId = $requestedPartnerId > 0
            ? $requestedPartnerId
            : ($partnersData[0]['id'] ?? null);

        return Inertia::render('Partner/Portal', [
            'partners'          => $partnersData,
            'selectedPartnerId' => $selectedPartnerId,
        ]);
    }

    public function imports(Request $request, Partner $partner, PartnerListingFeed $feed): Response
    {
        $membership = $this->authorizeMembership($request->user(), $partner, false);
        abort_if($feed->partner_id !== $partner->id, 404);

        $validStatuses = array_column(ImportItemStatus::cases(), 'value');
        [$query, $statusFilter, $search] = $this->buildImportsQuery($request, $partner, $feed, $validStatuses);

        $imports = $query->paginate(15)->withQueryString()->through(fn (PartnerListingImport $item) => [
            'id'                  => $item->id,
            'external_listing_id' => $item->external_listing_id,
            'status'              => $item->status->value,
            'error_message'       => $item->error_message,
            'payload_hash'        => substr((string) $item->payload_hash, 0, 12),
            'imported_at'         => $item->imported_at?->toDayDateTimeString(),
            'updated_at'          => $item->updated_at?->toDayDateTimeString(),
            'property'            => $item->property ? [
                'title'  => $item->property->title,
                'status' => $item->property->status->value,
            ] : null,
        ]);

        $counts = [
            'imported'          => $feed->imports()->where('status', ImportItemStatus::IMPORTED)->count(),
            'updated'           => $feed->imports()->where('status', ImportItemStatus::UPDATED)->count(),
            'skipped_unchanged' => $feed->imports()->where('status', ImportItemStatus::SKIPPED_UNCHANGED)->count(),
            'rejected'          => $feed->imports()->where('status', ImportItemStatus::REJECTED)->count(),
        ];

        return Inertia::render('Partner/FeedImports', [
            'partner' => [
                'id'          => $partner->id,
                'name'        => $partner->name,
                'member_role' => $membership->role->value,
                'can_submit'  => in_array($membership->role, [PartnerMemberRole::OWNER, PartnerMemberRole::ADMIN], true),
            ],
            'feed' => [
                'id'               => $feed->id,
                'uuid'             => $feed->uuidString(),
                'name'             => $feed->name,
                'source_type'      => $feed->source_type->value,
                'status'           => $feed->status->value,
                'last_ingested_at' => $feed->last_ingested_at?->toDayDateTimeString(),
                'counts'           => $counts,
            ],
            'imports'  => $imports,
            'filters'  => [
                'status' => $statusFilter,
                'search' => $search,
            ],
            'statuses' => $validStatuses,
        ]);
    }

    public function exportImports(Request $request, Partner $partner, PartnerListingFeed $feed): StreamedResponse
    {
        $this->authorizeMembership($request->user(), $partner, false);
        abort_if($feed->partner_id !== $partner->id, 404);

        $validStatuses = array_column(ImportItemStatus::cases(), 'value');
        [$query] = $this->buildImportsQuery($request, $partner, $feed, $validStatuses);

        return $this->csvExport->streamQuery(
            $query,
            "partner-feed-{$feed->id}-imports.csv",
            ['External Listing ID', 'Import Status', 'Listing Title', 'Listing Status', 'Error / Quarantine Reason', 'Payload Hash', 'Imported At'],
            static fn (PartnerListingImport $item): array => [
                $item->external_listing_id,
                $item->status->value,
                $item->property?->title ?? '',
                $item->property?->status?->value ?? '',
                $item->error_message ?? '',
                substr((string) $item->payload_hash, 0, 12),
                $item->imported_at?->toDateTimeString() ?? $item->updated_at?->toDateTimeString() ?? '',
            ]
        );
    }

    /**
     * @param array<int, string> $validStatuses
     * @return array{0: \Illuminate\Database\Eloquent\Builder, 1: string, 2: string}
     */
    private function buildImportsQuery(Request $request, Partner $partner, PartnerListingFeed $feed, array $validStatuses): array
    {
        $statusFilter = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $query = PartnerListingImport::query()
            ->where('partner_listing_feed_id', $feed->id)
            ->where('partner_id', $partner->id)
            ->with('property:id,title,status')
            ->orderByDesc('id');

        if ($statusFilter !== '' && $statusFilter !== 'all' && in_array($statusFilter, $validStatuses, true)) {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = 'all';
        }

        if ($search !== '') {
            $query->where('external_listing_id', 'like', '%' . $search . '%');
        }

        return [$query, $statusFilter, $search];
    }

    public function ingest(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
        $membership = $this->authorizeMembership($request->user(), $partner, true);
        abort_if($feed->partner_id !== $partner->id, 404);

        if ($feed->source_type !== FeedSourceType::JSON_PUSH) {
            return back()->withInput()->withErrors([
                'feed' => 'Only JSON push feeds may be submitted through the partner portal.',
            ]);
        }

        $items = $this->extractItemsFromRequest($request);

        try {
            $summary = $this->ingestionService->ingest($feed, $items, $request->user());

            AuditLog::create([
                'actor_id'    => $request->user()->id,
                'action'      => 'partner.portal.submission',
                'entity_type' => PartnerListingFeed::class,
                'entity_id'   => $feed->id,
                'old_values'  => null,
                'new_values'  => [
                    'partner_id'  => $partner->id,
                    'feed_id'     => $feed->id,
                    'member_role' => $membership->role->value,
                    'item_count'  => count($items),
                    'summary'     => $summary,
                ],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'created_at'  => now(),
            ]);

            return back()->with(
                'success',
                "Batch processed: imported={$summary['imported']}, updated={$summary['updated']}, skipped={$summary['skipped_unchanged']}, rejected={$summary['rejected']}."
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['feed' => $e->getMessage()]);
        }
    }

    public function uploadCsv(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
        $membership = $this->authorizeMembership($request->user(), $partner, true);
        abort_if($feed->partner_id !== $partner->id, 404);

        if ($feed->source_type !== FeedSourceType::CSV_UPLOAD) {
            return back()->withErrors([
                'file' => 'CSV uploads are only accepted on feeds with source type csv_upload.',
            ]);
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'max:2048'],
        ]);

        try {
            $items = $this->csvParser->parseUploadedFile($validated['file']);
            $summary = $this->ingestionService->ingest($feed, $items, $request->user());

            AuditLog::create([
                'actor_id'    => $request->user()->id,
                'action'      => 'partner.portal.csv_submission',
                'entity_type' => PartnerListingFeed::class,
                'entity_id'   => $feed->id,
                'old_values'  => null,
                'new_values'  => [
                    'partner_id'  => $partner->id,
                    'feed_id'     => $feed->id,
                    'member_role' => $membership->role->value,
                    'item_count'  => count($items),
                    'summary'     => $summary,
                ],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'created_at'  => now(),
            ]);

            return back()->with(
                'success',
                "CSV batch processed: imported={$summary['imported']}, updated={$summary['updated']}, skipped={$summary['skipped_unchanged']}, rejected={$summary['rejected']}."
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
    }

    public function storeFeed(Request $request, Partner $partner): RedirectResponse
    {
        $membership = $this->authorizeMembership($request->user(), $partner, true);

        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:150'],
            'source_type' => ['required', Rule::in([FeedSourceType::JSON_PUSH->value, FeedSourceType::CSV_UPLOAD->value])],
        ]);

        $feed = DB::transaction(function () use ($request, $partner, $membership, $validated): PartnerListingFeed {
            $feed = PartnerListingFeed::create([
                'partner_id'    => $partner->id,
                'name'          => trim($validated['name']),
                'source_type'   => $validated['source_type'],
                'status'        => FeedStatus::ACTIVE,
                'created_by_id' => $request->user()->id,
            ]);

            AuditLog::create([
                'actor_id'    => $request->user()->id,
                'action'      => 'partner.portal.feed_created',
                'entity_type' => PartnerListingFeed::class,
                'entity_id'   => $feed->id,
                'old_values'  => null,
                'new_values'  => [
                    'partner_id'  => $partner->id,
                    'name'        => $feed->name,
                    'source_type' => $feed->source_type->value,
                    'status'      => FeedStatus::ACTIVE->value,
                    'member_role' => $membership->role->value,
                ],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'created_at'  => now(),
            ]);

            return $feed;
        });

        return back()->with('success', "Listing feed [{$feed->name}] registered.");
    }

    public function updateFeedStatus(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
        $membership = $this->authorizeMembership($request->user(), $partner, true);
        abort_if($feed->partner_id !== $partner->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in([FeedStatus::ACTIVE->value, FeedStatus::PAUSED->value])],
        ]);

        DB::transaction(function () use ($request, $partner, $feed, $membership, $validated): void {
            $locked = PartnerListingFeed::whereKey($feed->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === FeedStatus::DISABLED) {
                throw ValidationException::withMessages([
                    'feed' => 'This feed has been disabled by an administrator and cannot be reactivated from the partner portal.',
                ]);
            }

            if ($locked->status->value === $validated['status']) {
                return;
            }

            $oldStatus = $locked->status->value;
            $locked->update(['status' => $validated['status']]);
            $newStatus = $locked->fresh()->status->value;

            AuditLog::create([
                'actor_id'    => $request->user()->id,
                'action'      => 'partner.portal.feed_status_updated',
                'entity_type' => PartnerListingFeed::class,
                'entity_id'   => $locked->id,
                'old_values'  => ['status' => $oldStatus],
                'new_values'  => [
                    'status'      => $newStatus,
                    'partner_id'  => $partner->id,
                    'member_role' => $membership->role->value,
                ],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'created_at'  => now(),
            ]);
        });

        return back()->with('success', "Feed [{$feed->name}] status updated.");
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractItemsFromRequest(Request $request): array
    {
        if ($request->has('payload_json') && ! $request->has('items')) {
            $rawJson = $request->input('payload_json');
            if (! is_string($rawJson) || trim($rawJson) === '') {
                throw ValidationException::withMessages([
                    'payload_json' => 'Please provide a non-empty JSON array of listing items.',
                ]);
            }

            try {
                $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw ValidationException::withMessages([
                    'payload_json' => 'The submitted JSON payload is malformed.',
                ]);
            }

            if (! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'payload_json' => 'The JSON payload must decode to an array of listing items.',
                ]);
            }

            $validated = Validator::make(['items' => $decoded], [
                'items'   => ['required', 'array', 'min:1', 'max:' . PartnerListingFeedIngestionService::MAX_BATCH_SIZE],
                'items.*' => ['required', 'array'],
            ])->validate();

            return $validated['items'];
        }

        $validated = $request->validate([
            'items'   => ['required', 'array', 'min:1', 'max:' . PartnerListingFeedIngestionService::MAX_BATCH_SIZE],
            'items.*' => ['required', 'array'],
        ]);

        return $validated['items'];
    }

    private function authorizeMembership(User $user, Partner $partner, bool $requireSubmitter): PartnerUser
    {
        if ($partner->verification_status !== PartnerVerificationStatus::VERIFIED) {
            abort(403, 'Partner must be verified to access the partner portal.');
        }

        $membership = PartnerUser::query()
            ->where('partner_id', $partner->id)
            ->where('user_id', $user->id)
            ->where('status', PartnerMemberStatus::ACTIVE)
            ->first();

        if ($membership === null) {
            abort(403, 'You do not have an active membership for this partner.');
        }

        if ($requireSubmitter && ! in_array($membership->role, [PartnerMemberRole::OWNER, PartnerMemberRole::ADMIN], true)) {
            abort(403, 'Only partner owners and admins may submit listing batches.');
        }

        return $membership;
    }
}
