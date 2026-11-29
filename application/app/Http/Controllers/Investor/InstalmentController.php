<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Investment\Actions\PayInstalmentAction;
use App\Domains\Investment\Models\Instalment;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class InstalmentController extends Controller
{
    /**
     * List instalments for the authenticated investor.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $query = Instalment::with('investment.property')
            ->whereHas('investment', fn($q) => $q->where('user_id', $user->id));

        // Optional status filter
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $instalments = $query->orderBy('due_date')->get();
        return inertia('Investor/Instalments', ['instalments' => $instalments]);
    }

    /**
     * Show a single instalment.
     */
    public function show(Instalment $instalment)
    {
        Gate::authorize('view', $instalment);
        $instalment->load('investment.property');
        return inertia('Investor/InstalmentDetail', ['instalment' => $instalment]);
    }

    /**
     * Pay an instalment.
     */
    public function pay(Request $request, Instalment $instalment)
    {
        Gate::authorize('pay', $instalment);
        // The amount to pay – for now we require full payment.
        $amount = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
        ])['amount'];

        $action = app(PayInstalmentAction::class);
        $action->execute($instalment, $amount);

        return redirect()->route('investor.instalments');
    }
}
