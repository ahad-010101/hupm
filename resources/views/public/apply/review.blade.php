{{-- Step 6 — review, certify and sign.  [WP-58]

     A read-back of every answer, each section with a link to change it, then
     the certification in full — the exact versioned text whose hash is stored
     with the signature (ApplicationCertification). The SSN is shown masked:
     this page is the applicant's own, but it may be open on a shared computer. --}}
@extends('public.apply.frame')

@php
    $p = $answers['personal'] ?? [];
    $e = $answers['employment'] ?? [];
    $r = $answers['rental-history'] ?? [];
    $s = $answers['section-8'] ?? [];
    $money = fn ($v) => ($v === null || $v === '') ? '—' : '$'.$v;
    $date = fn ($v) => $v ? \Carbon\CarbonImmutable::parse($v)->format('j F Y') : '—';
    $text = fn ($v) => ($v === null || $v === '') ? '—' : $v;
@endphp

@section('step')
    @php
        $sections = [
            ['personal', 'Personal information', [
                'Applying for' => $application->property_choice,
                'Move-in date' => $date($application->desired_move_in?->toDateString()),
                'Full legal name' => $application->applicant_name,
                'Date of birth' => $date($p['date_of_birth'] ?? null),
                'Telephone' => $application->phone,
                'Email' => $application->email,
                'Current address' => trim(implode(', ', array_filter([
                    $p['street'] ?? null, $p['unit'] ?? null, $p['city'] ?? null,
                    trim(($p['state'] ?? '').' '.($p['postal_code'] ?? '')),
                ]))),
                'Other adults' => $text($p['adult_occupants'] ?? null),
                'Children under 18' => (string) ($p['minor_count'] ?? 0),
                'Pets' => $text($p['pets'] ?? null),
                'Social Security number' => $application->maskedSsn(),
            ]],
            ['employment', 'Employment & income', [
                'Status' => $statusLabels['employment'][$e['employment_status'] ?? ''] ?? '—',
                'Employer' => $text($e['employer'] ?? null),
                'Job title' => $text($e['job_title'] ?? null),
                'Working there since' => $date($e['employed_since'] ?? null),
                'Employer telephone' => $text($e['employer_phone'] ?? null),
                'Employment contact' => $text($e['employer_contact_name'] ?? null),
                'Gross monthly income' => $money($e['monthly_income'] ?? null),
                'Other income' => $text($e['other_income'] ?? null),
                'Other income per month' => $money($e['other_income_amount'] ?? null),
            ]],
            ['rental-history', 'Rental history', [
                'Current home' => $statusLabels['arrangement'][$r['current_arrangement'] ?? ''] ?? '—',
                'Current landlord' => $text($r['current_landlord_name'] ?? null),
                'Landlord telephone' => $text($r['current_landlord_phone'] ?? null),
                'Living there since' => $date($r['current_since'] ?? null),
                'Monthly rent' => $money($r['current_rent'] ?? null),
                'Reason for moving' => $text($r['reason_for_moving'] ?? null),
                'Previous landlord' => $text($r['previous_landlord_name'] ?? null),
                'Previous landlord telephone' => $text($r['previous_landlord_phone'] ?? null),
                'Previous address' => $text($r['previous_address'] ?? null),
                'Previous rent' => $money($r['previous_rent'] ?? null),
                'Payment history' => $text($r['payment_history'] ?? null),
            ]],
            ['section-8', 'Section 8', [
                'Voucher' => $statusLabels['section8'][$s['section8_status'] ?? ''] ?? '—',
                'Housing authority' => $text($s['housing_authority'] ?? null),
                'Caseworker' => $text(trim(($s['caseworker_name'] ?? '').' '.($s['caseworker_phone'] ?? ''))),
                'Voucher bedroom size' => $text(isset($s['voucher_bedrooms']) ? (string) $s['voucher_bedrooms'] : null),
                'Voucher expires' => $date($s['voucher_expires'] ?? null),
                'Your portion of the rent' => $money($s['tenant_portion'] ?? null),
            ]],
        ];
    @endphp

    <p class="mt-6 text-lg text-gray-700">
        Please check your answers. Choose <span class="font-semibold">Change</span> beside any section to correct it.
    </p>

    @foreach ($sections as [$key, $title, $rows])
        <section class="mt-6 rounded-lg border border-gray-200 bg-white" aria-labelledby="rv-{{ $key }}">
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-3">
                <h2 id="rv-{{ $key }}" class="text-lg font-semibold">{{ $title }}</h2>
                <a href="{{ route('public.apply.'.$key) }}"
                   class="inline-flex min-h-touch items-center text-base font-medium underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                    Change<span class="sr-only"> {{ strtolower($title) }}</span>
                </a>
            </div>
            <dl class="divide-y divide-gray-100">
                @foreach ($rows as $label => $value)
                    <div class="grid gap-1 px-4 py-2 sm:grid-cols-3">
                        <dt class="text-sm text-gray-600">{{ $label }}</dt>
                        <dd class="whitespace-pre-line text-base sm:col-span-2">{{ $value === '' ? '—' : $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach

    <section class="mt-6 rounded-lg border border-gray-200 bg-white px-4 py-3" aria-labelledby="rv-docs">
        <div class="flex items-center justify-between gap-3">
            <h2 id="rv-docs" class="text-lg font-semibold">Documents</h2>
            <a href="{{ route('public.apply.documents') }}"
               class="inline-flex min-h-touch items-center text-base font-medium underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                Change<span class="sr-only"> documents</span>
            </a>
        </div>
        <ul class="mt-2 space-y-1">
            @foreach (\App\Models\RentalApplicationDocument::KINDS as $kind => $label)
                @php $count = count($documents[$kind] ?? []); @endphp
                @if ($count || in_array($kind, \App\Domain\Applications\ApplicationService::REQUIRED_DOCUMENTS, true))
                    <li class="text-base">
                        @if ($count)
                            <span aria-hidden="true">✓</span> {{ $label }} — {{ $count }} {{ \Illuminate\Support\Str::plural('file', $count) }}
                        @else
                            <span aria-hidden="true">✗</span>
                            <span class="font-semibold text-overdue-fg">{{ $label }} — missing</span>
                        @endif
                    </li>
                @endif
            @endforeach
        </ul>
    </section>

    <form method="POST" action="{{ route('public.apply.submit') }}" class="mt-8">
        @csrf

        <h2 class="text-xl font-semibold">How did you hear about us?</h2>

        <x-apply.select name="referral_source" label="How did you hear about us?" :options="$referralSources" required
                        :value="old('referral_source', $application->referral_source)" />

        <x-apply.input name="referral_name" label="Did somebody refer you? If so, who?" maxlength="150"
                       hint="Optional. Their name, so we can thank them. If they are one of our affiliates, they may be told whether your application is in progress, approved or not going ahead, never your answers or documents."
                       :value="old('referral_name', $answers['review']['referral_name'] ?? '')" />

        <h2 class="mt-8 text-xl font-semibold">Certify and sign</h2>

        <div class="mt-3 max-h-80 overflow-y-auto whitespace-pre-line rounded-lg border border-gray-300 bg-gray-50 p-4 text-base text-gray-800"
             tabindex="0" aria-label="Applicant certification">{{ $certification }}</div>

        @foreach ([
            'certify_accurate' => 'I certify that the information in this application is true and complete.',
            'consent_contact' => 'I give permission for the office to contact the employers, landlords, references and caseworker I have named.',
            'consent_esign' => 'I agree to sign this application electronically.',
        ] as $field => $label)
            <div class="mt-4">
                <label class="flex min-h-touch items-start gap-3">
                    <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field)) required
                           class="mt-1 h-5 w-5 rounded border-gray-300 text-brand-600 focus:ring-brand-600">
                    <span class="text-base">{{ $label }}</span>
                </label>
                @error($field)
                    <p class="mt-1 text-base font-medium text-overdue-fg">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        <x-apply.input name="typed_signature" label="Type your full legal name to sign" required autocomplete="off"
                       maxlength="200" hint="Exactly as on step 1: {{ $application->applicant_name }}"
                       :value="old('typed_signature', '')" />

        <p class="mt-3 text-base text-gray-700">
            Date: <span class="font-semibold">{{ now()->timezone(app(\App\Support\BusinessCalendar::class)->timezone())->format('j F Y') }}</span>
        </p>

        @include('public.apply.actions', ['back' => 'public.apply.documents', 'label' => 'Sign and submit application'])
    </form>
@endsection
