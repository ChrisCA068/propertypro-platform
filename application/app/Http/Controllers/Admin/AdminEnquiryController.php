<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Property\Enums\EnquiryStatus;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminEnquiryController extends Controller
{
    public function index(Request $request): Response
    {
        $assignmentFilter = $request->string('assignment')->toString();
        $statusFilter = $request->string('status')->toString();

        $query = PropertyEnquiry::with(['property:id,uuid,title,slug', 'assignedAgent:id,name,email', 'user:id,name,email'])
            ->latest('id');

        if ($assignmentFilter === 'unassigned') {
            $query->whereNull('assigned_agent_id');
        } elseif ($assignmentFilter === 'assigned') {
            $query->whereNotNull('assigned_agent_id');
        } else {
            $assignmentFilter = 'all';
        }

        $validStatuses = array_column(EnquiryStatus::cases(), 'value');
        if ($statusFilter !== '' && in_array($statusFilter, $validStatuses, true)) {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = '';
        }

        $enquiries = $query->paginate(20)->withQueryString();

        $eligibleAgents = User::role('agent')
            ->where('account_status', AccountStatus::ACTIVE)
            ->whereHas('agentProfile', fn ($q) => $q->where('agent_status', AgentStatus::APPROVED))
            ->select(['id', 'name', 'email'])
            ->orderBy('name')
            ->get();

        return Inertia::render('Admin/Enquiries/Index', [
            'enquiries' => $enquiries,
            'agents'    => $eligibleAgents,
            'statuses'  => $validStatuses,
            'filters'   => [
                'assignment' => $assignmentFilter,
                'status'     => $statusFilter,
            ],
        ]);
    }

    public function assign(Request $request, PropertyEnquiry $enquiry): RedirectResponse
    {
        $validated = $request->validate([
            'assigned_agent_id' => ['required', 'integer', 'exists:users,id'],
            'admin_notes'       => ['nullable', 'string', 'max:1000'],
        ]);

        $targetAgentId = (int) $validated['assigned_agent_id'];
        $adminNotes = array_key_exists('admin_notes', $validated) ? $validated['admin_notes'] : null;

        DB::transaction(function () use ($request, $enquiry, $targetAgentId, $adminNotes): void {
            $locked = PropertyEnquiry::whereKey($enquiry->id)->lockForUpdate()->firstOrFail();

            $targetAgent = User::with('agentProfile')->find($targetAgentId);
            if (
                $targetAgent === null
                || $targetAgent->account_status !== AccountStatus::ACTIVE
                || ! $targetAgent->hasRole('agent')
                || $targetAgent->agentProfile?->agent_status !== AgentStatus::APPROVED
            ) {
                throw ValidationException::withMessages([
                    'assigned_agent_id' => 'Selected user must be an active, approved agent.',
                ]);
            }

            $notesUnchanged = $adminNotes === null || $adminNotes === $locked->admin_notes;
            if ((int) $locked->assigned_agent_id === $targetAgent->id && $notesUnchanged) {
                return;
            }

            $oldValues = [
                'assigned_agent_id' => $locked->assigned_agent_id,
                'admin_notes'       => $locked->admin_notes,
            ];

            $update = ['assigned_agent_id' => $targetAgent->id];
            if ($adminNotes !== null) {
                $update['admin_notes'] = $adminNotes;
            }

            $locked->update($update);
            $fresh = $locked->fresh();

            AuditLog::create([
                'actor_id'    => $request->user()->id,
                'action'      => 'enquiry.agent_assigned',
                'entity_type' => PropertyEnquiry::class,
                'entity_id'   => $fresh->id,
                'old_values'  => $oldValues,
                'new_values'  => [
                    'assigned_agent_id' => $fresh->assigned_agent_id,
                    'admin_notes'       => $fresh->admin_notes,
                ],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'created_at'  => now(),
            ]);
        });

        return redirect()->back()->with('success', 'Enquiry agent assignment updated.');
    }
}
