<?php

namespace App\Console\Commands;

use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Notifications\InstalmentReminderNotification;
use App\Support\SafeNotificationDispatcher;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendInstalmentRemindersCommand extends Command
{
    protected $signature = 'instalments:send-reminders {--days=3 : Days ahead to send upcoming due reminders}';

    protected $description = 'Send email and in-app reminders for upcoming and overdue investment instalments.';

    public function handle(SafeNotificationDispatcher $dispatcher): int
    {
        $daysAhead = max(0, (int) $this->option('days'));
        $today = Carbon::today();
        $windowEnd = $today->copy()->addDays($daysAhead);
        $todayKey = $today->toDateString();

        $instalments = Instalment::with(['investment.user', 'investment.property', 'payments'])
            ->whereNotIn('status', [InstalmentStatus::PAID->value, InstalmentStatus::CANCELLED->value])
            ->whereDate('due_date', '<=', $windowEnd->toDateString())
            ->orderBy('due_date')
            ->get();

        $sentCount = 0;

        foreach ($instalments as $instalment) {
            if ($instalment->remainingBalance() <= 0 || $instalment->hasActiveVerificationPayment()) {
                continue;
            }

            $investor = $instalment->investment?->user;
            if (! $investor) {
                continue;
            }

            $isOverdue = $instalment->isOverdue($today);
            if ($isOverdue && $instalment->status === InstalmentStatus::PENDING) {
                $instalment->update(['status' => InstalmentStatus::OVERDUE]);
            }

            $type = $isOverdue ? 'overdue' : 'upcoming';
            $dedupKey = "instalment-reminder-{$type}-{$instalment->id}-{$todayKey}";

            $sent = $dispatcher->sendUnique(
                $investor,
                new InstalmentReminderNotification($instalment, $type, $dedupKey)
            );

            if ($sent) {
                $sentCount++;
            }
        }

        $this->info("Sent {$sentCount} instalment reminder(s).");

        return self::SUCCESS;
    }
}
