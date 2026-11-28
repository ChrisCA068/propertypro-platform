<?php

namespace Tests\Feature;

use App\Models\User;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyPlot;
use App\Domains\Property\Models\PlotAllocationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPlotResponseTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function admin_plot_response_includes_iso8601_reserved_until()
    {
        // admin with required permission
        $admin = User::factory()->create();
        // Assign permission directly (Spatie) – assuming role/permission setup exists
        $admin->givePermissionTo('manage_properties');

        $property = Property::factory()->create();
        $plot = PropertyPlot::factory()->create([
            'property_id' => $property->id,
            'status' => \App\Domains\Property\Enums\PlotStatus::RESERVED->value,
            // set a reservation expiry
            'reserved_until' => now()->addHours(24),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.estates.plots.index', ['property' => $property->uuid]));
        // Inertia renders JSON; we can inspect the inertia data via json()
        $response->assertStatus(200);
        $data = $response->json('props.plots');
        $this->assertNotEmpty($data);
        $found = collect($data)->firstWhere('uuid', $plot->uuid);
        $this->assertNotNull($found);
        $this->assertMatchesRegularExpression('/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?[\+\-]\d{2}:\d{2}/', $found['reserved_until']);
    }

    /** @test */
    public function admin_plot_response_reserved_until_is_null_when_no_reservation()
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo('manage_properties');
        $property = Property::factory()->create();
        $plot = PropertyPlot::factory()->create([
            'property_id' => $property->id,
            'status' => \App\Domains\Property\Enums\PlotStatus::AVAILABLE->value,
            'reserved_until' => null,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.estates.plots.index', ['property' => $property->uuid]));
        $response->assertStatus(200);
        $data = $response->json('props.plots');
        $found = collect($data)->firstWhere('uuid', $plot->uuid);
        $this->assertNull($found['reserved_until']);
    }
}
