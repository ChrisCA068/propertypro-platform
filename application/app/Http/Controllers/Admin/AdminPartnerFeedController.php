<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Services\PartnerListingFeedIngestionService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class AdminPartnerFeedController extends Controller
{
    public function __construct(
        private readonly PartnerListingFeedIngestionService $ingestionService,
    ) {}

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
}
