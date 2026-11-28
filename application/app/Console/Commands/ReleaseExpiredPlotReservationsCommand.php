<?php

namespace App\Console\Commands;

use App\Domains\Property\Services\EstatePlotInventoryService;
use Illuminate\Console\Command;

class ReleaseExpiredPlotReservationsCommand extends Command
{
    protected $signature = 'plots:release-expired';

    protected $description = 'Release expired plot reservations back to available status with audit logs.';

    public function handle(EstatePlotInventoryService $inventoryService): int
    {
        $releasedCount = $inventoryService->releaseExpiredReservations();

        $this->info("Released {$releasedCount} expired plot reservation(s).");

        return self::SUCCESS;
    }
}
