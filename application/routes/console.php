<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('investments:release-expired')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('plots:release-expired')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('commissions:mature-pending')->hourly()->withoutOverlapping();
Schedule::command('onboarding:prune-expired')->daily()->withoutOverlapping();
Schedule::command('instalments:send-reminders')->dailyAt('08:00')->withoutOverlapping();

Schedule::call(function (): void {
    $feeds = \App\Domains\Partner\Models\PartnerListingFeed::query()
        ->where('source_type', \App\Domains\Partner\Enums\FeedSourceType::API_PULL)
        ->where('status', \App\Domains\Partner\Enums\FeedStatus::ACTIVE)
        ->whereNotNull('endpoint_url')
        ->whereNotNull('sync_interval_minutes')
        ->whereHas('partner', fn ($q) => $q->where('verification_status', \App\Domains\Partner\Enums\PartnerVerificationStatus::VERIFIED))
        ->get();

    foreach ($feeds as $feed) {
        if ($feed->last_synced_at === null || $feed->last_synced_at->addMinutes($feed->sync_interval_minutes)->lte(now())) {
            $actorId = $feed->created_by_id ?? \App\Models\User::role('super_admin')->value('id');
            if ($actorId !== null) {
                \App\Domains\Partner\Jobs\SyncPartnerApiFeedJob::dispatch($feed->id, (int) $actorId);
            }
        }
    }
})->everyFifteenMinutes()->name('partners:sync-api-feeds')->withoutOverlapping();
