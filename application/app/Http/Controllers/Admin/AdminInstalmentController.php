<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminInstalmentController extends Controller
{
    /**
     * Bulk-update due dates, statuses, or notes on unpaid investment instalments.
     */
    public function bulkUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'instalment_uuids'   => ['required', 'array', 'min:1'],
            'instalment_uuids.*' => ['required', 'uuid'],
            'due_date'           => ['nullable', 'date'],
            'status'             => ['nullable', Rule::in([
                InstalmentStatus::PENDING->value,
                InstalmentStatus::OVERDUE->value,
                InstalmentStatus::CANCELLED->value,
            ])],
            'notes'              => ['nullable', 'string', 'max:1000'],
        ]);

        if (empty($validated['due_date']) && empty($validated['status']) && ! array_key_exists('notes', $validated)) {
            throw ValidationException::withMessages([
                'due_date' => 'Provide at least one field (due date, status, or notes) to update.',
            ]);
        }

        $updatedCount = 0;

        DB::transaction(function () use ($request, $validated, &$updatedCount): void {
            $instalments = Instalment::whereIn('uuid', $validated['instalment_uuids'])
                ->lockForUpdate()
                ->get();

            foreach ($instalments as $instalment) {
                if ($instalment->status === InstalmentStatus::PAID) {
                    continue;
                }

                $oldValues = [
                    'due_date' => $instalment->due_date?->toDateString(),
                    'status'   => $instalment->status?->value,
                    'notes'    => $instalment->notes,
                ];

                $changes = [];
                if (! empty($validated['due_date'])) {
                    $changes['due_date'] = $validated['due_date'];
                }
                if (! empty($validated['status'])) {
                    $changes['status'] = $validated['status'];
                }
                if (array_key_exists('notes', $validated) && $validated['notes'] !== null) {
                    $changes['notes'] = $validated['notes'];
                }

                if ($changes === []) {
                    continue;
                }

                $instalment->update($changes);
                $fresh = $instalment->fresh();

                AuditLog::create([
                    'actor_id'    => $request->user()->id,
                    'action'      => 'instalment.bulk_updated',
                    'entity_type' => Instalment::class,
                    'entity_id'   => $fresh->id,
                    'old_values'  => $oldValues,
                    'new_values'  => [
                        'due_date' => $fresh->due_date?->toDateString(),
                        'status'   => $fresh->status?->value,
                        'notes'    => $fresh->notes,
                    ],
                    'ip_address'  => $request->ip(),
                    'user_agent'  => $request->userAgent(),
                    'created_at'  => now(),
                ]);

                $updatedCount++;
            }
        });

        if ($updatedCount === 0) {
            return back()->withErrors([
                'instalments' => 'No eligible unpaid instalments were updated (settled instalments cannot be modified).',
            ]);
        }

        return back()->with('success', "Updated {$updatedCount} instalment schedule(s).");
    }
}
