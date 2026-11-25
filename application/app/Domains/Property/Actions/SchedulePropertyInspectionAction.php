<?php

namespace App\Domains\Property\Actions;

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Exceptions\InvalidInspectionBookingException;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

class SchedulePropertyInspectionAction
{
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

        // 3. Prevent duplicate active booking for the same user and property on the same date
        $existing = PropertyInspection::where('property_id', $property->id)
            ->where('user_id', $user->id)
            ->whereDate('inspection_date', $date->toDateString())
            ->whereIn('status', [InspectionStatus::PENDING, InspectionStatus::CONFIRMED])
            ->exists();

        if ($existing) {
            throw new InvalidInspectionBookingException('You already have an active inspection booking scheduled for this property on this date.');
        }

        $attendees = isset($data['attendees_count']) ? max(1, (int) $data['attendees_count']) : 1;

        return PropertyInspection::create([
            'uuid'            => (string) Str::uuid(),
            'property_id'     => $property->id,
            'user_id'         => $user->id,
            'inspection_date' => $date->toDateString(),
            'time_slot'       => $timeSlot,
            'attendees_count' => $attendees,
            'status'          => InspectionStatus::PENDING,
            'notes'           => $data['notes'] ?? null,
        ]);
    }
}
