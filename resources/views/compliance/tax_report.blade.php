<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tax Report {{ $year }} — BlocPoint</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #333; }
        .container { max-width: 750px; margin: 0 auto; padding: 30px; }
        .header     { border-bottom: 2px solid #1a2f5e; padding-bottom: 16px; margin-bottom: 24px; }
        .logo       { font-size: 22px; font-weight: bold; color: #1a2f5e; }
        .logo span  { color: #f59e0b; }
        h2          { font-size: 16px; color: #1a2f5e; margin-top: 6px; }
        table       { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th          { background: #1a2f5e; color: #fff; padding: 10px 12px; text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; }
        td          { padding: 9px 12px; border-bottom: 1px solid #e5e7eb; }
        tr:nth-child(even) td { background: #f8fafc; }
        .total-row td { font-weight: bold; background: #f0f9ff; border-top: 2px solid #1a2f5e; }
        .status-paid    { color: #16a34a; font-weight: bold; }
        .status-pending { color: #d97706; font-weight: bold; }
        .status-overdue { color: #dc2626; font-weight: bold; }
        .footer     { margin-top: 30px; padding-top: 16px; border-top: 1px solid #e5e7eb; font-size: 11px; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo">Bloc<span>Point</span></div>
            <h2>Annual Tax Report — {{ $year }}</h2>
            <p style="margin-top: 4px; font-size: 11px; color: #64748b;">Generated: {{ now()->format('d M Y') }}</p>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Period</th>
                    <th>Type</th>
                    <th>Total Income (₦)</th>
                    <th>Total Tax (₦)</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @php $totalIncome = 0; $totalTax = 0; @endphp
                @forelse($summaries as $s)
                    @php
                        $period = $s->period_type === 'monthly'
                            ? sprintf('%04d-%02d', $s->period_year, $s->period_month)
                            : sprintf('%04d-Q%d', $s->period_year, $s->period_quarter ?? 1);
                        $totalIncome += (float) $s->total_income;
                        $totalTax    += (float) $s->total_tax;
                    @endphp
                    <tr>
                        <td>{{ $period }}</td>
                        <td>{{ ucfirst($s->period_type) }}</td>
                        <td>{{ number_format((float) $s->total_income, 2) }}</td>
                        <td>{{ number_format((float) $s->total_tax, 2) }}</td>
                        <td class="status-{{ $s->payment_status }}">{{ ucfirst($s->payment_status) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align:center; color:#9ca3af; padding: 20px;">No tax records found for {{ $year }}.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($summaries->count() > 0)
            <tfoot>
                <tr class="total-row">
                    <td colspan="2">TOTAL</td>
                    <td>{{ number_format($totalIncome, 2) }}</td>
                    <td>{{ number_format($totalTax, 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
            @endif
        </table>

        <div class="footer">
            BlocPoint Fintech Ltd — Automated Tax Report | For compliance purposes only
        </div>
    </div>
</body>
</html>
