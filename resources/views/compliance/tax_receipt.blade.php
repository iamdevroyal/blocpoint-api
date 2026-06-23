<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Remittance Receipt — BlocPoint</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 13px; color: #333; background: #fff; }
        .container  { max-width: 700px; margin: 0 auto; padding: 40px 30px; }
        .header     { border-bottom: 2px solid #1a2f5e; padding-bottom: 20px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: flex-start; }
        .logo       { font-size: 24px; font-weight: bold; color: #1a2f5e; }
        .logo span  { color: #f59e0b; }
        .receipt-title { text-align: right; }
        .receipt-title h2 { font-size: 18px; color: #1a2f5e; }
        .receipt-title p  { font-size: 12px; color: #666; margin-top: 4px; }
        .badge      { display: inline-block; background: #16a34a; color: #fff; font-size: 11px; padding: 3px 10px; border-radius: 20px; font-weight: bold; text-transform: uppercase; margin-top: 6px; }
        .section    { margin-bottom: 24px; }
        .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; color: #1a2f5e; letter-spacing: 0.8px; border-bottom: 1px solid #e5e7eb; padding-bottom: 6px; margin-bottom: 14px; }
        table       { width: 100%; border-collapse: collapse; }
        table td    { padding: 8px 0; vertical-align: top; }
        table td:last-child { text-align: right; font-weight: 500; }
        .tax-amount { font-size: 28px; font-weight: bold; color: #1a2f5e; text-align: center; padding: 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 24px; }
        .tax-amount span { display: block; font-size: 12px; color: #64748b; font-weight: normal; margin-bottom: 4px; }
        .footer     { margin-top: 40px; padding-top: 20px; border-top: 1px solid #e5e7eb; text-align: center; color: #9ca3af; font-size: 11px; }
        .firs-ref   { background: #f0fdf4; border: 1px solid #86efac; padding: 12px 16px; border-radius: 6px; text-align: center; margin: 20px 0; }
        .firs-ref .label { font-size: 11px; color: #15803d; text-transform: uppercase; font-weight: bold; }
        .firs-ref .ref   { font-size: 20px; font-weight: bold; color: #166534; letter-spacing: 2px; margin-top: 4px; font-family: monospace; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo">Bloc<span>Point</span></div>
            <div class="receipt-title">
                <h2>Tax Remittance Receipt</h2>
                <p>Reference: {{ $submission->firs_reference ?? 'N/A' }}</p>
                <span class="badge">✓ FIRS Confirmed</span>
            </div>
        </div>

        <div class="tax-amount">
            <span>Total Tax Submitted</span>
            ₦{{ number_format((float) $submission->tax_amount, 2) }}
        </div>

        <div class="firs-ref">
            <div class="label">FIRS Reference Number</div>
            <div class="ref">{{ $submission->firs_reference ?? 'N/A' }}</div>
        </div>

        <div class="section">
            <div class="section-title">Taxpayer Details</div>
            <table>
                <tr>
                    <td>Agent Name</td>
                    <td>{{ $agent->name ?? 'N/A' }}</td>
                </tr>
                <tr>
                    <td>Tax Identification Number (TIN)</td>
                    <td>{{ $submission->tin }}</td>
                </tr>
                <tr>
                    <td>Agent ID</td>
                    <td>{{ $submission->agent_id }}</td>
                </tr>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Remittance Details</div>
            <table>
                <tr>
                    <td>Tax Period</td>
                    <td>{{ sprintf('%04d-%02d', $submission->period_year, $submission->period_month) }}</td>
                </tr>
                <tr>
                    <td>Gross Income Declared</td>
                    <td>₦{{ number_format((float) $submission->income_amount, 2) }}</td>
                </tr>
                <tr>
                    <td>Tax Amount Remitted</td>
                    <td>₦{{ number_format((float) $submission->tax_amount, 2) }}</td>
                </tr>
                <tr>
                    <td>Submission Status</td>
                    <td>{{ ucfirst($submission->status) }}</td>
                </tr>
                <tr>
                    <td>Submitted At</td>
                    <td>{{ $submission->submitted_at?->format('d M Y, H:i') ?? 'N/A' }} WAT</td>
                </tr>
            </table>
        </div>

        <div class="footer">
            <p>This receipt is computer-generated and is valid for tax compliance purposes.</p>
            <p style="margin-top: 6px;">BlocPoint Fintech Ltd — CAC Reg: RC-XXXXXXX | Tax ID: XXXXXX</p>
            <p style="margin-top: 6px;">Generated: {{ now()->format('d M Y, H:i') }} WAT</p>
        </div>
    </div>
</body>
</html>
