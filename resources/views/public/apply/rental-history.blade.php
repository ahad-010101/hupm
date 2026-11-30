{{-- Step 3 — rental history.  [WP-58] --}}
@extends('public.apply.frame')

@section('step')
    <form method="POST" action="{{ route('public.apply.rental-history.save') }}" class="mt-6">
        @csrf

        <h2 class="text-xl font-semibold">Your current home</h2>

        <x-apply.radios name="current_arrangement" legend="Which describes where you live now?" :options="$arrangements"
                        required :value="old('current_arrangement', $saved['current_arrangement'] ?? '')" />

        <p class="mt-4 text-gray-700">If you rent your current home, tell us about your landlord.</p>

        <div class="grid gap-x-4 sm:grid-cols-2">
            <x-apply.input name="current_landlord_name" label="Landlord or property manager" maxlength="150"
                           :value="old('current_landlord_name', $saved['current_landlord_name'] ?? '')" />
            <x-apply.input name="current_landlord_phone" label="Landlord telephone" type="tel" inputmode="tel" maxlength="40"
                           :value="old('current_landlord_phone', $saved['current_landlord_phone'] ?? '')" />
            <x-apply.input name="current_since" label="Living there since" type="date"
                           :value="old('current_since', $saved['current_since'] ?? '')" />
            <x-apply.input name="current_rent" label="Monthly rent" prefix="$" pattern="\d+(\.\d{1,2})?" title="An amount in dollars and cents, such as 1250.00" inputmode="decimal"
                           :value="old('current_rent', $saved['current_rent'] ?? '')" />
        </div>

        <x-apply.textarea name="reason_for_moving" label="Why are you moving?" required rows="2" maxlength="500"
                          :value="old('reason_for_moving', $saved['reason_for_moving'] ?? '')" />

        <h2 class="mt-8 text-xl font-semibold">Your previous rented home</h2>
        <p class="mt-1 text-gray-700">If you rented before your current home, tell us about that landlord. Otherwise leave this blank.</p>

        <div class="grid gap-x-4 sm:grid-cols-2">
            <x-apply.input name="previous_landlord_name" label="Landlord or property manager" maxlength="150"
                           :value="old('previous_landlord_name', $saved['previous_landlord_name'] ?? '')" />
            <x-apply.input name="previous_landlord_phone" label="Landlord telephone" type="tel" inputmode="tel" maxlength="40"
                           :value="old('previous_landlord_phone', $saved['previous_landlord_phone'] ?? '')" />
        </div>

        <x-apply.input name="previous_address" label="Address of that home" maxlength="250"
                       :value="old('previous_address', $saved['previous_address'] ?? '')" />

        <div class="grid gap-x-4 sm:grid-cols-3">
            <x-apply.input name="previous_from" label="Moved in" type="date"
                           :value="old('previous_from', $saved['previous_from'] ?? '')" />
            <x-apply.input name="previous_to" label="Moved out" type="date"
                           :value="old('previous_to', $saved['previous_to'] ?? '')" />
            <x-apply.input name="previous_rent" label="Monthly rent" prefix="$" pattern="\d+(\.\d{1,2})?" title="An amount in dollars and cents, such as 1250.00" inputmode="decimal"
                           :value="old('previous_rent', $saved['previous_rent'] ?? '')" />
        </div>

        <x-apply.textarea name="previous_reason_for_leaving" label="Why did you leave?" rows="2" maxlength="500"
                          :value="old('previous_reason_for_leaving', $saved['previous_reason_for_leaving'] ?? '')" />

        <h2 class="mt-8 text-xl font-semibold">Payment history</h2>

        <x-apply.textarea name="payment_history" label="Is there anything about your rent payment history you would like us to know?"
                          hint="Optional. For example, a period of late payments and what happened."
                          maxlength="1000" :value="old('payment_history', $saved['payment_history'] ?? '')" />

        @include('public.apply.actions', ['back' => 'public.apply.employment'])
    </form>
@endsection
