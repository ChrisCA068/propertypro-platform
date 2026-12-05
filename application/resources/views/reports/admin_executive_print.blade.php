<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Executive Financial Report — PropertyPro</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 0; padding: 32px; background: #f8fafc; }
        .sheet { max-width: 1000px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 32px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0b192c; padding-bottom: 18px; margin-bottom: 24px; }
        .brand { font-size: 22px; font-weight: 800; color: #0b192c; }
        .sub { font-size: 12px; color: #64748b; margin-top: 4px; }
        .meta { text-align: right; font-size: 12px; color: #475569; }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 24px; }
        .kpi { border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; background: #f8fafc; }
        .kpi-label { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #64748b; }
        .kpi-val { font-size: 16px; font-weight: 800; margin-top: 4px; font-family: ui-monospace, monospace; }
        h3 { font-size: 14px; margin: 24px 0 8px; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th { background: #f1f5f9; color: #475569; font-weight: 700; text-transform: uppercase; font-size: 10px; text-align: left; padding: 10px 8px; border-bottom: 1px solid #cbd5e1; }
        td { padding: 9px 8px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: ui-monospace, monospace; }
        .actions { margin-bottom: 16px; display: flex; justify-content: flex-end; }
        .btn { background: #2563eb; color: #fff; border: none; border-radius: 8px; padding: 8px 14px; font-size: 12px; font-weight: 700; cursor: pointer; }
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
                <div class="brand">PropertyPro Executive Financial Report</div>
                <div class="sub">Platform Capital, Collections, Rental Yields, Statutory WHT &amp; Disbursements (NGN)</div>
            </div>
            <div class="meta">
                <div><strong>Prepared For:</strong> {{ $generatedBy->name }}</div>
                <div><strong>Period:</strong> {{ $filters['from_date'] ?: 'Inception' }} to {{ $filters['to_date'] ?: $generatedAt->toDateString() }}</div>
                <div><strong>Generated:</strong> {{ $generatedAt->format('d M Y, H:i') }}</div>
            </div>
        </div>

        <div class="grid">
            <div class="kpi">
                <div class="kpi-label">Allotted Capital ({{ $kpis['allotted_count'] }} orders)</div>
                <div class="kpi-val">₦{{ number_format((float) $kpis['allotted_capital'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Verified Collections</div>
                <div class="kpi-val">₦{{ number_format((float) $kpis['verified_collections'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Overdue Instalments ({{ $kpis['instalment_overdue_count'] }})</div>
                <div class="kpi-val">₦{{ number_format((float) $kpis['instalment_overdue'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Net Dividends Disbursed</div>
                <div class="kpi-val">₦{{ number_format((float) $kpis['net_dividends'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Statutory WHT Remitted</div>
                <div class="kpi-val">₦{{ number_format((float) $kpis['wht_remitted'], 2) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Withdrawals Disbursed</div>
                <div class="kpi-val">₦{{ number_format((float) $kpis['withdrawals_paid'], 2) }}</div>
            </div>
        </div>

        <h3>Property Capital Performance</h3>
        <table>
            <thead>
                <tr>
                    <th>Property</th>
                    <th>Status</th>
                    <th class="num">Units Sold</th>
                    <th class="num">Available</th>
                    <th class="num">Capital Raised</th>
                </tr>
            </thead>
            <tbody>
                @forelse($propertyBreakdown as $prop)
                    <tr>
                        <td>{{ $prop['title'] }}</td>
                        <td>{{ strtoupper($prop['status']) }}</td>
                        <td class="num">{{ $prop['units_sold'] }}</td>
                        <td class="num">{{ $prop['available_units'] }}</td>
                        <td class="num">₦{{ number_format((float) $prop['capital_raised'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center; color:#64748b; padding:18px;">No properties found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
