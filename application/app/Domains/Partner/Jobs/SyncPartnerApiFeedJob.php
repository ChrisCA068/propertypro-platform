<?php

namespace App\Domains\Partner\Jobs;

use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Services\PartnerApiPullService;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncPartnerApiFeedJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $feedId,
        public readonly int $actorId,
    ) {}

    public function uniqueId(): string
    {
        return 'sync-partner-api-feed-' . $this->feedId;
    }

    public function handle(PartnerApiPullService $pullService): void
    {
        $feed = PartnerListingFeed::find($this->feedId);
        $actor = User::find($this->actorId);

        if ($feed === null || $actor === null) {
            return;
        }

        $pullService->pull($feed, $actor);
    }
}
