<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoleSwitchController extends Controller
{
    /**
     * Switch the active workspace role for users holding multiple roles (e.g. Agent & Investor).
     */
    public function switch(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(['investor', 'agent'])],
        ]);

        $targetRole = $validated['role'];

        abort_unless($user->hasRole($targetRole), 403, 'You do not hold the requested workspace role.');

        $request->session()->put('active_role', $targetRole);

        return redirect()->route('dashboard')->with('success', 'Switched workspace to ' . ucfirst($targetRole) . ' view.');
    }
}
