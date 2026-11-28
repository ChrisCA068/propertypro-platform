<?php

namespace Tests\Feature;

use App\Models\User;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyPlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationSecurityTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function unverified_user_cannot_reserve_plot()
    {
        $user = User::factory()->unverified()->create();
        $property = Property::factory()->create();
        $plot = PropertyPlot::factory()->create([
            'property_id' => $property->id,
            'status' => \App\Domains\Property\Enums\PlotStatus::AVAILABLE->value,
        ]);

        $response = $this->actingAs($user)->post(route('properties.plots.reserve', [
            'property' => $property->slug,
            'plot' => $plot->uuid,
        ]), []);

        $response->assertRedirect(); // should be redirected by verified middleware
        $this->assertDatabaseMissing('property_plots', [
            'id' => $plot->id,
            'reserved_by' => $user->id,
        ]);
    }

    /** @test */
    public function verified_user_can_reserve_plot()
    {
        $user = User::factory()->create(); // email_verified_at set by factory
        $property = Property::factory()->create();
        $plot = PropertyPlot::factory()->create([
            'property_id' => $property->id,
            'status' => \App\Domains\Property\Enums\PlotStatus::AVAILABLE->value,
        ]);

        $response = $this->actingAs($user)->post(route('properties.plots.reserve', [
            'property' => $property->slug,
            'plot' => $plot->uuid,
        ]), []);

        $response->assertRedirect(); // after reservation, controller redirects back
        $this->assertDatabaseHas('property_plots', [
            'id' => $plot->id,
            'reserved_by' => $user->id,
        ]);
        $this->assertNotNull($plot->fresh()->reserved_until);
    }
}
