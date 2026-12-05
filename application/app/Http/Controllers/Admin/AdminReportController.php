<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\LedgerPosting;
use App\Domains\Financial\Services\PlatformAnalyticsService;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Http\Controllers\Controller;
use App\Support\CsvExportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminReportController extends Controller
{
    public function __construct(
        protected PlatformAnalyticsService $analyticsService,
        protected CsvExportService $csvExport
    ) {}

    /**
     * Render the Executive Financial Reporting & Platform Analytics console.
     */
    public function index(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        $report = $this->analyticsService->buildReportData($filters['from_date'], $filters['to_date']);

        return Inertia::render('Admin/Reports/Index', [
            'kpis'              => $report['kpis'],
            'propertyBreakdown' => $report['propertyBreakdown'],
            'monthlyTrend'      => $report['monthlyTrend'],
            'filters'           => $filters,
        ]);
    }

    /**
     * Stream a formula-safe CSV export for the requested financial dataset.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $this->validateFilters($request);
        $dataset = (string) $request->validate([
            'dataset' => ['required', 'in:investments,instalments,commissions,withdrawals,ledger'],
        ])['dataset'];

        $query = $this->analyticsService->buildExportQuery($dataset, $filters['from_date'], $filters['to_date']);
        $filename = "propertypro-{$dataset}-" . now()->format('Y-m-d') . '.csv';

        return match ($dataset) {
            'investments' => $this->csvExport->streamQuery(
                $query,
                $filename,
                ['UUID', 'Investor', 'Email', 'Property', 'Model', 'Units', 'Total Amount', 'Currency', 'Status', 'Allotted At'],
                static fn (Investment $inv): array => [
                    $inv->uuid,
                    $inv->user?->name ?? '',
                    $inv->user?->email ?? '',
                    $inv->property?->title ?? '',
                    $inv->investment_model?->value ?? (string) $inv->investment_model,
                    $inv->units_count,
                    number_format((float) $inv->total_amount, 2, '.', ''),
                    $inv->currency,
                    $inv->status?->value ?? (string) $inv->status,
                    $inv->allotted_at?->toDateTimeString() ?? '',
                ]
            ),
            'instalments' => $this->csvExport->streamQuery(
                $query,
                $filename,
                ['UUID', 'Investor', 'Property', 'Instalment #', 'Amount Due', 'Amount Paid', 'Remaining', 'Due Date', 'Status', 'Paid At'],
                static fn (Instalment $inst): array => [
                    $inst->uuid,
                    $inst->investment?->user?->name ?? '',
                    $inst->investment?->property?->title ?? '',
                    $inst->instalment_number,
                    number_format((float) $inst->amount_due, 2, '.', ''),
                    number_format((float) $inst->amount_paid, 2, '.', ''),
                    number_format($inst->remainingBalance(), 2, '.', ''),
                    $inst->due_date?->toDateString() ?? '',
                    $inst->effectiveStatus(),
                    $inst->paid_at?->toDateTimeString() ?? '',
                ]
            ),
            'commissions' => $this->csvExport->streamQuery(
                $query,
                $filename,
                ['UUID', 'Agent', 'Investor', 'Property', 'Generation', 'Rate %', 'Commission Amount', 'Currency', 'Status', 'Credited At'],
                static fn (Commission $comm): array => [
                    $comm->uuid,
                    $comm->beneficiary?->name ?? '',
                    $comm->investor?->name ?? '',
                    $comm->investment?->property?->title ?? '',
                    $comm->generation,
                    $comm->rate_percent,
                    number_format((float) $comm->commission_amount, 2, '.', ''),
                    $comm->currency,
                    $comm->status?->value ?? (string) $comm->status,
                    $comm->credited_at?->toDateTimeString() ?? '',
                ]
            ),
            'withdrawals' => $this->csvExport->streamQuery(
                $query,
                $filename,
                ['UUID', 'User', 'Email', 'Amount', 'Currency', 'Status', 'Bank Name', 'Requested At', 'Processed At'],
                static fn (WithdrawalRequest $w): array => [
                    $w->uuid,
                    $w->user?->name ?? '',
                    $w->user?->email ?? '',
                    number_format((float) $w->amount, 2, '.', ''),
                    $w->currency,
                    $w->status?->value ?? (string) $w->status,
                    $w->bank_name ?? '',
                    $w->created_at?->toDateTimeString() ?? '',
                    $w->processed_at?->toDateTimeString() ?? '',
                ]
            ),
            'ledger' => $this->csvExport->streamQuery(
                $query,
                $filename,
                ['Posted At', 'Journal #', 'Account Number', 'Account Name', 'Direction', 'Amount', 'Currency', 'Description'],
                static fn (LedgerPosting $p): array => [
                    $p->journalEntry?->posted_at?->toDateTimeString() ?? '',
                    $p->journalEntry?->entry_number ?? '',
                    $p->account?->account_number ?? '',
                    $p->account?->name ?? '',
                    $p->direction instanceof PostingDirection ? strtoupper($p->direction->value) : strtoupper((string) $p->direction),
                    number_format((float) $p->amount, 2, '.', ''),
                    $p->currency,
                    $p->journalEntry?->description ?? '',
                ]
            ),
        };
    }

    /**
     * Render a print-ready executive financial report (supports Save as PDF via browser print).
     */
    public function printView(Request $request): View
    {
        $filters = $this->validateFilters($request);
        $report = $this->analyticsService->buildReportData($filters['from_date'], $filters['to_date']);

        return view('reports.admin_executive_print', [
            'kpis'              => $report['kpis'],
            'propertyBreakdown' => $report['propertyBreakdown'],
            'monthlyTrend'      => $report['monthlyTrend'],
            'filters'           => $filters,
            'generatedBy'       => $request->user(),
            'generatedAt'       => now(),
        ]);
    }

    /**
     * @return array{from_date: ?string, to_date: ?string}
     */
    protected function validateFilters(Request $request): array
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date'   => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);

        return [
            'from_date' => $validated['from_date'] ?? null,
            'to_date'   => $validated['to_date'] ?? null,
        ];
    }
}
