<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Withdrawal\Actions\ReviewWithdrawalAction;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminWithdrawalController extends Controller
{
    public function __construct(
        protected ReviewWithdrawalAction $reviewAction
    ) {}

    /**
     * Display withdrawals pending administrative approval.
     */
    public function index(Request $request): Response
    {
        $withdrawals = WithdrawalRequest::with('user')
            ->latest()
            ->paginate(15)
            ->through(function (WithdrawalRequest $withdrawal) {
                $item = $withdrawal->toArray();
                $decoded = json_decode((string) ($withdrawal->payout_details_encrypted ?? ''), true);
                $item['payout_details'] = is_array($decoded) ? $decoded : null;

                return $item;
            });

        return Inertia::render('Admin/Withdrawals/Index', [
            'withdrawals' => $withdrawals,
        ]);
    }

    /**
     * Approve or reject a withdrawal request.
     */
    public function update(Request $request, WithdrawalRequest $withdrawalRequest): RedirectResponse
    {
        $validated = $request->validate([
            'approved'         => ['required', 'boolean'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
            'payout_reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->reviewAction->execute(
                $withdrawalRequest,
                (bool) $validated['approved'],
                $request->user(),
                $validated['rejection_reason'] ?? null,
                $validated['payout_reference'] ?? null
            );

            $actionWord = $validated['approved'] ? 'approved and settled' : 'rejected and refunded';
            return back()->with('success', "Withdrawal request was successfully {$actionWord}.");
        } catch (\Throwable $e) {
            return back()->withErrors(['withdrawal' => $e->getMessage()]);
        }
    }
}
