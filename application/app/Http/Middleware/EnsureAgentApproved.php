<?php

namespace App\Http\Middleware;

use App\Domains\Agent\Enums\AgentStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAgentApproved
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->hasRole('agent')) {
            $status = $user->agentProfile?->agent_status;

            if ($status !== AgentStatus::APPROVED) {
                if (! $request->routeIs('agent.onboarding*')) {
                    return redirect()->route('agent.onboarding');
                }
            }
        }

        return $next($request);
    }
}
