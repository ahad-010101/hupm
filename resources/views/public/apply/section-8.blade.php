{{-- Step 4 — Section 8 and supporting documents.  [WP-58]

     Every voucher field is on the page all the time — there is no JavaScript
     to reveal them (D-05) — and the copy says plainly to skip them on "No". --}}
@extends('public.apply.frame')

@section('step')
    <form method="POST" action="{{ route('public.apply.section-8.save') }}" enctype="multipart/form-data" class="mt-6" novalidate>
        @csrf

        <x-apply.radios name="section8_status" legend="Do you have a Section 8 Housing Choice Voucher?" :options="$statuses"
                        required :value="old('section8_status', $saved['section8_status'] ?? '')" />

        <div class="mt-6 rounded-lg border border-gray-200 p-4">
            <h2 class="text-xl font-semibold">Your voucher</h2>
            <p class="mt-1 text-gray-700">If you answered No, skip this section.</p>

            <x-apply.input name="housing_authority" label="Housing authority" maxlength="150"
                           hint="For example, Atlanta Housing or DeKalb County Housing Authority."
                           :value="old('housing_authority', $saved['housing_authority'] ?? '')" />

            <div class="grid gap-x-4 sm:grid-cols-2">
                <x-apply.input name="caseworker_name" label="Caseworker name" maxlength="150"
                               :value="old('caseworker_name', $saved['caseworker_name'] ?? '')" />
                <x-apply.input name="caseworker_phone" label="Caseworker telephone" type="tel" inputmode="tel" maxlength="40"
                               :value="old('caseworker_phone', $saved['caseworker_phone'] ?? '')" />
            </div>

            <x-apply.input name="caseworker_email" label="Caseworker email" type="email" inputmode="email" maxlength="190"
                           :value="old('caseworker_email', $saved['caseworker_email'] ?? '')" />

            <div class="grid gap-x-4 sm:grid-cols-3">
                <x-apply.input name="voucher_bedrooms" label="Voucher bedroom size" type="number" inputmode="numeric"
                               :value="old('voucher_bedrooms', $saved['voucher_bedrooms'] ?? '')" />
                <x-apply.input name="voucher_expires" label="Voucher expires" type="date"
                               :value="old('voucher_expires', $saved['voucher_expires'] ?? '')" />
                <x-apply.input name="tenant_portion" label="Your portion of the rent, if known" prefix="$" inputmode="decimal"
                               :value="old('tenant_portion', $saved['tenant_portion'] ?? '')" />
            </div>

            <x-apply.file name="voucher" kind="voucher" label="Voucher document" :documents="$documents"
                          hint="Optional. A photo or scan of your voucher or your housing authority letter." />
        </div>

        <x-apply.file name="other" kind="other" label="Other supporting documents" :documents="$documents" multiple
                      hint="Optional. Anything else that supports your application, such as a reference letter. Up to 3 files." />

        @include('public.apply.actions', ['back' => 'public.apply.rental-history'])
    </form>
@endsection
