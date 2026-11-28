<?php

namespace App\Domains\Property\Actions;

use App\Domains\Agent\Services\RegionalAgentMatcherService;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Exceptions\InvalidInspectionBookingException;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SchedulePropertyInspectionAction
{
    public function __construct(
        private readonly RegionalAgentMatcherService $regionalMatcher,
    ) {}

    /**
     * Schedule a physical property inspection visit for an investor or agent.
     *
     * @param Property $property
     * @param User $user
     * @param array<string, mixed> $data
     * @return PropertyInspection
     * @throws InvalidInspectionBookingException
     */
    public function execute(Property $property, User $user, array $data): PropertyInspection
    {
        // 1. Validate User Account Status
        if ($user->account_status !== AccountStatus::ACTIVE) {
            throw new InvalidInspectionBookingException('Only active accounts may schedule property site inspections.');
        }

        if (! $user->hasVerifiedEmail()) {
            throw new InvalidInspectionBookingException('Please verify your email address before booking a site inspection.');
        }

        // 2. Validate Inspection Date
        $date = Carbon::parse($data['inspection_date'])->startOfDay();
        if ($date->isPast() && ! $date->isToday()) {
            throw new InvalidInspectionBookingException('Inspection date must be today or a future date.');
        }

        $timeSlot = (string) $data['time_slot'];

        $attendees = isset($data['attendees_count']) ? max(1, (int) $data['attendees_count']) : 1;

        try {
            return DB::transaction(function () use ($property, $user, $date, $timeSlot, $attendees, $data) {
                // 3. Prevent duplicate active booking with pessimistic row lock
                $existing = PropertyInspection::where('property_id', $property->id)
                    ->where('user_id', $user->id)
                    ->whereDate('inspection_date', $date->toDateString())
                    ->whereIn('status', [InspectionStatus::PENDING, InspectionStatus::CONFIRMED])
                    ->lockForUpdate()
                    ->exists();

                if ($existing) {
                    throw new InvalidInspectionBookingException('You already have an active inspection booking scheduled for this property on this date.');
                }

                $regionalMatch = $this->regionalMatcher->matchForProperty($property);
                $assignedGuideId = $regionalMatch ? $regionalMatch['user']->id : null;
                $assignmentSource = $regionalMatch ? 'regional_territory' : 'pending_regional_assignment';

                $inspection = PropertyInspection::create([
                    'uuid'              => (string) Str::uuid(),
                    'property_id'       => $property->id,
                    'user_id'           => $user->id,
                    'inspection_date'   => $date->toDateString(),
                    'time_slot'         => $timeSlot,
                    'attendees_count'   => $attendees,
                    'status'            => InspectionStatus::PENDING,
                    'notes'             => $data['notes'] ?? null,
                    'assigned_guide_id' => $assignedGuideId,
                ]);

                // 4. Audit Log
                AuditLog::create([
                    'actor_id'    => $user->id,
                    'action'      => 'inspection.created',
                    'entity_type' => PropertyInspection::class,
                    'entity_id'   => $inspection->id,
                    'old_values'  => null,
                    'new_values'  => [
                        'uuid'              => $inspection->uuid,
                        'property_id'       => $property->id,
                        'user_id'           => $user->id,
                        'inspection_date'   => $date->toDateString(),
                        'time_slot'         => $timeSlot,
                        'attendees_count'   => $attendees,
                        'status'            => InspectionStatus::PENDING->value,
                        'assigned_guide_id' => $assignedGuideId,
                        'assignment_source' => $assignmentSource,
                        'territory_id'      => $regionalMatch['territory']->id ?? null,
                    ],
                    'ip_address'  => request()?->ip(),
                    'user_agent'  => request()?->userAgent(),
                    'created_at'  => now(),
                ]);

                if ($assignedGuideId !== null) {
                    $guideUser = User::find($assignedGuideId);
                    if ($guideUser !== null) {
                        app(SafeNotificationDispatcher::class)->sendUnique($guideUser, new PlatformAlertNotification(
                            title: 'New Site Inspection Assigned',
                            message: "A site inspection for {$property->title} on {$date->toDateString()} ({$timeSlot}) has been assigned to you.",
                            category: 'inspection',
                            actionUrl: route('agent.dashboard'),
                            dedupKey: "inspection:{$inspection->id}:guide:{$assignedGuideId}",
                            entityType: PropertyInspection::class,
                            entityId: $inspection->id,
                        ));
                    }
                }

                return $inspection;
            });
        } catch (QueryException $e) {
            // Catches database-level unique constraint collision under concurrent race conditions
            throw new InvalidInspectionBookingException('You already have an active inspection booking scheduled for this property on this date.');
        }
    }
}
