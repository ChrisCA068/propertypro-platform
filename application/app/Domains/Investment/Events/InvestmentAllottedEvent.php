<?php

namespace App\Domains\Investment\Events;

use App\Domains\Investment\Models\Investment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class InvestmentAllottedEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Investment $investment
    ) {}
}
