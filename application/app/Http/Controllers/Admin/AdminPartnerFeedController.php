<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Partner\Enums\ApiPullAuthType;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\ImportItemStatus;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Jobs\SyncPartnerApiFeedJob;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerListingImport;
use App\Domains\Partner\Services\PartnerApiPullService;
use App\Domains\Partner\Services\PartnerCsvFeedParserService;
use App\Domains\Partner\Services\PartnerListingFeedIngestionService;
use App\Http\Controllers\Controller;
use App\Support\CsvExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminPartnerFeedController extends Controller
{
    public function __construct(
        private readonly PartnerListingFeedIngestionService $ingestionService,
        private readonly PartnerCsvFeedParserService $csvParser,
        private readonly CsvExportService $csvExport,
        private readonly PartnerApiPullService $apiPullService,
    ) {}

    public function imports(Request $request, Partner $partner, PartnerListingFeed $feed): Response
    {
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
                'uuid'   => $item->property->uuid,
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

        return Inertia::render('Admin/Partners/FeedImports', [
            'partner' => [
                'id'                  => $partner->id,
                'name'                => $partner->name,
                'verification_status' => $partner->verification_status->value,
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
        abort_if($feed->partner_id !== $partner->id, 404);

        $validStatuses = array_column(ImportItemStatus::cases(), 'value');
        [$query] = $this->buildImportsQuery($request, $partner, $feed, $validStatuses);

        return $this->csvExport->streamQuery(
            $query,
            "admin-feed-{$feed->id}-imports.csv",
            ['External Listing ID', 'Import Status', 'Property UUID', 'Property Title', 'Property Status', 'Error / Quarantine Reason', 'Payload Hash', 'Imported At'],
            static fn (PartnerListingImport $item): array => [
                $item->external_listing_id,
                $item->status->value,
                $item->property?->uuid ?? '',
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
     * @return array{0: Builder, 1: string, 2: string}
     */
    private function buildImportsQuery(Request $request, Partner $partner, PartnerListingFeed $feed, array $validStatuses): array
    {
        $statusFilter = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $query = PartnerListingImport::query()
            ->where('partner_listing_feed_id', $feed->id)
            ->where('partner_id', $partner->id)
            ->with('property:id,uuid,title,status')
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

    public function store(Request $request, Partner $partner): RedirectResponse
    {
        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:150'],
            'source_type' => ['required', Rule::enum(FeedSourceType::class)],
        ]);

        $feed = PartnerListingFeed::create([
            'partner_id'    => $partner->id,
            'name'          => trim($validated['name']),
            'source_type'   => $validated['source_type'],
            'status'        => FeedStatus::ACTIVE,
            'created_by_id' => $request->user()->id,
        ]);

        AuditLog::create([
            'actor_id'    => $request->user()->id,
            'action'      => 'partner.feed.created',
            'entity_type' => PartnerListingFeed::class,
            'entity_id'   => $feed->id,
            'old_values'  => null,
            'new_values'  => ['partner_id' => $partner->id, 'name' => $feed->name, 'source_type' => $feed->source_type->value],
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'created_at'  => now(),
        ]);

        return back()->with('success', "Listing feed [{$feed->name}] registered.");
    }

    public function updateStatus(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
        abort_if($feed->partner_id !== $partner->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(FeedStatus::class)],
        ]);

        $old = ['status' => $feed->status->value];
        $feed->update(['status' => $validated['status']]);

        AuditLog::create([
            'actor_id'    => $request->user()->id,
            'action'      => 'partner.feed.status_updated',
            'entity_type' => PartnerListingFeed::class,
            'entity_id'   => $feed->id,
            'old_values'  => $old,
            'new_values'  => ['status' => $feed->status->value],
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'created_at'  => now(),
        ]);

        return back()->with('success', "Feed [{$feed->name}] status updated to {$feed->status->value}.");
    }

    public function ingest(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
        abort_if($feed->partner_id !== $partner->id, 404);

        $validated = $request->validate([
            'items'   => ['required', 'array', 'min:1', 'max:' . PartnerListingFeedIngestionService::MAX_BATCH_SIZE],
            'items.*' => ['required', 'array'],
        ]);

        try {
            $summary = $this->ingestionService->ingest($feed, $validated['items'], $request->user());

            return back()->with(
                'success',
                "Feed ingested: imported={$summary['imported']}, updated={$summary['updated']}, skipped={$summary['skipped_unchanged']}, rejected={$summary['rejected']}."
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['feed' => $e->getMessage()]);
        }
    }

    public function uploadCsv(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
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
                'action'      => 'partner.feed.csv_uploaded',
                'entity_type' => PartnerListingFeed::class,
                'entity_id'   => $feed->id,
                'old_values'  => null,
                'new_values'  => [
                    'partner_id' => $partner->id,
                    'feed_id'    => $feed->id,
                    'item_count' => count($items),
                    'summary'    => $summary,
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

    public function configureApiPull(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
        abort_if($feed->partner_id !== $partner->id, 404);

        if ($feed->source_type !== FeedSourceType::API_PULL) {
            return back()->withErrors(['feed' => 'API configuration is only supported on api_pull feeds.']);
        }

        $validated = $request->validate([
            'endpoint_url'          => ['required', 'string', 'max:2048'],
            'auth_type'             => ['required', Rule::enum(ApiPullAuthType::class)],
            'auth_header_name'      => ['nullable', 'string', 'max:100', 'required_if:auth_type,api_key_header'],
            'secret'                => ['nullable', 'string', 'max:1000'],
            'sync_interval_minutes' => ['nullable', 'integer', 'min:15', 'max:1440'],
        ]);

        try {
            $this->apiPullService->validateAndResolveUrl($validated['endpoint_url']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['endpoint_url' => $e->getMessage()]);
        }

        $authType = ApiPullAuthType::from($validated['auth_type']);
        $credentials = $feed->encrypted_credentials;
        $credentialsUpdated = false;

        if ($authType === ApiPullAuthType::NONE) {
            $credentials = null;
            $credentialsUpdated = $feed->encrypted_credentials !== null;
        } elseif (! empty($validated['secret'])) {
            $credentials = ['secret' => $validated['secret']];
            $credentialsUpdated = true;
        }

        $feed->update([
            'endpoint_url'          => trim($validated['endpoint_url']),
            'auth_type'             => $authType,
            'auth_header_name'      => $authType === ApiPullAuthType::API_KEY_HEADER ? trim((string) $validated['auth_header_name']) : null,
            'encrypted_credentials' => $credentials,
            'sync_interval_minutes' => $validated['sync_interval_minutes'] ?? null,
        ]);

        AuditLog::create([
            'actor_id'    => $request->user()->id,
            'action'      => 'partner.feed.api_configured',
            'entity_type' => PartnerListingFeed::class,
            'entity_id'   => $feed->id,
            'old_values'  => null,
            'new_values'  => [
                'partner_id'            => $partner->id,
                'endpoint_url'          => $feed->endpoint_url,
                'auth_type'             => $authType->value,
                'sync_interval_minutes' => $feed->sync_interval_minutes,
                'credentials_updated'   => $credentialsUpdated,
            ],
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'created_at'  => now(),
        ]);

        return back()->with('success', "API pull configuration saved for [{$feed->name}].");
    }

    public function syncApiPull(Request $request, Partner $partner, PartnerListingFeed $feed): RedirectResponse
    {
        abort_if($feed->partner_id !== $partner->id, 404);

        if ($partner->verification_status !== PartnerVerificationStatus::VERIFIED) {
            return back()->withErrors(['feed' => 'Only verified partners may sync API pull feeds.']);
        }

        if ($feed->source_type !== FeedSourceType::API_PULL || $feed->status !== FeedStatus::ACTIVE) {
            return back()->withErrors(['feed' => 'Only active api_pull feeds may be synchronized.']);
        }

        if (empty($feed->endpoint_url)) {
            return back()->withErrors(['feed' => 'Configure an HTTPS endpoint URL before syncing this feed.']);
        }

        SyncPartnerApiFeedJob::dispatch($feed->id, $request->user()->id);

        return back()->with('success', "API pull synchronization queued for [{$feed->name}].");
    }
}
