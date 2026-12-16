<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Draft Notice to Explain</title>
    <style>
        @page { margin: 42px 48px 54px; }
        body { color: #172a45; font: 11px/1.55 "DejaVu Sans", sans-serif; }
        h1 { margin: 0 0 6px; font-size: 19px; }
        p { margin: 0 0 12px; }
        .draft { margin-bottom: 20px; border: 1px solid #a16207; background: #fef3c7; padding: 8px 11px; color: #78350f; font-weight: bold; }
        .meta { width: 100%; margin: 0 0 22px; border-collapse: collapse; }
        .meta th { width: 95px; text-align: left; vertical-align: top; }
        .meta td, .meta th { padding: 3px 0; }
        .findings { width: 100%; margin: 14px 0 20px; border-collapse: collapse; }
        .findings thead { display: table-header-group; }
        .findings tr { page-break-inside: avoid; }
        .findings th, .findings td { border: 1px solid #cbd5e1; padding: 7px 8px; vertical-align: top; text-align: left; }
        .findings th { background: #e2e8f0; }
        .signatures { width: 100%; margin-top: 32px; border-collapse: collapse; }
        .signatures td { width: 50%; padding-top: 30px; vertical-align: top; }
        .line { width: 85%; border-top: 1px solid #64748b; padding-top: 4px; }
        .muted { color: #64748b; }
    </style>
</head>
<body>
    <div class="draft">DRAFT FOR HR REVIEW — NOT APPROVED FOR DELIVERY</div>
    <h1>Notice to Explain</h1>
    <table class="meta">
        <tr><th>To</th><td>{{ $employee->full_name }}</td></tr>
        <tr><th>Position</th><td>{{ implode(', ', $employee->positions()) ?: 'Not recorded' }}</td></tr>
        <tr><th>From</th><td>Human Resource Department</td></tr>
        <tr><th>Date prepared</th><td>{{ $generatedOn->format('F j, Y') }}</td></tr>
        <tr><th>Subject</th><td>Notice to Explain — {{ $findingLabel }}</td></tr>
    </table>

    <p>This draft summarizes attendance findings in the selected report dates. HR must verify the punches, schedule, and approved leave before deciding whether to issue a notice.</p>
    <table class="findings">
        <thead><tr><th>Date</th><th>Time In</th><th>Time Out</th><th>Finding</th></tr></thead>
        <tbody>
            @foreach ($findings as $finding)
                <tr>
                    <td>{{ \Carbon\CarbonImmutable::parse($finding['date'])->format('F j, Y') }}</td>
                    <td>{{ $finding['time_in'] ?? '—' }}</td>
                    <td>{{ $finding['time_out'] ?? '—' }}</td>
                    <td><strong>{{ $findingLabel }}</strong><br>{{ $finding['reason'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p>If this notice is approved and delivered, please submit a written explanation about these records within {{ $responseDays }} calendar days from receipt. HR will review your explanation and the available records before any decision.</p>
    <p>Thank you for your attention to this matter.</p>

    <table class="signatures"><tr>
        <td><div class="line">Documented by<br><span class="muted">Human Resource Department</span></div></td>
        <td><div class="line">Reviewed by<br><span class="muted">Authorized HR reviewer</span></div></td>
    </tr></table>
    <table class="signatures"><tr><td><div class="line">Received and acknowledged by<br><span class="muted">Signature over printed name / Date</span></div></td></tr></table>
</body>
</html>
