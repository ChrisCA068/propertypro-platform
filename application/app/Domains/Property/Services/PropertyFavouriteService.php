<?php

namespace App\Domains\Property\Services;

use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyFavourite;
use App\Models\User;
use App\Notifications\PropertyAvailabilityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class PropertyFavouriteService
{
    /**
     * Toggle a property inside the authenticated user's favourites list.
     *
     * @return array{favourited: bool, notify_on_availability: bool}
     */
    public function toggle(User $user, Property $property): array
    {
        $existing = PropertyFavourite::where('user_id', $user->id)
            ->where('property_id', $property->id)
            ->first();

        if ($existing) {
            $existing->delete();

            return [
                'favourited'             => false,
                'notify_on_availability' => false,
            ];
        }

        $fav = PropertyFavourite::create([
            'user_id'                => $user->id,
            'property_id'            => $property->id,
            'notify_on_availability' => true,
        ]);

        return [
            'favourited'             => true,
            'notify_on_availability' => $fav->notify_on_availability,
        ];
    }

    /**
     * Update availability alert opt-in for a favourited property (creating bookmark if absent when enabling).
     */
    public function setAlertPreference(User $user, Property $property, bool $notify): PropertyFavourite
    {
        return PropertyFavourite::updateOrCreate(
            [
                'user_id'     => $user->id,
                'property_id' => $property->id,
            ],
            [
                'notify_on_availability' => $notify,
            ]
        );
    }

    /**
     * Dispatch availability notifications to subscribed watchers for the property after transaction commit.
     */
    public function notifyWatchersOfAvailability(Property $property, string $reason): int
    {
        $watchers = PropertyFavourite::with('user')
            ->where('property_id', $property->id)
            ->where('notify_on_availability', true)
            ->get()
            ->pluck('user')
            ->filter();

        if ($watchers->isEmpty()) {
            return 0;
        }

        DB::afterCommit(function () use ($watchers, $property, $reason) {
            try {
                Notification::send($watchers, new PropertyAvailabilityNotification($property, $reason));
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return $watchers->count();
    }
}
