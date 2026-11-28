<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Agent\Models\AgentTerritory;
use App\Domains\Agent\Services\AgentTerritoryService;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminAgentTerritoryController extends Controller
{
    public function __construct(
        private readonly AgentTerritoryService $territoryService,
    ) {}

    public function store(Request $request, AgentProfile $agentProfile): RedirectResponse
    {
        $validated = $request->validate([
            'country_id'  => ['nullable', 'integer', 'exists:countries,id'],
            'state_id'    => ['nullable', 'integer', 'exists:states,id'],
            'lga_id'      => ['nullable', 'integer', 'exists:lgas,id'],
            'locality_id' => ['nullable', 'integer', 'exists:localities,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'is_primary'  => ['nullable', 'boolean'],
        ]);

        try {
            $territory = $this->territoryService->assign(
                $agentProfile,
                $validated,
                $request->user(),
                (bool) ($validated['is_primary'] ?? false),
            );

            $this->audit($request, 'agent.territory.assigned', $territory->id, null, [
                'agent_profile_id' => $agentProfile->id,
                'country_id'       => $territory->country_id,
                'state_id'         => $territory->state_id,
                'lga_id'           => $territory->lga_id,
                'locality_id'      => $territory->locality_id,
                'district_id'      => $territory->district_id,
                'is_primary'       => $territory->is_primary,
            ]);

            return back()->with('success', 'Agent territory assigned successfully.');
        } catch (InvalidGeographyHierarchyException $e) {
            return back()->withInput()->withErrors(['geography' => $e->getMessage()]);
        } catch (QueryException $e) {
            return back()->withInput()->withErrors([
                'geography' => 'This territory scope is already assigned to the selected agent.',
            ]);
        }
    }

    public function setPrimary(Request $request, AgentProfile $agentProfile, AgentTerritory $territory): RedirectResponse
    {
        abort_if($territory->agent_profile_id !== $agentProfile->id, 404);

        $updated = $this->territoryService->setPrimary($territory);
        $this->audit($request, 'agent.territory.primary_set', $updated->id, ['is_primary' => false], ['is_primary' => true]);

        return back()->with('success', 'Primary territory updated.');
    }

    public function suspend(Request $request, AgentProfile $agentProfile, AgentTerritory $territory): RedirectResponse
    {
        abort_if($territory->agent_profile_id !== $agentProfile->id, 404);

        $old = ['status' => $territory->status->value];
        $updated = $this->territoryService->suspend($territory);
        $this->audit($request, 'agent.territory.suspended', $updated->id, $old, ['status' => $updated->status->value]);

        return back()->with('success', 'Territory suspended.');
    }

    public function activate(Request $request, AgentProfile $agentProfile, AgentTerritory $territory): RedirectResponse
    {
        abort_if($territory->agent_profile_id !== $agentProfile->id, 404);

        $old = ['status' => $territory->status->value];
        $updated = $this->territoryService->activate($territory);
        $this->audit($request, 'agent.territory.activated', $updated->id, $old, ['status' => $updated->status->value]);

        return back()->with('success', 'Territory activated.');
    }

    private function audit(Request $request, string $action, int $territoryId, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'actor_id'    => $request->user()->id,
            'action'      => $action,
            'entity_type' => AgentTerritory::class,
            'entity_id'   => $territoryId,
            'old_values'  => $old,
            'new_values'  => $new,
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'created_at'  => now(),
        ]);
    }
}
