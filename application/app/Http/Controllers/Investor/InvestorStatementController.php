<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\LedgerPosting;
use App\Domains\Financial\Services\InvestorStatementService;
use App\Http\Controllers\Controller;
use App\Support\CsvExportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvestorStatementController extends Controller
{
    public function __construct(
        protected InvestorStatementService $statementService,
        protected CsvExportService $csvExport
    ) {}

    /**
     * Display the investor's date-filtered ledger statement and account balances.
     */
    public function index(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        $data = $this->statementService->buildStatementData(
            $request->user(),
            $filters['from_date'],
            $filters['to_date'],
            $filters['account_scope']
        );

        return Inertia::render('Investor/Statements', [
            'accounts' => $data['accounts'],
            'entries'  => $data['entries'],
            'summary'  => $data['summary'],
            'filters'  => $filters,
        ]);
    }

    /**
     * Stream a formula-safe CSV statement for the authenticated investor.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $this->validateFilters($request);
        $user = $request->user();

        $query = $this->statementService->buildPostingsQuery(
            $user,
            $filters['from_date'],
            $filters['to_date'],
            $filters['account_scope']
        );

        $filename = 'propertypro-statement-' . now()->format('Y-m-d') . '.csv';

        return $this->csvExport->streamQuery(
            $query,
            $filename,
            ['Posted At', 'Journal Entry #', 'Account Number', 'Account Name', 'Category', 'Description', 'Direction', 'Amount', 'Currency'],
            fn (LedgerPosting $posting): array => [
                $posting->journalEntry?->posted_at?->toDateTimeString() ?? '',
                $posting->journalEntry?->entry_number ?? '',
                $posting->account?->account_number ?? '',
                $posting->account?->name ?? '',
                $this->statementService->formatReferenceCategory($posting->journalEntry?->reference_type),
                $posting->journalEntry?->description ?? '',
                $posting->direction instanceof PostingDirection ? strtoupper($posting->direction->value) : strtoupper((string) $posting->direction),
                number_format((float) $posting->amount, 2, '.', ''),
                $posting->currency,
            ]
        );
    }

    /**
     * Render a print-ready institutional statement view (supports Save as PDF via browser print).
     */
    public function printView(Request $request): View
    {
        $filters = $this->validateFilters($request);
        $user = $request->user()->loadMissing('kycProfile');
        $data = $this->statementService->buildStatementData(
            $user,
            $filters['from_date'],
            $filters['to_date'],
            $filters['account_scope']
        );

        return view('statements.investor_print', [
            'investor'    => $user,
            'accounts'    => $data['accounts'],
            'entries'     => $data['entries'],
            'summary'     => $data['summary'],
            'filters'     => $filters,
            'generatedAt' => now(),
        ]);
    }

    /**
     * @return array{from_date: ?string, to_date: ?string, account_scope: string}
     */
    protected function validateFilters(Request $request): array
    {
        $validated = $request->validate([
            'from_date'     => ['nullable', 'date'],
            'to_date'       => ['nullable', 'date', 'after_or_equal:from_date'],
            'account_scope' => ['nullable', 'in:all,wallet,capital'],
        ]);

        return [
            'from_date'     => $validated['from_date'] ?? null,
            'to_date'       => $validated['to_date'] ?? null,
            'account_scope' => $validated['account_scope'] ?? 'all',
        ];
    }
}
