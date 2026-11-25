<?php

namespace App\Domains\Agent\Events;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AgentReviewedEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly AgentProfile $agentProfile,
        public readonly AgentStatus $oldStatus,
        public readonly AgentStatus $newStatus,
    ) {}
}
