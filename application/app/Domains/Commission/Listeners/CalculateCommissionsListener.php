<?php

namespace App\Domains\Commission\Listeners;

use App\Domains\Commission\Services\CommissionCalculationService;
use App\Domains\Investment\Events\InvestmentAllottedEvent;

class CalculateCommissionsListener
{
    public function __construct(
        protected CommissionCalculationService $commissionService
    ) {}

    /**
     * Handle the event.
     */
    public function handle(InvestmentAllottedEvent $event): void
    {
        $this->commissionService->calculateForInvestment($event->investment);
    }
}
