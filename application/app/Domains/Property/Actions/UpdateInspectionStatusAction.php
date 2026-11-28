<?php

namespace App\Domains\Property\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Exceptions\InvalidInspectionStatusTransitionException;
use App\Domains\Property\Models\PropertyInspection;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Illuminate\Support\Facades\DB;

class UpdateInspectionStatusAction
{
    /**
     * Update an inspection booking's operational status, assign site guides,
     * record administrative notes, enforce state machine transitions, and log audit history.
     *
     * @param PropertyInspection $inspection
     * @param InspectionStatus $status
     * @param User $actor
     * @param string|null $adminNotes
     * @param int|null $assignedGuideId
     * @return PropertyInspection
     * @throws InvalidInspectionStatusTransitionException
     */
    public function execute(
        PropertyInspection $inspection,
        InspectionStatus $status,
        User $actor,
        ?string $adminNotes = null,
        ?int $assignedGuideId = null
    ): PropertyInspection {
        return DB::transaction(function () use ($inspection, $status, $actor, $adminNotes, $assignedGuideId) {
            $locked = PropertyInspection::where('id', $inspection->id)->lockForUpdate()->firstOrFail();

            // 1. State Machine Transition Validation
            if (! $locked->status->canTransitionTo($status)) {
                throw new InvalidInspectionStatusTransitionException(
                    "Inspection in status '{$locked->status->value}' cannot be transitioned to '{$status->value}'."
                );
            }

            $oldValues = [
                'status'            => $locked->status->value,
                'assigned_guide_id' => $locked->assigned_guide_id,
                'admin_notes'       => $locked->admin_notes,
                'confirmed_by_id'   => $locked->confirmed_by_id,
                'confirmed_at'      => $locked->confirmed_at?->toIso8601String(),
            ];

            $update = [
                'status' => $status,
            ];

            if ($status === InspectionStatus::CONFIRMED && ! $locked->confirmed_at) {
                $update['confirmed_by_id'] = $actor->id;
                $update['confirmed_at'] = now();
            }

            if ($adminNotes !== null) {
                $update['admin_notes'] = $adminNotes;
            }

            if ($assignedGuideId !== null) {
                $update['assigned_guide_id'] = $assignedGuideId;
            }

            $locked->update($update);
            $fresh = $locked->fresh();

            $newValues = [
                'status'            => $fresh->status->value,
                'assigned_guide_id' => $fresh->assigned_guide_id,
                'admin_notes'       => $fresh->admin_notes,
                'confirmed_by_id'   => $fresh->confirmed_by_id,
                'confirmed_at'      => $fresh->confirmed_at?->toIso8601String(),
            ];

            $action = match ($status) {
                InspectionStatus::CONFIRMED => 'inspection.confirmed',
                InspectionStatus::CANCELLED => 'inspection.cancelled',
                default                     => 'inspection.status_updated',
            };

            // 2. Immutable Audit Log
            AuditLog::create([
                'actor_id'    => $actor->id,
                'action'      => $action,
                'entity_type' => PropertyInspection::class,
                'entity_id'   => $fresh->id,
                'old_values'  => $oldValues,
                'new_values'  => $newValues,
                'ip_address'  => request()?->ip(),
                'user_agent'  => request()?->userAgent(),
                'created_at'  => now(),
            ]);

            $investor = $fresh->user;
            if ($investor !== null) {
                $propertyTitle = $fresh->property?->title ?? 'your property';
                app(SafeNotificationDispatcher::class)->sendUnique($investor, new PlatformAlertNotification(
                    title: 'Inspection Status Updated',
                    message: "Your site inspection for {$propertyTitle} is now {$status->label()}.",
                    category: 'inspection',
                    actionUrl: route('investor.inspections.index'),
                    dedupKey: "inspection:{$fresh->id}:status:{$status->value}:" . ($fresh->updated_at?->timestamp ?? 0),
                    entityType: PropertyInspection::class,
                    entityId: $fresh->id,
                ));
            }

            return $fresh;
        });
    }
}
