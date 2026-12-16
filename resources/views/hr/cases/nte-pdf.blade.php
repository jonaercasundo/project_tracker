<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>NTE - {{ $findingLabel }}</title>
    <style>
        @if (is_file('C:\Windows\Fonts\BOOKOS.TTF'))
            @font-face { font-family: Bookman; font-weight: normal; src: url("data:font/truetype;base64,{{ base64_encode(file_get_contents('C:\Windows\Fonts\BOOKOS.TTF')) }}") format('truetype'); }
            @font-face { font-family: Bookman; font-weight: bold; src: url("data:font/truetype;base64,{{ base64_encode(file_get_contents('C:\Windows\Fonts\BOOKOSB.TTF')) }}") format('truetype'); }
        @endif
        @page { size: A4 portrait; margin: 72pt 72pt 72pt 72pt; }
        body { margin: 0; color: #000; font: 10pt/1.12 Bookman, 'Bookman Old Style', serif; }
        .logo { display: block; width: 262pt; height: auto; margin: -34pt auto 12pt; }
        .details { width: 100%; border-collapse: collapse; margin-bottom: 8pt; }
        .details td { padding: 0 2pt; vertical-align: top; }
        .details .label { width: 118pt; font-weight: bold; }
        .details .colon { width: 12pt; }
        .rule { border-top: 1px solid #000; margin: 0 0 10pt; }
        p { margin: 0 0 6pt; text-align: justify; }
        .incidents { width: 100%; border-collapse: collapse; margin: 8pt 0 10pt; }
        .incidents thead { display: table-header-group; }
        .incidents tr { page-break-inside: avoid; }
        .incidents td { width: 50%; border: 1px solid #000; padding: 4pt 6pt; text-align: left; }
        .signatures { width: 100%; border-collapse: collapse; margin-top: 16pt; font-size: 8pt; }
        .signatures td { width: 50%; vertical-align: top; }
        .signature-names td { padding-top: 14pt; }
        .acknowledgement { margin-top: 16pt; }
        .footer { position: fixed; bottom: -48pt; left: 0; right: 0; text-align: center; font-size: 7pt; line-height: 1.35; }
    </style>
</head>
<body>
    <img class="logo" src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('images/metro-mobilia-logo.png'))) }}" alt="Metro Mobilia Corporation">
    <table class="details">
        <tr><td class="label">TO</td><td class="colon">:</td><td>{{ $employee->full_name }}</td></tr>
        <tr><td></td><td></td><td>{{ implode(', ', $employee->positions()) }}</td></tr>
        <tr><td class="label">FROM</td><td class="colon">:</td><td>Human Resource Department</td></tr>
        <tr><td class="label">DATE</td><td class="colon">:</td><td>{{ $generatedOn->format('F d, Y') }}</td></tr>
        <tr><td class="label">SUBJECT</td><td class="colon">:</td><td>NTE – {{ $findingLabel }}</td></tr>
        <tr><td class="label">REFERENCE NO.</td><td class="colon">:</td><td>{{ $referenceNumber }}</td></tr>
    </table>
    <div class="rule"></div>

    @if ($findingType === 'tardiness')
        <p>This notice is issued to formally address your recent instances of tardiness, which are allegedly in violation of the company’s Attendance and Punctuality Policy.</p>
        <p>Based on our records, you have incurred tardiness on the following dates:</p>
    @else
        <p>This notice is issued to formally address your recent instances of {{ strtolower($findingLabel) }}, which are allegedly in violation of the company’s Attendance and Punctuality Policy.</p>
        <p>Based on our records, you have incurred {{ strtolower($findingLabel) }} on the following dates:</p>
    @endif

    <table class="incidents">
        <thead><tr><td>Date</td><td>{{ $findingType === 'undertime' ? 'Time out' : 'Time in' }}</td></tr></thead>
        <tbody>
            @foreach ($findings as $finding)
                <tr>
                    <td>{{ \Carbon\CarbonImmutable::parse($finding['date'])->format('F d, Y') }}</td>
                    <td>
                        @if ($findingType === 'undertime' && $finding['time_out'])
                            {{ \Carbon\CarbonImmutable::parse($finding['time_out'])->format('g:i A') }}
                        @elseif ($finding['time_in'])
                            {{ \Carbon\CarbonImmutable::parse($finding['time_in'])->format('g:i A') }}
                        @else
                            No punch
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($findingType === 'tardiness')
        <p>Punctuality is important for a productive work environment, and team members are expected to arrive on time. While occasional issues are understandable, repeated lateness can disrupt operations and impact performance.</p>
    @else
        <p>Regular attendance is important for a productive work environment, and team members are expected to follow their assigned schedules. While occasional issues are understandable, repeated attendance concerns can disrupt operations and impact performance.</p>
    @endif
    <p>You are hereby required to submit your written explanation regarding these incidents within {{ $responseDays === 5 ? 'five (5)' : $responseDays }} calendar days from receipt of this notice. Failure to submit your explanation within the specified period may be construed as a waiver of your right to present your side in any subsequent investigation. In such a case, the company shall proceed with appropriate disciplinary actions based on the available information.</p>
    <p>Your cooperation and commitment to maintaining professional standards are greatly appreciated.</p>
    <p>Thank you for your attention to this matter.</p>

    <table class="signatures">
        <tr><td><strong>Documented by:</strong></td><td><strong>Noted by:</strong></td></tr>
        <tr class="signature-names">
            <td><strong>Lhei Marie Ariola</strong><br>Human Resources Assistant</td>
            <td><strong>Leonardo N. Gabalfin Jr.</strong><br>Human Resources - OIC</td>
        </tr>
    </table>
    <p class="acknowledgement"><strong>Received and acknowledged by:</strong> Signature over printed name / Date</p>

    <div class="footer">15th Floor, Asian Star Building, Asean Drive corner Singapura Lane, Filinvest City, Alabang, Muntinlupa City<br>Tel. No. 821 7261 to 63</div>
</body>
</html>
