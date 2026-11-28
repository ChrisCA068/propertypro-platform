<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Actions\UpdatePropertyAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PlotStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Exceptions\PlotInventoryException;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\EstatePhase;
use App\Domains\Property\Models\PlotAllocationLog;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyFavourite;
use App\Domains\Property\Models\PropertyPlot;
use App\Domains\Property\Services\EstatePlotInventoryService;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

it('preserves existing enum values and keeps PropertyStatus::AVAILABLE non-investable', function () {
    expect(array_column(PropertyType::cases(), 'value'))
        ->toContain('residential', 'commercial', 'industrial', 'land', 'mixed_use', 'residential_land', 'off_plan', 'fractional_opportunity');

    expect(array_column(PropertyStatus::cases(), 'value'))
        ->toContain('draft', 'coming_soon', 'active', 'fully_funded', 'under_management', 'exited', 'archived', 'available', 'reserved', 'sold');

    expect(PropertyStatus::ACTIVE->isInvestable())->toBeTrue();
    expect(PropertyStatus::AVAILABLE->isInvestable())->toBeFalse();
    expect(PlotStatus::AVAILABLE->canReserve())->toBeTrue();
    expect(PlotStatus::SOLD->isTerminalSold())->toBeTrue();
    expect(PlotStatus::SOLD->allowedTransitions())->toBe([]);
});

it('creates estates, phases, and enforces cross-estate phase consistency on properties and plots', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $investor = User::factory()->create();
    $investor->assignRole('investor');

    $service = app(EstatePlotInventoryService::class);

    // Unauthorized investor cannot create estate
    expect(fn () => $service->createEstate([
        'name'             => 'Unauthorized Estate',
        'location_address' => '1 Road',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
    ], $investor))->toThrow(AuthorizationException::class);

    $estateA = $service->createEstate([
        'name'             => 'Atlantic Haven Estate',
        'code'             => 'ATLHVN01',
        'location_address' => 'Km 22 Lekki-Epe Expressway',
        'city'             => 'Lekki',
        'state'            => 'Lagos',
        'total_area_sqm'   => 125000,
        'status'           => PropertyStatus::ACTIVE->value,
        'is_featured'      => true,
    ], $admin);

    $estateB = $service->createEstate([
        'name'             => 'Abuja Summit Gardens',
        'code'             => 'ABJSUM01',
        'location_address' => 'Plot 90 Katampe Extension',
        'city'             => 'Abuja',
        'state'            => 'FCT Abuja',
    ], $admin);

    $phaseA1 = $service->createPhase($estateA, ['name' => 'Phase 1', 'code' => 'PH1'], $admin);
    $phaseB1 = $service->createPhase($estateB, ['name' => 'Phase B', 'code' => 'PHB'], $admin);

    // Duplicate phase code inside same estate rejected
    expect(fn () => $service->createPhase($estateA, ['name' => 'Duplicate', 'code' => 'PH1'], $admin))
        ->toThrow(PlotInventoryException::class);

    // Mismatched estate & phase rejected on property creation
    $createProperty = app(CreatePropertyAction::class);
    expect(fn () => $createProperty->execute([
        'title'            => 'Mismatched Phase Land',
        'property_type'    => PropertyType::RESIDENTIAL_LAND->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'price_total'      => 25000000,
        'estate_id'        => $estateA->id,
        'estate_phase_id'  => $phaseB1->id,
        'location_address' => 'Block 1',
        'location_city'    => 'Lekki',
        'location_state'   => 'Lagos',
        'description'      => 'Test estate phase consistency.',
    ], $admin))->toThrow(PlotInventoryException::class);

    $property = $createProperty->execute([
        'title'                => 'Atlantic Haven Prime Plots',
        'property_code'        => 'PRP-ATL-01',
        'property_type'        => PropertyType::RESIDENTIAL_LAND->value,
        'investment_model'     => InvestmentModel::FRACTIONAL->value,
        'status'               => PropertyStatus::ACTIVE->value,
        'estate_id'            => $estateA->id,
        'estate_phase_id'      => $phaseA1->id,
        'land_size_sqm'        => 600,
        'unit_size_sqm'        => 300,
        'expected_roi_percent' => 18.5,
        'supports_instalments' => true,
        'is_featured'          => true,
        'price_total'          => 50000000,
        'price_per_unit'       => 5000000,
        'total_units'          => 10,
        'location_address'     => 'Km 22 Lekki-Epe Expressway',
        'location_city'        => 'Lekki',
        'location_state'       => 'Lagos',
        'location_country'     => 'Nigeria',
        'description'          => 'Serviced estate plots.',
    ], $admin);

    expect($property->estate->id)->toBe($estateA->id)
        ->and($property->estatePhase->id)->toBe($phaseA1->id)
        ->and($property->property_code)->toBe('PRP-ATL-01');

    // Update property with wrong phase also rejected
    expect(fn () => app(UpdatePropertyAction::class)->execute($property, [
        'estate_phase_id' => $phaseB1->id,
    ]))->toThrow(PlotInventoryException::class);

    // Plot creation with mismatched phase also rejected
    expect(fn () => $service->createPlot($property, [
        'plot_number'     => 'A-01',
        'estate_phase_id' => $phaseB1->id,
        'price_ngn'       => 15000000,
    ], $admin))->toThrow(PlotInventoryException::class);
});

