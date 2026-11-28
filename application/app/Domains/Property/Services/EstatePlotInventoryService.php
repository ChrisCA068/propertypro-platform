<?php

namespace App\Domains\Property\Services;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Domains\Property\Enums\PlotStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Exceptions\PlotInventoryException;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\EstatePhase;
use App\Domains\Property\Models\PlotAllocationLog;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyPlot;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EstatePlotInventoryService
{
    /**
     * Assert that the actor holds manage_properties permission AND super_admin or admin role
     * for administrative inventory / allocation approvals (Phase 3 locked policy).
     *
     * @throws AuthorizationException
     */
    public function assertCanApproveAllocation(User $actor): void
    {
        $hasAdminRole = $actor->hasAnyRole(['super_admin', 'admin']);
        if (! $hasAdminRole || ! $actor->can('manage_properties')) {
            throw new AuthorizationException(
                'Only a Super Admin or Admin with manage_properties permission may approve plot allocations or final sales.'
            );
        }
    }

    /**
     * Assert that the actor has property management privileges for inventory mutations.
     *
     * @throws AuthorizationException
     */
    public function assertCanManageInventory(User $actor): void
    {
        if (! $actor->hasRole('super_admin') && ! $actor->can('manage_properties')) {
            throw new AuthorizationException('You do not have permission to manage estates or plot inventory.');
        }
    }

    /**
     * Create a new Estate record cleanly with unique slug and code.
     */
    public function createEstate(array $data, User $actor): Estate
    {
        $this->assertCanManageInventory($actor);

        $name = trim((string) $data['name']);
        $baseSlug = Str::slug($name);
        $slug = $baseSlug;
        $counter = 1;
        while (Estate::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $code = strtoupper(trim((string) ($data['code'] ?? ('EST-' . Str::upper(Str::random(6))))));
        if (Estate::where('code', $code)->exists()) {
            throw new PlotInventoryException("Estate code [{$code}] already exists.");
        }

        $geoIds = [
            'country_id'  => isset($data['country_id']) && $data['country_id'] !== '' ? (int) $data['country_id'] : null,
            'state_id'    => isset($data['state_id']) && $data['state_id'] !== '' ? (int) $data['state_id'] : null,
            'lga_id'      => isset($data['lga_id']) && $data['lga_id'] !== '' ? (int) $data['lga_id'] : null,
            'locality_id' => isset($data['locality_id']) && $data['locality_id'] !== '' ? (int) $data['locality_id'] : null,
            'district_id' => isset($data['district_id']) && $data['district_id'] !== '' ? (int) $data['district_id'] : null,
        ];
        app(GeographyConsistencyValidator::class)->validate($geoIds);

        return DB::transaction(function () use ($data, $actor, $name, $slug, $code, $geoIds) {
            $estate = Estate::create([
                'uuid'                => (string) Str::uuid(),
                'name'                => $name,
                'slug'                => $slug,
                'code'                => $code,
                'location_address'    => (string) $data['location_address'],
                'city'                => (string) $data['city'],
                'state'               => (string) $data['state'],
                'country'             => (string) ($data['country'] ?? 'Nigeria'),
                'country_id'          => $geoIds['country_id'],
                'state_id'            => $geoIds['state_id'],
                'lga_id'              => $geoIds['lga_id'],
                'locality_id'         => $geoIds['locality_id'],
                'district_id'         => $geoIds['district_id'],
                'total_area_sqm'      => isset($data['total_area_sqm']) ? (float) $data['total_area_sqm'] : null,
                'title_document_type' => $data['title_document_type'] ?? null,
                'title_status'        => $data['title_status'] ?? null,
                'description'         => $data['description'] ?? null,
                'is_featured'         => (bool) ($data['is_featured'] ?? false),
                'status'              => $data['status'] ?? PropertyStatus::DRAFT,
                'created_by_id'       => $actor->id,
            ]);

            $this->recordAudit($actor, 'estate.created', Estate::class, $estate->id, null, [
                'uuid' => $estate->uuid,
                'code' => $estate->code,
                'name' => $estate->name,
            ]);

            return $estate;
        });
    }

    /**
     * Create an EstatePhase under the given Estate.
     */
    public function createPhase(Estate $estate, array $data, User $actor): EstatePhase
    {
        $this->assertCanManageInventory($actor);

        $code = strtoupper(trim((string) $data['code']));
        if (EstatePhase::where('estate_id', $estate->id)->where('code', $code)->exists()) {
            throw new PlotInventoryException("Phase code [{$code}] already exists inside estate [{$estate->name}].");
        }

        return DB::transaction(function () use ($estate, $data, $code, $actor) {
            $phase = EstatePhase::create([
                'uuid'        => (string) Str::uuid(),
                'estate_id'   => $estate->id,
                'name'        => trim((string) $data['name']),
                'code'        => $code,
                'description' => $data['description'] ?? null,
                'sort_order'  => (int) ($data['sort_order'] ?? ($estate->phases()->max('sort_order') + 1)),
            ]);

            $this->recordAudit($actor, 'estate_phase.created', EstatePhase::class, $phase->id, null, [
                'estate_id' => $estate->id,
                'code'      => $phase->code,
                'name'      => $phase->name,
            ]);

            return $phase;
        });
    }

    /**
     * Create a single physical plot on a Property, validating estate/phase consistency and duplicate plot numbers.
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function createPlot(Property $property, array $data, User $actor): PropertyPlot
    {
        $this->assertCanManageInventory($actor);

        $phaseId = isset($data['estate_phase_id']) && $data['estate_phase_id'] !== ''
            ? (int) $data['estate_phase_id']
            : $property->estate_phase_id;

        if ($phaseId !== null) {
            EstatePhase::assertBelongsToEstate($property->estate_id, $phaseId);
        }

        $plotNumber = strtoupper(trim((string) $data['plot_number']));
        $initialStatus = isset($data['status'])
            ? ($data['status'] instanceof PlotStatus ? $data['status'] : PlotStatus::from((string) $data['status']))
            : PlotStatus::AVAILABLE;

        if (! in_array($initialStatus, [PlotStatus::AVAILABLE, PlotStatus::UNAVAILABLE, PlotStatus::SUSPENDED], true)) {
            throw new PlotInventoryException('New plots may only be initialized as available, unavailable, or suspended.');
        }

        try {
            return DB::transaction(function () use ($property, $phaseId, $plotNumber, $initialStatus, $data, $actor) {
                $plot = PropertyPlot::create([
                    'uuid'             => (string) Str::uuid(),
                    'property_id'      => $property->id,
                    'estate_phase_id'  => $phaseId,
                    'plot_number'      => $plotNumber,
                    'block_label'      => $data['block_label'] ?? null,
                    'survey_reference' => $data['survey_reference'] ?? null,
                    'dimensions'       => $data['dimensions'] ?? null,
                    'area_sqm'         => isset($data['area_sqm']) ? (float) $data['area_sqm'] : null,
                    'price_ngn'        => (float) ($data['price_ngn'] ?? $property->price_per_unit ?? $property->price_total),
                    'grid_row'         => max(1, (int) ($data['grid_row'] ?? 1)),
                    'grid_col'         => max(1, (int) ($data['grid_col'] ?? 1)),
                    'status'           => $initialStatus,
                    'notes'            => $data['notes'] ?? null,
                ]);

                PlotAllocationLog::create([
                    'property_plot_id' => $plot->id,
                    'from_status'      => null,
                    'to_status'        => $initialStatus,
                    'user_id'          => null,
                    'actor_id'         => $actor->id,
                    'reference'        => 'INIT-' . $plot->plot_number,
                    'notes'            => 'Initial plot registration.',
                ]);

                $this->recordAudit($actor, 'plot.created', PropertyPlot::class, $plot->id, null, [
                    'property_id' => $property->id,
                    'plot_number' => $plot->plot_number,
                    'status'      => $initialStatus->value,
                    'price_ngn'   => $plot->price_ngn,
                ]);

                return $plot;
            });
        } catch (QueryException $e) {
            throw new PlotInventoryException("Plot number [{$plotNumber}] already exists for property [{$property->title}].");
        }
    }

    /**
     * Batch-generate sequential plots arranged on a grid layout for visual estate mapping.
     *
     * @return Collection<int, PropertyPlot>
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function createPlotBatch(Property $property, array $batchConfig, User $actor): Collection
    {
        $this->assertCanManageInventory($actor);

        $prefix = strtoupper(trim((string) ($batchConfig['prefix'] ?? 'PLT-')));
        $startNumber = max(1, (int) ($batchConfig['start_number'] ?? 1));
        $count = max(1, (int) ($batchConfig['count'] ?? 1));
        $columns = max(1, (int) ($batchConfig['columns'] ?? 5));
        $phaseId = isset($batchConfig['estate_phase_id']) && $batchConfig['estate_phase_id'] !== ''
            ? (int) $batchConfig['estate_phase_id']
            : $property->estate_phase_id;

        if ($phaseId !== null) {
            EstatePhase::assertBelongsToEstate($property->estate_id, $phaseId);
        }

        return DB::transaction(function () use ($property, $prefix, $startNumber, $count, $columns, $phaseId, $batchConfig, $actor) {
            $created = collect();

            for ($i = 0; $i < $count; $i++) {
                $seq = $startNumber + $i;
                $plotNumber = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                $row = (int) floor($i / $columns) + max(1, (int) ($batchConfig['start_row'] ?? 1));
                $col = ($i % $columns) + 1;

                $created->push($this->createPlot($property, [
                    'estate_phase_id'  => $phaseId,
                    'plot_number'      => $plotNumber,
                    'block_label'      => $batchConfig['block_label'] ?? null,
                    'survey_reference' => $batchConfig['survey_reference'] ?? null,
                    'dimensions'       => $batchConfig['dimensions'] ?? null,
                    'area_sqm'         => $batchConfig['area_sqm'] ?? null,
                    'price_ngn'        => $batchConfig['price_ngn'] ?? ($property->price_per_unit ?? $property->price_total),
                    'grid_row'         => $row,
                    'grid_col'         => $col,
                    'status'           => $batchConfig['status'] ?? PlotStatus::AVAILABLE->value,
                    'notes'            => $batchConfig['notes'] ?? null,
                ], $actor));
            }

            return $created;
        });
    }

    /**
     * Update non-lifecycle metadata on an existing plot while strictly protecting sold plots.
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function updatePlotDetails(Property $property, PropertyPlot $plot, array $data, User $actor): PropertyPlot
    {
        $this->assertCanManageInventory($actor);

        return DB::transaction(function () use ($property, $plot, $data, $actor) {
            $locked = $this->lockPlotForProperty($property, $plot);

            if ($locked->isSold()) {
                throw new PlotInventoryException('Sold plots are permanently locked and cannot be edited.');
            }

            $phaseId = array_key_exists('estate_phase_id', $data)
                ? ($data['estate_phase_id'] !== null && $data['estate_phase_id'] !== '' ? (int) $data['estate_phase_id'] : null)
                : $locked->estate_phase_id;

            if ($phaseId !== null) {
                EstatePhase::assertBelongsToEstate($property->estate_id, $phaseId);
            }

            $old = $locked->only(['block_label', 'survey_reference', 'dimensions', 'area_sqm', 'price_ngn', 'grid_row', 'grid_col', 'estate_phase_id']);

            $locked->update(array_filter([
                'estate_phase_id'  => $phaseId,
                'block_label'      => $data['block_label'] ?? $locked->block_label,
                'survey_reference' => $data['survey_reference'] ?? $locked->survey_reference,
                'dimensions'       => $data['dimensions'] ?? $locked->dimensions,
                'area_sqm'         => isset($data['area_sqm']) ? (float) $data['area_sqm'] : $locked->area_sqm,
                'price_ngn'        => isset($data['price_ngn']) ? (float) $data['price_ngn'] : $locked->price_ngn,
                'grid_row'         => isset($data['grid_row']) ? max(1, (int) $data['grid_row']) : $locked->grid_row,
                'grid_col'         => isset($data['grid_col']) ? max(1, (int) $data['grid_col']) : $locked->grid_col,
                'notes'            => array_key_exists('notes', $data) ? $data['notes'] : $locked->notes,
            ], static fn ($v, $k) => $v !== null || in_array($k, ['estate_phase_id', 'notes'], true), ARRAY_FILTER_USE_BOTH));

            $this->recordAudit($actor, 'plot.updated', PropertyPlot::class, $locked->id, $old, $locked->only(array_keys($old)));

            return $locked->fresh();
        });
    }

    /**
     * Reserve an AVAILABLE plot for an investor with pessimistic row lock and expiry window.
     *
     * @throws PlotInventoryException
     */
    public function reservePlot(
        Property $property,
        PropertyPlot $plot,
        User $investor,
        int $ttlHours = 24,
        ?string $notes = null
    ): PropertyPlot {
        return DB::transaction(function () use ($property, $plot, $investor, $ttlHours, $notes) {
            $locked = $this->lockPlotForProperty($property, $plot);

            if ($locked->status !== PlotStatus::AVAILABLE) {
                throw new PlotInventoryException(
                    "Plot [{$locked->plot_number}] is currently [{$locked->status->label()}] and cannot be reserved."
                );
            }

            $oldStatus = $locked->status;
            $reference = 'RES-' . strtoupper(Str::random(8));
            $expiresAt = now()->addHours(max(1, $ttlHours));

            $locked->update([
                'status'              => PlotStatus::RESERVED,
                'reserved_by_user_id' => $investor->id,
                'reserved_until'      => $expiresAt,
                'notes'               => $notes ?? $locked->notes,
            ]);

            PlotAllocationLog::create([
                'property_plot_id' => $locked->id,
                'from_status'      => $oldStatus,
                'to_status'        => PlotStatus::RESERVED,
                'user_id'          => $investor->id,
                'actor_id'         => $investor->id,
                'reference'        => $reference,
                'notes'            => $notes ?? "Plot reserved until {$expiresAt->toDateTimeString()}.",
            ]);

            $this->recordAudit($investor, 'plot.reserved', PropertyPlot::class, $locked->id, [
                'status' => $oldStatus->value,
            ], [
                'status'              => PlotStatus::RESERVED->value,
                'reserved_by_user_id' => $investor->id,
                'reserved_until'      => $expiresAt->toIso8601String(),
                'reference'           => $reference,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Transition a non-sold plot into payment_pending or partially_paid status.
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function recordPaymentProgress(
        Property $property,
        PropertyPlot $plot,
        PlotStatus $targetStatus,
        User $actor,
        string $reference,
        ?User $affectedUser = null,
        ?string $notes = null
    ): PropertyPlot {
        $this->assertCanManageInventory($actor);

        if (! in_array($targetStatus, [PlotStatus::PAYMENT_PENDING, PlotStatus::PARTIALLY_PAID], true)) {
            throw new PlotInventoryException('Payment progress transition only supports payment_pending or partially_paid.');
        }

        return $this->transitionLockedPlot($property, $plot, $targetStatus, $actor, function (PropertyPlot $locked) use ($affectedUser, $notes) {
            if ($affectedUser !== null) {
                $this->assertNoHolderConflict($locked, $affectedUser);
            }

            return [
                'reserved_by_user_id' => $locked->reserved_by_user_id ?? $affectedUser?->id,
                'reserved_until'      => null,
                'notes'               => $notes ?? $locked->notes,
            ];
        }, $affectedUser, $reference, $notes, 'plot.payment_status_updated');
    }

    /**
     * Approve and assign an official plot allocation (strictly super_admin or admin with manage_properties).
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function approveAllocation(
        Property $property,
        PropertyPlot $plot,
        User $allottee,
        User $approver,
        ?string $reference = null,
        ?string $notes = null
    ): PropertyPlot {
        $this->assertCanApproveAllocation($approver);

        $ref = $reference ?: ('ALLOC-' . strtoupper(Str::random(8)));

        return $this->transitionLockedPlot($property, $plot, PlotStatus::ALLOCATED, $approver, function (PropertyPlot $locked) use ($allottee, $approver, $notes) {
            $this->assertNoHolderConflict($locked, $allottee);

            return [
                'allocated_to_user_id' => $allottee->id,
                'approved_by_id'       => $approver->id,
                'approved_at'          => now(),
                'reserved_until'       => null,
                'notes'                => $notes ?? $locked->notes,
            ];
        }, $allottee, $ref, $notes ?? 'Allocation approved.', 'plot.allocation_approved');
    }

    /**
     * Ensure an active reservation/payment holder cannot be overwritten without explicit release.
     *
     * @throws PlotInventoryException
     */
    protected function assertNoHolderConflict(PropertyPlot $locked, User $candidateUser): void
    {
        if (
            in_array($locked->status, [
                PlotStatus::RESERVED,
                PlotStatus::PAYMENT_PENDING,
                PlotStatus::PARTIALLY_PAID,
            ], true)
            && $locked->reserved_by_user_id !== null
            && (int) $locked->reserved_by_user_id !== (int) $candidateUser->id
        ) {
            throw new PlotInventoryException(
                "Plot [{$locked->plot_number}] is currently held in [{$locked->status->label()}] for another user and must be released before transferring to a different holder."
            );
        }
    }

    /**
     * Finalize a plot as permanently SOLD (strictly super_admin or admin with manage_properties).
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function markSold(
        Property $property,
        PropertyPlot $plot,
        User $approver,
        ?string $reference = null,
        ?string $notes = null
    ): PropertyPlot {
        $this->assertCanApproveAllocation($approver);

        $ref = $reference ?: ('SOLD-' . strtoupper(Str::random(8)));

        return $this->transitionLockedPlot($property, $plot, PlotStatus::SOLD, $approver, function (PropertyPlot $locked) use ($approver, $notes) {
            if (! $locked->allocated_to_user_id && ! $locked->reserved_by_user_id) {
                throw new PlotInventoryException('A plot must have an assigned allottee or buyer before marking as sold.');
            }

            return [
                'allocated_to_user_id' => $locked->allocated_to_user_id ?? $locked->reserved_by_user_id,
                'approved_by_id'       => $locked->approved_by_id ?? $approver->id,
                'approved_at'          => $locked->approved_at ?? now(),
                'reserved_until'       => null,
                'notes'                => $notes ?? $locked->notes,
            ];
        }, null, $ref, $notes ?? 'Final sale recorded.', 'plot.sold');
    }

    /**
     * Cancel a user reservation or administratively release a non-sold plot back to AVAILABLE.
     * Sold plots are permanently blocked from reverting to available.
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function cancelOrReleasePlot(
        Property $property,
        PropertyPlot $plot,
        User $actor,
        string $reason,
        ?string $reference = null
    ): PropertyPlot {
        $isManager = $actor->hasRole('super_admin') || $actor->can('manage_properties');

        return DB::transaction(function () use ($property, $plot, $actor, $isManager, $reason, $reference) {
            $locked = $this->lockPlotForProperty($property, $plot);

            if ($locked->isSold()) {
                throw new PlotInventoryException('A sold plot cannot be released or returned to available.');
            }

            $isOwnerCancellingReservation = $locked->status === PlotStatus::RESERVED
                && (int) $locked->reserved_by_user_id === (int) $actor->id;

            if (! $isManager && ! $isOwnerCancellingReservation) {
                throw new AuthorizationException('You are not authorized to release or cancel this plot.');
            }

            if (! $locked->status->canTransitionTo(PlotStatus::AVAILABLE)) {
                throw new PlotInventoryException("Plot in status [{$locked->status->label()}] cannot be released to available.");
            }

            $oldStatus = $locked->status;
            $affectedUserId = $locked->allocated_to_user_id ?? $locked->reserved_by_user_id;
            $ref = $reference ?: ('REL-' . strtoupper(Str::random(8)));

            $locked->update([
                'status'               => PlotStatus::AVAILABLE,
                'reserved_by_user_id'  => null,
                'reserved_until'       => null,
                'allocated_to_user_id' => null,
                'approved_by_id'       => null,
                'approved_at'          => null,
            ]);

            PlotAllocationLog::create([
                'property_plot_id' => $locked->id,
                'from_status'      => $oldStatus,
                'to_status'        => PlotStatus::AVAILABLE,
                'user_id'          => $affectedUserId,
                'actor_id'         => $actor->id,
                'reference'        => $ref,
                'notes'            => $reason,
            ]);

            $this->recordAudit($actor, 'plot.released', PropertyPlot::class, $locked->id, [
                'status' => $oldStatus->value,
            ], [
                'status'    => PlotStatus::AVAILABLE->value,
                'reason'    => $reason,
                'reference' => $ref,
            ]);

            $released = $locked->fresh();
            $this->notifyWatchersIfActive($property, "Plot [{$released->plot_number}] was released and is now available.");

            return $released;
        });
    }

    /**
     * Administratively toggle SUSPENDED, UNAVAILABLE, or restore AVAILABLE on non-sold plots.
     *
     * @throws PlotInventoryException|AuthorizationException
     */
    public function setPlotAvailability(
        Property $property,
        PropertyPlot $plot,
        PlotStatus $targetStatus,
        User $actor,
        string $reason
    ): PropertyPlot {
        $this->assertCanManageInventory($actor);

        if (! in_array($targetStatus, [PlotStatus::AVAILABLE, PlotStatus::SUSPENDED, PlotStatus::UNAVAILABLE], true)) {
            throw new PlotInventoryException('Availability updates only support available, suspended, or unavailable.');
        }

        $updated = $this->transitionLockedPlot($property, $plot, $targetStatus, $actor, function (PropertyPlot $locked) use ($targetStatus) {
            if (in_array($locked->status, [
                PlotStatus::RESERVED,
                PlotStatus::PAYMENT_PENDING,
                PlotStatus::PARTIALLY_PAID,
                PlotStatus::ALLOCATED,
            ], true)) {
                throw new PlotInventoryException(
                    "Committed plot in status [{$locked->status->label()}] must be released via cancelOrReleasePlot before toggling availability."
                );
            }

            if ($targetStatus === PlotStatus::AVAILABLE) {
                return [
                    'reserved_by_user_id'  => null,
                    'reserved_until'       => null,
                    'allocated_to_user_id' => null,
                    'approved_by_id'       => null,
                    'approved_at'          => null,
                ];
            }

            return [];
        }, null, 'AVAIL-' . strtoupper(Str::random(6)), $reason, 'plot.availability_updated');

        if ($targetStatus === PlotStatus::AVAILABLE) {
            $this->notifyWatchersIfActive($property, "Plot [{$updated->plot_number}] is now open for reservation.");
        }

        return $updated;
    }

    /**
     * Release all expired plot reservations back to AVAILABLE with immutable audit logs.
     */
    public function releaseExpiredReservations(): int
    {
        $expiredIds = PropertyPlot::where('status', PlotStatus::RESERVED)
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<=', now())
            ->pluck('id');

        $releasedCount = 0;
        $releasedByProperty = [];

        foreach ($expiredIds as $plotId) {
            DB::transaction(function () use ($plotId, &$releasedCount, &$releasedByProperty) {
                $locked = PropertyPlot::where('id', $plotId)->lockForUpdate()->first();
                if (! $locked || $locked->status !== PlotStatus::RESERVED) {
                    return;
                }

                if (! $locked->reserved_until || $locked->reserved_until->isFuture()) {
                    return;
                }

                $previousUserId = $locked->reserved_by_user_id;
                $expiredAt = $locked->reserved_until->toIso8601String();
                $reference = 'EXP-' . strtoupper(Str::random(8));

                $locked->update([
                    'status'              => PlotStatus::AVAILABLE,
                    'reserved_by_user_id' => null,
                    'reserved_until'      => null,
                ]);

                PlotAllocationLog::create([
                    'property_plot_id' => $locked->id,
                    'from_status'      => PlotStatus::RESERVED,
                    'to_status'        => PlotStatus::AVAILABLE,
                    'user_id'          => $previousUserId,
                    'actor_id'         => null,
                    'reference'        => $reference,
                    'notes'            => "Reservation expired automatically (deadline: {$expiredAt}).",
                ]);

                AuditLog::create([
                    'actor_id'    => null,
                    'action'      => 'plot.reservation_expired',
                    'entity_type' => PropertyPlot::class,
                    'entity_id'   => $locked->id,
                    'old_values'  => [
                        'status'              => PlotStatus::RESERVED->value,
                        'reserved_by_user_id' => $previousUserId,
                        'reserved_until'      => $expiredAt,
                    ],
                    'new_values'  => [
                        'status'    => PlotStatus::AVAILABLE->value,
                        'reference' => $reference,
                    ],
                    'created_at'  => now(),
                ]);

                $releasedCount++;
                $pid = (int) $locked->property_id;
                $releasedByProperty[$pid]['plots'][] = $locked->plot_number;
            });
        }

        // Dispatch a single deduplicated availability notification per active property after commits
        foreach ($releasedByProperty as $propertyId => $info) {
            $property = Property::find($propertyId);
            if ($property) {
                $plotNumbers = $info['plots'];
                $message = count($plotNumbers) === 1
                    ? "Plot [{$plotNumbers[0]}] reservation expired and is now available."
                    : count($plotNumbers) . ' plots (' . implode(', ', array_slice($plotNumbers, 0, 3)) . ') expired and are now available.';
                $this->notifyWatchersIfActive($property, $message);
            }
        }

        return $releasedCount;
    }

    protected function notifyWatchersIfActive(Property $property, string $reason): void
    {
        $freshProperty = $property->fresh() ?? $property;
        if ($freshProperty->status === PropertyStatus::ACTIVE) {
            app(PropertyFavouriteService::class)->notifyWatchersOfAvailability($freshProperty, $reason);
        }
    }

    /**
     * Shared transactional plot state transition executor with transition matrix & sold lock guard.
     */
    protected function transitionLockedPlot(
        Property $property,
        PropertyPlot $plot,
        PlotStatus $targetStatus,
        User $actor,
        callable $extraAttributesResolver,
        ?User $affectedUser,
        string $reference,
        ?string $notes,
        string $auditAction
    ): PropertyPlot {
        return DB::transaction(function () use ($property, $plot, $targetStatus, $actor, $extraAttributesResolver, $affectedUser, $reference, $notes, $auditAction) {
            $locked = $this->lockPlotForProperty($property, $plot);

            if ($locked->isSold()) {
                throw new PlotInventoryException("Plot [{$locked->plot_number}] is sold and cannot transition or be modified.");
            }

            if (! $locked->status->canTransitionTo($targetStatus)) {
                throw new PlotInventoryException(
                    "Invalid plot lifecycle transition from [{$locked->status->value}] to [{$targetStatus->value}]."
                );
            }

            $oldStatus = $locked->status;
            $previousHolderId = $locked->allocated_to_user_id ?? $locked->reserved_by_user_id;
            $attributes = array_merge(
                ['status' => $targetStatus],
                $extraAttributesResolver($locked)
            );

            $locked->update($attributes);

            $resolvedUserId = $affectedUser?->id
                ?? $locked->allocated_to_user_id
                ?? $locked->reserved_by_user_id
                ?? $previousHolderId;

            PlotAllocationLog::create([
                'property_plot_id' => $locked->id,
                'from_status'      => $oldStatus,
                'to_status'        => $targetStatus,
                'user_id'          => $resolvedUserId,
                'actor_id'         => $actor->id,
                'reference'        => $reference,
                'notes'            => $notes,
            ]);

            $this->recordAudit($actor, $auditAction, PropertyPlot::class, $locked->id, [
                'status' => $oldStatus->value,
            ], [
                'status'    => $targetStatus->value,
                'user_id'   => $resolvedUserId,
                'reference' => $reference,
                'notes'     => $notes,
            ]);

            return $locked->fresh();
        });
    }

    protected function lockPlotForProperty(Property $property, PropertyPlot $plot): PropertyPlot
    {
        $locked = PropertyPlot::where('id', $plot->id)->lockForUpdate()->firstOrFail();

        if ((int) $locked->property_id !== (int) $property->id) {
            throw new PlotInventoryException('Cross-property plot mismatch detected.');
        }

        return $locked;
    }

    protected function recordAudit(?User $actor, string $action, string $entityType, int $entityId, ?array $oldValues, ?array $newValues): void
    {
        AuditLog::create([
            'actor_id'    => $actor?->id,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'old_values'  => $oldValues,
            'new_values'  => $newValues,
            'ip_address'  => request()?->ip(),
            'user_agent'  => request()?->userAgent(),
            'created_at'  => now(),
        ]);
    }
}
