<?php

namespace App\Console\Commands;

use App\Domains\Commission\Actions\MaturePendingCommissionsAction;
use Illuminate\Console\Command;

class MaturePendingCommissionsCommand extends Command
{
    protected $signature = 'commissions:mature-pending';

    protected $description = 'Settle eligible pending-holding affiliate commissions into agent ledger wallets.';

    public function handle(MaturePendingCommissionsAction $action): int
    {
        $matured = $action->execute();
        $this->info('Matured ' . $matured->count() . ' pending commission(s).');

        return self::SUCCESS;
    }
}
