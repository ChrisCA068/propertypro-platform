<?php

namespace App\Domains\Investment\Services;

use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class InstalmentScheduleService
{
    /**
     * Generate an equal-instalment schedule for an investment without altering total commitment.
     *
     * @return Collection<int, Instalment>
     */
    public function generateSchedule(Investment $investment, int $count = 3, ?Carbon $firstDueDate = null): Collection
    {
        if ($count < 2 || $count > 12) {
            throw new \InvalidArgumentException('Instalment count must be between 2 and 12.');
        }

        $totalSubunits = (int) round((float) $investment->total_amount * 100);
        $baseSubunits = intdiv($totalSubunits, $count);
        $remainderSubunits = $totalSubunits - ($baseSubunits * $count);

        $startDate = ($firstDueDate ?? Carbon::today())->copy();
        $created = collect();

        for ($i = 1; $i <= $count; $i++) {
            $subunits = $i === $count ? ($baseSubunits + $remainderSubunits) : $baseSubunits;
            $amountDue = round($subunits / 100, 2);

            $instalment = Instalment::create([
                'uuid'              => (string) Str::uuid(),
                'investment_id'     => $investment->id,
                'instalment_number' => $i,
                'currency'          => $investment->currency,
                'amount_due'        => $amountDue,
                'amount_paid'       => 0.00,
                'status'            => InstalmentStatus::PENDING,
                'due_date'          => $startDate->copy()->addMonths($i - 1)->toDateString(),
            ]);

            $created->push($instalment);
        }

        return $created;
    }

    /**
     * Compute financial summary metrics across a collection of instalments.
     *
     * @param Collection<int, Instalment> $instalments
     * @return array<string, mixed>
     */
    public function summarize(Collection $instalments, ?Carbon $asOf = null): array
    {
        $now = $asOf ?? Carbon::today();
        $active = $instalments->filter(
            fn (Instalment $item) => $item->status !== InstalmentStatus::CANCELLED
        )->values();

        $totalAmount = round((float) $active->sum(fn (Instalment $item) => (float) $item->amount_due), 2);
        $totalPaid = round((float) $active->sum(fn (Instalment $item) => (float) $item->amount_paid), 2);
        $outstandingBalance = round((float) $active->sum(fn (Instalment $item) => $item->remainingBalance()), 2);

        $overdueItems = $active->filter(fn (Instalment $item) => $item->isOverdue($now));
        $overdueAmount = round((float) $overdueItems->sum(fn (Instalment $item) => $item->remainingBalance()), 2);

        $unpaidSorted = $active
            ->filter(fn (Instalment $item) => $item->status !== InstalmentStatus::PAID && $item->remainingBalance() > 0)
            ->sortBy([
                fn (Instalment $a, Instalment $b) => ($a->due_date?->timestamp ?? 0) <=> ($b->due_date?->timestamp ?? 0),
                fn (Instalment $a, Instalment $b) => $a->instalment_number <=> $b->instalment_number,
            ])
            ->values();

        /** @var Instalment|null $nextItem */
        $nextItem = $unpaidSorted->first();

        return [
            'total_amount'        => $totalAmount,
            'total_paid'          => $totalPaid,
            'outstanding_balance' => $outstandingBalance,
            'overdue_amount'      => $overdueAmount,
            'overdue_count'       => $overdueItems->count(),
            'pending_count'       => $active->filter(fn (Instalment $item) => in_array($item->effectiveStatus($now), ['pending', 'partially_paid'], true))->count(),
            'paid_count'          => $active->filter(fn (Instalment $item) => $item->effectiveStatus($now) === 'paid')->count(),
            'total_count'         => $active->count(),
            'next_payment_due'    => $nextItem ? [
                'uuid'              => $nextItem->uuid,
                'instalment_number' => $nextItem->instalment_number,
                'amount'            => $nextItem->remainingBalance(),
                'due_date'          => $nextItem->due_date?->toDateString(),
                'is_overdue'        => $nextItem->isOverdue($now),
                'property_title'    => $nextItem->investment?->property?->title,
            ] : null,
        ];
    }
}
