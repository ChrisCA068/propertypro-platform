<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Investor Financial Statement — PropertyPro</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 0; padding: 32px; background: #f8fafc; }
        .sheet { max-width: 960px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 32px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0b192c; padding-bottom: 20px; margin-bottom: 24px; }
        .brand { font-size: 22px; font-weight: 800; color: #0b192c; letter-spacing: -0.02em; }
        .sub { font-size: 12px; color: #64748b; margin-top: 4px; }
        .meta { text-align: right; font-size: 12px; color: #475569; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 24px; }
        .kpi { border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; background: #f8fafc; }
        .kpi-label { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #64748b; }
        .kpi-val { font-size: 16px; font-weight: 800; margin-top: 4px; font-family: ui-monospace, monospace; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 12px; }
        th { background: #f1f5f9; color: #475569; font-weight: 700; text-transform: uppercase; font-size: 10px; text-align: left; padding: 10px 8px; border-bottom: 1px solid #cbd5e1; }
        td { padding: 10px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .num { text-align: right; font-family: ui-monospace, monospace; }
        .credit { color: #047857; font-weight: 700; }
        .debit { color: #be123c; font-weight: 700; }
        .actions { margin-bottom: 16px; display: flex; justify-content: flex-end; gap: 8px; }
        .btn { background: #2563eb; color: #fff; border: none; border-radius: 8px; padding: 8px 14px; font-size: 12px; font-weight: 700; cursor: pointer; }
        .btn-secondary { background: #0f172a; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { border: none; padding: 0; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" class="btn" onclick="window.print()">Print / Save as PDF</button>
    </div>
    <div class="sheet">
        <div class="header">
            <div>
                <div class="brand">PropertyPro Institutional Statement</div>
                <div class="sub">Double-Entry Verified Investor Account Activity (NGN)</div>
            </div>
            <div class="meta">
                <div><strong>Investor:</strong> {{ $investor->name }}</div>
                <div><strong>Email:</strong> {{ $investor->email }}</div>
                <div><strong>Period:</strong> {{ $filters['from_date'] ?: 'Inception' }} to {{ $filters['to_date'] ?: $generatedAt->toDateString() }}</div>
                <div><strong>Generated:</strong> {{ $generatedAt->format('d M Y, H:i') }}</div>
            </div>
        </div>

        <div class="grid">
            <div class="kpi">
                <div class="kpi-label">Opening Balance</div>
                <div class="kpi-val">₦{{ number_format((float) $summary['opening_balance'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Total Credits</div>
                <div class="kpi-val credit">₦{{ number_format((float) $summary['total_credits'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Total Debits</div>
                <div class="kpi-val debit">₦{{ number_format((float) $summary['total_debits'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Closing Balance</div>
                <div class="kpi-val">₦{{ number_format((float) $summary['closing_balance'], 2) }}</div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Journal #</th>
                    <th>Account</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th class="num">Credit (+)</th>
                    <th class="num">Debit (-)</th>
                    <th class="num">Balance</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td>{{ $entry['posted_date'] }}</td>
                        <td style="font-family: ui-monospace, monospace;">{{ $entry['entry_number'] }}</td>
                        <td>{{ $entry['account_number'] }}</td>
                        <td>{{ $entry['category'] }}</td>
                        <td>{{ $entry['description'] }}</td>
                        <td class="num credit">{{ $entry['credit_amount'] > 0 ? '₦' . number_format($entry['credit_amount'], 2) : '—' }}</td>
                        <td class="num debit">{{ $entry['debit_amount'] > 0 ? '₦' . number_format($entry['debit_amount'], 2) : '—' }}</td>
                        <td class="num">₦{{ number_format($entry['running_balance'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align:center; color:#64748b; padding: 24px;">No ledger entries found for the selected statement period.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