it('handles batch plots, duplicate protection, locked reservations, expiry, allocation authorization, sold protection, and immutable logs', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');

    $complianceOfficer = User::factory()->create();
    $complianceOfficer->assignRole('compliance_officer');

    $adminWithoutPerm = User::factory()->create();
    $limitedAdminRole = Role::findOrCreate('finance_only_admin', 'web');
    $adminWithoutPerm->assignRole($limitedAdminRole);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $investorA = User::factory()->create();
    $investorA->assignRole('investor');
    $investorB = User::factory()->create();
    $investorB->assignRole('investor');

    $service = app(EstatePlotInventoryService::class);
    $estate = $service->createEstate([
        'name'             => 'Royal Palm City',
        'code'             => 'RPC01',
        'location_address' => 'Sangotedo',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
    ], $superAdmin);
    $phase = $service->createPhase($estate, ['name' => 'Phase Alpha', 'code' => 'ALPHA'], $superAdmin);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Royal Palm Plots',
        'slug'                  => 'royal-palm-plots',
        'property_type'         => PropertyType::RESIDENTIAL_LAND,
        'estate_id'             => $estate->id,
        'estate_phase_id'       => $phase->id,
        'investment_model'      => InvestmentModel::WHOLE,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 90000000,
        'min_investment_amount' => 15000000,
        'location_address'      => 'Sangotedo',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Estate plots.',
        'created_by_id'         => $superAdmin->id,
    ]);

    $otherProperty = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Other Property',
        'slug'                  => 'other-property',
        'property_type'         => PropertyType::LAND,
        'investment_model'      => InvestmentModel::WHOLE,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 20000000,
        'min_investment_amount' => 20000000,
        'location_address'      => 'Ibeju',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Another property.',
        'created_by_id'         => $superAdmin->id,
    ]);

    // Batch generate 3 plots
    $plots = $service->createPlotBatch($property, [
        'prefix'          => 'BLK1-',
        'start_number'    => 1,
        'count'           => 3,
        'columns'         => 2,
        'estate_phase_id' => $phase->id,
        'dimensions'      => '15m x 30m',
        'area_sqm'        => 450,
        'price_ngn'       => 18000000,
    ], $admin);

    expect($plots)->toHaveCount(3);
    expect($plots[2]->grid_row)->toBe(2)
        ->and($plots[2]->grid_col)->toBe(1);

    // Duplicate plot number rejected
    expect(fn () => $service->createPlot($property, [
        'plot_number' => 'BLK1-001',
        'price_ngn'   => 18000000,
    ], $admin))->toThrow(PlotInventoryException::class);

    $plot1 = $plots[0];
    $plot2 = $plots[1];

    // Cross-property plot IDOR rejected
    expect(fn () => $service->reservePlot($otherProperty, $plot1, $investorA))
        ->toThrow(PlotInventoryException::class);

    // Investor A reserves plot1
    $reservedPlot = $service->reservePlot($property, $plot1, $investorA, 24);
    expect($reservedPlot->status)->toBe(PlotStatus::RESERVED)
        ->and($reservedPlot->reserved_by_user_id)->toBe($investorA->id);

    // Investor B cannot reserve already-reserved plot1
    expect(fn () => $service->reservePlot($property, $reservedPlot, $investorB, 24))
        ->toThrow(PlotInventoryException::class);

    // Investor B cannot cancel Investor A's reservation
    expect(fn () => $service->cancelOrReleasePlot($property, $reservedPlot, $investorB, 'Hijack'))
        ->toThrow(AuthorizationException::class);

    // Expiry command restores expired reservations while preserving non-expired ones
    $service->reservePlot($property, $plot2, $investorB, 24);
    PropertyPlot::where('id', $plot2->id)->update(['reserved_until' => now()->subMinute()]);

    $this->artisan('plots:release-expired')->assertSuccessful();

    expect($plot2->fresh()->status)->toBe(PlotStatus::AVAILABLE)
        ->and($plot2->fresh()->reserved_by_user_id)->toBeNull()
        ->and($plot1->fresh()->status)->toBe(PlotStatus::RESERVED);

    // Hardening check: cannot bypass cancelOrReleasePlot via setPlotAvailability while reserved
    expect(fn () => $service->setPlotAvailability($property, $plot1->fresh(), PlotStatus::AVAILABLE, $admin, 'Bypass attempt'))
        ->toThrow(PlotInventoryException::class);

    // Hardening check: cannot allocate an actively reserved plot to a different user without releasing first
    expect(fn () => $service->approveAllocation($property, $plot1->fresh(), $investorB, $admin))
        ->toThrow(PlotInventoryException::class);

    // Available plot can still be suspended and restored cleanly via setPlotAvailability
    $suspendedPlot2 = $service->setPlotAvailability($property, $plot2->fresh(), PlotStatus::SUSPENDED, $admin, 'Survey check');
    expect($suspendedPlot2->status)->toBe(PlotStatus::SUSPENDED);
    $restoredPlot2 = $service->setPlotAvailability($property, $suspendedPlot2, PlotStatus::AVAILABLE, $admin, 'Survey complete');
    expect($restoredPlot2->status)->toBe(PlotStatus::AVAILABLE);

    // Payment progression
    $pendingPlot = $service->recordPaymentProgress($property, $plot1, PlotStatus::PAYMENT_PENDING, $admin, 'INV-PLT-001', $investorA);
    expect($pendingPlot->status)->toBe(PlotStatus::PAYMENT_PENDING);

    // Non-authorized users (investor, compliance_officer, admin without manage_properties) cannot approve allocations
    foreach ([$investorA, $complianceOfficer, $adminWithoutPerm] as $unauthorized) {
        expect(fn () => $service->approveAllocation($property, $pendingPlot, $investorA, $unauthorized))
            ->toThrow(AuthorizationException::class);
    }

    // Even if a user only has permission via a non-admin role, super_admin|admin check blocks them
    $nonAdminManager = User::factory()->create();
    $nonAdminManager->givePermissionTo('manage_properties');
    expect(fn () => $service->approveAllocation($property, $pendingPlot, $investorA, $nonAdminManager))
        ->toThrow(AuthorizationException::class);

    // Authorized Admin approves allocation
    $allocatedPlot = $service->approveAllocation($property, $pendingPlot, $investorA, $admin, 'ALLOC-2026-01');
    expect($allocatedPlot->status)->toBe(PlotStatus::ALLOCATED)
        ->and($allocatedPlot->allocated_to_user_id)->toBe($investorA->id)
        ->and($allocatedPlot->approved_by_id)->toBe($admin->id);

    // Super Admin finalizes plot as SOLD
    $soldPlot = $service->markSold($property, $allocatedPlot, $superAdmin, 'DEED-2026-01');
    expect($soldPlot->status)->toBe(PlotStatus::SOLD);

    // Sold plot protection: cannot edit, release, suspend, or re-reserve
    expect(fn () => $service->updatePlotDetails($property, $soldPlot, ['price_ngn' => 999], $superAdmin))
        ->toThrow(PlotInventoryException::class);
    expect(fn () => $service->cancelOrReleasePlot($property, $soldPlot, $superAdmin, 'Revert'))
        ->toThrow(PlotInventoryException::class);
    expect(fn () => $service->setPlotAvailability($property, $soldPlot, PlotStatus::AVAILABLE, $superAdmin, 'Reopen'))
        ->toThrow(PlotInventoryException::class);
    expect(fn () => $service->reservePlot($property, $soldPlot, $investorB))
        ->toThrow(PlotInventoryException::class);

    // Immutable allocation logs check (Refinement C)
    $log = PlotAllocationLog::where('property_plot_id', $plot1->id)->firstOrFail();
    expect(PlotAllocationLog::where('property_plot_id', $plot1->id)->count())->toBe(5);
    expect(fn () => $log->update(['notes' => 'Tampered']))->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);
    expect(AuditLog::where('entity_type', PropertyPlot::class)->where('entity_id', $plot1->id)->count())->toBeGreaterThanOrEqual(4);
});

it('supports property favourites and enforces duplicate favourite uniqueness', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();
    $investor->assignRole('investor');

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Victoria Island Tower',
        'slug'                  => 'victoria-island-tower',
        'property_type'         => PropertyType::COMMERCIAL_BUILDING,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 500000000,
        'price_per_unit'        => 1000000,
        'min_investment_amount' => 1000000,
        'location_address'      => 'Ahmadu Bello Way',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Commercial building.',
        'created_by_id'         => $admin->id,
    ]);

    PropertyFavourite::create([
        'user_id'                => $investor->id,
        'property_id'            => $property->id,
        'notify_on_availability' => true,
    ]);

    expect($investor->favouriteProperties()->count())->toBe(1)
        ->and($property->favouritedBy()->first()->id)->toBe($investor->id);

    expect(fn () => PropertyFavourite::create([
        'user_id'     => $investor->id,
        'property_id' => $property->id,
    ]))->toThrow(QueryException::class);
});
