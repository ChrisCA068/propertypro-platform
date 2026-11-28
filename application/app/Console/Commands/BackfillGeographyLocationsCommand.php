<?php

namespace App\Console\Commands;

use App\Domains\Geography\Services\LegacyLocationBackfillService;
use Illuminate\Console\Command;

class BackfillGeographyLocationsCommand extends Command
{
    protected $signature = 'geography:backfill {--dry-run : Report planned updates without modifying database records}';

    protected $description = 'Backfill nullable geographic foreign keys on estates and properties from legacy location columns without guessing ambiguous matches.';

    public function handle(LegacyLocationBackfillService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $report = $service->run($dryRun);

        $mode = $dryRun ? 'DRY RUN' : 'COMMITTED';
        $this->info("Geography Backfill ({$mode})");

        foreach (['estates', 'properties'] as $section) {
            $s = $report[$section];
            $this->line(sprintf(
                '%s: scanned=%d, updated=%d, skipped_existing=%d, unmatched=%d, ambiguous=%d',
                ucfirst($section),
                $s['scanned'],
                $s['updated'],
                $s['skipped_existing'],
                $s['unmatched'],
                $s['ambiguous']
            ));

            foreach ($s['issues'] as $issue) {
                $this->warn("  - {$section}#{$issue['id']}: {$issue['reason']} ({$issue['value']})");
            }
        }

        return self::SUCCESS;
    }
}
