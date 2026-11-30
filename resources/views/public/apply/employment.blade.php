{{-- Step 2 — employment and income.  [WP-58] --}}
@extends('public.apply.frame')

@section('step')
    <form method="POST" action="{{ route('public.apply.employment.save') }}" enctype="multipart/form-data" class="mt-6" novalidate>
        @csrf

        <x-apply.radios name="employment_status" legend="Which describes you best?" :options="$statuses" required
                        :value="old('employment_status', $saved['employment_status'] ?? '')" />

        <h2 class="mt-8 text-xl font-semibold">Your employer</h2>
        <p class="mt-1 text-gray-700">Fill this in if you work or are self-employed. Otherwise, skip to income.</p>

        <div class="grid gap-x-4 sm:grid-cols-2">
            <x-apply.input name="employer" label="Employer or business name" maxlength="150"
                           :value="old('employer', $saved['employer'] ?? '')" />
            <x-apply.input name="job_title" label="Job title" maxlength="150" autocomplete="organization-title"
                           :value="old('job_title', $saved['job_title'] ?? '')" />
            <x-apply.input name="employed_since" label="Working there since" type="date"
                           :value="old('employed_since', $saved['employed_since'] ?? '')" />
            <x-apply.input name="employer_phone" label="Employer telephone" type="tel" inputmode="tel" maxlength="40"
                           :value="old('employer_phone', $saved['employer_phone'] ?? '')" />
        </div>

        <x-apply.input name="employer_contact_name" label="Who can confirm your employment?"
                       hint="A manager or HR contact. Optional." maxlength="150"
                       :value="old('employer_contact_name', $saved['employer_contact_name'] ?? '')" />

        <h2 class="mt-8 text-xl font-semibold">Income</h2>

        <x-apply.input name="monthly_income" label="Gross monthly income from work" prefix="$" required
                       inputmode="decimal" hint="Before tax. Enter 0 if you have none."
                       :value="old('monthly_income', $saved['monthly_income'] ?? '')" />

        <x-apply.textarea name="other_income" label="Other lawful income"
                          hint="For example child support, SSI or SSDI, a pension, or unemployment benefits. Leave blank if none."
                          rows="2" maxlength="500" :value="old('other_income', $saved['other_income'] ?? '')" />

        <x-apply.input name="other_income_amount" label="Other income per month" prefix="$" inputmode="decimal"
                       :value="old('other_income_amount', $saved['other_income_amount'] ?? '')" />

        <x-apply.file name="income" kind="income" label="Proof of income" :documents="$documents" multiple required
                      hint="Your two most recent pay stubs, a benefits award letter, or a letter from your employer. You can choose several files." />

        @include('public.apply.actions', ['back' => 'public.apply.personal'])
    </form>
@endsection
