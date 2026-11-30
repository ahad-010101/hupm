{{--
    A submitted rental application, for the office's files.  [WP-58, AC-APP-17]

    Laid out like the admin page, section for section. The Social Security
    number is masked: this file leaves the system, and the full number stays
    behind the audited Reveal button (ApplicationPacket explains).

    Plain HTML and inline styles: dompdf supports a narrow slice of CSS.
--}}
@php
    $text = fn ($v) => ($v === null || $v === '') ? '—' : $v;
    $date = fn ($v) => $v ? \Carbon\CarbonImmutable::parse($v)->format('j F Y') : '—';
    $stamp = fn ($v) => $v ? \Carbon\CarbonImmutable::parse($v)->timezone($timezone)->format('j F Y, g:ia') : '—';
    // Stored as exact decimal strings (I-10); formatted through Money, never a float.
    $money = fn ($v) => ($v === null || $v === '') ? '—' : \App\Support\Money::fromString((string) $v)->format();

    $p = $personal;
    $e = $employment;
    $r = $rental;
    $s = $section8;

    $address = trim(implode(', ', array_filter([
        $p['street'] ?? null, $p['unit'] ?? null, $p['city'] ?? null,
        trim(($p['state'] ?? '').' '.($p['postal_code'] ?? '')),
    ])));

    $sections = [
        'Personal information' => [
            'Full legal name' => $application->applicant_name,
            'Date of birth' => $date($p['date_of_birth'] ?? null),
            'Telephone' => $text($application->phone),
            'Email' => $text($application->email),
            'Current address' => $text($address),
            'Other adults' => $text($p['adult_occupants'] ?? null),
            'Children under 18' => (string) ($p['minor_count'] ?? 0),
            'Pets' => $text($p['pets'] ?? null),
            'Social Security number' => $ssnMasked.'  (masked — use Reveal in the admin console for the full number)',
        ],
        'Employment & income' => [
            'Status' => $labels['employment'][$e['employment_status'] ?? ''] ?? '—',
            'Employer' => $text($e['employer'] ?? null),
            'Job title' => $text($e['job_title'] ?? null),
            'Working there since' => $date($e['employed_since'] ?? null),
            'Employer telephone' => $text($e['employer_phone'] ?? null),
            'Employment contact' => $text($e['employer_contact_name'] ?? null),
            'Gross monthly income' => $money($e['monthly_income'] ?? null),
            'Other income' => $text($e['other_income'] ?? null),
            'Other income per month' => $money($e['other_income_amount'] ?? null),
        ],
        'Rental history' => [
            'Current home' => $labels['arrangement'][$r['current_arrangement'] ?? ''] ?? '—',
            'Current landlord' => $text($r['current_landlord_name'] ?? null),
            'Landlord telephone' => $text($r['current_landlord_phone'] ?? null),
            'Living there since' => $date($r['current_since'] ?? null),
            'Monthly rent' => $money($r['current_rent'] ?? null),
            'Reason for moving' => $text($r['reason_for_moving'] ?? null),
            'Previous landlord' => $text($r['previous_landlord_name'] ?? null),
            'Previous landlord telephone' => $text($r['previous_landlord_phone'] ?? null),
            'Previous address' => $text($r['previous_address'] ?? null),
            'Dates' => empty($r['previous_from']) && empty($r['previous_to'])
                ? '—'
                : $date($r['previous_from'] ?? null).' – '.$date($r['previous_to'] ?? null),
            'Previous rent' => $money($r['previous_rent'] ?? null),
            'Reason for leaving' => $text($r['previous_reason_for_leaving'] ?? null),
            'Payment history' => $text($r['payment_history'] ?? null),
        ],
        'Section 8' => [
            'Voucher' => $labels['section8'][$s['section8_status'] ?? ''] ?? '—',
            'Housing authority' => $text($s['housing_authority'] ?? null),
            'Caseworker' => $text(implode(' · ', array_filter([
                $s['caseworker_name'] ?? null, $s['caseworker_phone'] ?? null, $s['caseworker_email'] ?? null,
            ]))),
            'Voucher bedroom size' => $text(isset($s['voucher_bedrooms']) ? (string) $s['voucher_bedrooms'] : null),
            'Voucher expires' => $date($s['voucher_expires'] ?? null),
            'Tenant portion' => $money($s['tenant_portion'] ?? null),
        ],
        'Referral' => [
            'Heard about us' => $text($referralSource),
            'Referred by' => $text($referralName),
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Rental application {{ $application->reference }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1f2937; line-height: 1.45; }
        h1 { font-size: 17px; margin: 0 0 2px; }
        h2 { font-size: 12px; margin: 14px 0 4px; border-bottom: 1px solid #9ca3af; padding-bottom: 2px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 4px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        td.label { width: 34%; color: #4b5563; }
        .pre { white-space: pre-line; }
        .box { margin-top: 6px; border: 1px solid #9ca3af; padding: 8px; }
    </style>
</head>
<body>
    <h1>Rental application {{ $application->reference }}</h1>
    <div class="muted">{{ $company }}</div>
    <div class="muted">
        Applying for {{ $text($application->property_choice) }} · move-in {{ $date($application->desired_move_in?->toDateString()) }}
    </div>
    <div class="muted">
        Submitted {{ $stamp($application->submitted_at) }} ·
        Status: {{ ucfirst(str_replace('_', ' ', $application->status)) }}
    </div>

    @if ($application->decision_reason)
        <div class="box">
            <strong>Reason recorded:</strong> {{ $application->decision_reason }}
            @if ($application->reviewer)
                <span class="muted">— {{ $application->reviewer->name }}, {{ $stamp($application->decided_at) }}</span>
            @endif
        </div>
    @endif

    @foreach ($sections as $title => $rows)
        <h2>{{ $title }}</h2>
        <table>
            @foreach ($rows as $label => $value)
                <tr>
                    <td class="label">{{ $label }}</td>
                    <td class="pre">{{ $value === '' ? '—' : $value }}</td>
                </tr>
            @endforeach
        </table>
    @endforeach

    <h2>Documents in this download</h2>
    <table>
        @forelse ($documentNames as $file => $description)
            <tr>
                <td class="label">{{ $file }}</td>
                <td>{{ $description }}</td>
            </tr>
        @empty
            <tr><td colspan="2">No documents.</td></tr>
        @endforelse
    </table>

    <h2>Certification and signature</h2>
    @if ($certificationText)
        <div class="box pre">{{ $certificationText }}</div>
    @endif
    <table>
        <tr><td class="label">Signed as</td><td>{{ $text($application->typed_signature) }}</td></tr>
        <tr><td class="label">Signed on</td><td>{{ $stamp($application->submitted_at) }}</td></tr>
        <tr><td class="label">Signed from</td><td>{{ $text($application->signed_ip) }}</td></tr>
        <tr>
            <td class="label">Certification</td>
            <td>
                Version {{ $text($application->certification_version) }} —
                {{ $certificationIntact ? 'wording verified unchanged' : 'the stored wording does not match; do not rely on this signature without checking' }}
            </td>
        </tr>
    </table>

    <p class="muted" style="margin-top: 14px;">
        Downloaded {{ $generatedAt->format('j F Y, g:ia') }}. Confidential — contains personal information
        about an applicant. Keep it secure and delete copies you no longer need.
    </p>
</body>
</html>
