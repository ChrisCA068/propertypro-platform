<?php

namespace App\Console\Commands;

use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReleaseExpiredInvestmentReservationsCommand extends Command
{
    protected $signature = 'investments:release-expired';

    protected $description = 'Cancel expired pending-payment investment reservations and restore property units.';

    public function handle(): int
    {
        $expiredIds = Investment::where('status', InvestmentStatus::PENDING_PAYMENT)
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<=', now())
            ->pluck('id');

        $releasedCount = 0;

        foreach ($expiredIds as $investmentId) {
            DB::transaction(function () use ($investmentId, &$releasedCount) {
                $investment = Investment::where('id', $investmentId)->lockForUpdate()->first();
                if (! $investment || $investment->status !== InvestmentStatus::PENDING_PAYMENT) {
                    return;
                }

                if (! $investment->reserved_until || $investment->reserved_until->isFuture()) {
                    return;
                }

                $property = Property::where('id', $investment->property_id)->lockForUpdate()->first();
                if ($property) {
                    $unitsToRestore = $investment->investment_model === InvestmentModel::WHOLE
                        ? 1
                        : (int) $investment->units_count;

                    if ($unitsToRestore > 0) {
                        $newAvailable = ($property->available_units ?? 0) + $unitsToRestore;
                        if ($property->total_units !== null) {
                            $newAvailable = min((int) $property->total_units, $newAvailable);
                        }
                        $property->available_units = $newAvailable;
                    }

                    if ($property->status === PropertyStatus::FULLY_FUNDED && ($property->available_units ?? 0) > 0) {
                        $property->status = PropertyStatus::ACTIVE;
                    }

                    $property->save();
                }

                $investment->update([
                    'status' => InvestmentStatus::CANCELLED,
                ]);

                $releasedCount++;
            });
        }

        $this->info("Released {$releasedCount} expired investment reservation(s).");

        return self::SUCCESS;
    }
}
