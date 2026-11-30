{{-- Step 1 — personal information, the home and the SSN.  [WP-58]
     Documents, including the ID and SSN card, are step 5 (AC-APP-15). --}}
@extends('public.apply.frame')

@php
    $isOther = $storedProperty && str_starts_with($storedProperty, 'Other: ');
    $propertyValue = old('property_choice', $isOther ? 'other' : $storedProperty);
    $otherValue = old('property_other', $isOther ? substr($storedProperty, 7) : '');

    $propertyOptions = collect($properties)->mapWithKeys(fn ($p) => [$p => $p])->all()
        + ['other' => 'Another home, or I am not sure yet'];
@endphp

@section('step')
    <form method="POST" action="{{ route('public.apply.personal.save') }}" class="mt-6">
        @csrf

        <h2 class="text-xl font-semibold">The home you are applying for</h2>

        <x-apply.select name="property_choice" label="Which home are you applying for?" :options="$propertyOptions"
                        :value="$propertyValue" required />

        <x-apply.input name="property_other" label="If another home, which one?"
                       hint="Leave blank if you chose a home above."
                       :value="$otherValue" maxlength="200" />

        <x-apply.input name="desired_move_in" label="When would you like to move in?" type="date" required
                       :min="now('America/New_York')->toDateString()"
                       :value="old('desired_move_in', $draft->desired_move_in?->toDateString())" />

        <h2 class="mt-8 text-xl font-semibold">About you</h2>
        <p class="mt-1 text-gray-700">Your full legal name, as it appears on your ID.</p>

        <div class="grid gap-x-4 sm:grid-cols-3">
            <x-apply.input name="first_name" label="First name" required autocomplete="given-name" maxlength="100"
                           :value="old('first_name', $saved['first_name'] ?? '')" />
            <x-apply.input name="middle_name" label="Middle name" autocomplete="additional-name" maxlength="100"
                           :value="old('middle_name', $saved['middle_name'] ?? '')" />
            <x-apply.input name="last_name" label="Last name" required autocomplete="family-name" maxlength="100"
                           :value="old('last_name', $saved['last_name'] ?? '')" />
        </div>

        <div class="grid gap-x-4 sm:grid-cols-2">
            {{-- Refilled like every other field: the session is encrypted (D-32). --}}
            <x-apply.input name="date_of_birth" label="Date of birth" type="date" required autocomplete="bday"
                           min="1900-01-02" :max="now('America/New_York')->subDay()->toDateString()"
                           :value="old('date_of_birth', $saved['date_of_birth'] ?? '')" />
            <x-apply.input name="phone" label="Mobile or telephone number" type="tel" required autocomplete="tel"
                           inputmode="tel" maxlength="40" :value="old('phone', $draft->phone)" />
        </div>

        <x-apply.input name="email" label="Email address" type="email" required autocomplete="email"
                       inputmode="email" maxlength="190"
                       hint="We will send your application reference here."
                       :value="old('email', $draft->email)" />

        <h2 class="mt-8 text-xl font-semibold">Where you live now</h2>

        <x-apply.input name="street" label="Street address" required autocomplete="address-line1" maxlength="200"
                       :value="old('street', $saved['street'] ?? '')" />
        <x-apply.input name="unit" label="Apartment or unit (if any)" autocomplete="address-line2" maxlength="50"
                       :value="old('unit', $saved['unit'] ?? '')" />

        <div class="grid gap-x-4 sm:grid-cols-3">
            <x-apply.input name="city" label="City" required autocomplete="address-level2" maxlength="100"
                           :value="old('city', $saved['city'] ?? '')" />
            <x-apply.input name="state" label="State" required autocomplete="address-level1" maxlength="40"
                           :value="old('state', $saved['state'] ?? 'GA')" />
            <x-apply.input name="postal_code" label="ZIP code" required autocomplete="postal-code" inputmode="numeric"
                           maxlength="10" pattern="\d{5}(-\d{4})?" title="A 5-digit ZIP code, such as 30032"
                           :value="old('postal_code', $saved['postal_code'] ?? '')" />
        </div>

        <h2 class="mt-8 text-xl font-semibold">Who will live with you</h2>

        <x-apply.textarea name="adult_occupants" label="Other adults who will live in the home"
                          hint="The name of each other person aged 18 or over, and how they are related to you — one per line. Leave blank if none."
                          maxlength="1000" :value="old('adult_occupants', $saved['adult_occupants'] ?? '')" />

        <x-apply.input name="minor_count" label="How many children under 18 will live in the home?" type="number"
                       required inputmode="numeric" min="0" max="20" :value="old('minor_count', $saved['minor_count'] ?? '0')" />

        <x-apply.textarea name="pets" label="Pets"
                          hint="Type, breed and number of each. Leave blank if none."
                          rows="2" maxlength="500" :value="old('pets', $saved['pets'] ?? '')" />

        <h2 class="mt-8 text-xl font-semibold">Identity</h2>

        @if ($hasSsn)
            <x-apply.input name="ssn" label="Social Security number" inputmode="numeric" autocomplete="off" maxlength="11"
                           pattern="\d{3}-?\d{2}-?\d{4}" title="9 digits, such as 123-45-6789"
                           :value="old('ssn', '')"
                           hint="We already have the number ending {{ $maskedSsn }}. Leave this blank to keep it, or enter it again to correct it." />
        @else
            <x-apply.input name="ssn" label="Social Security number" required inputmode="numeric" autocomplete="off"
                           maxlength="11" pattern="\d{3}-?\d{2}-?\d{4}" title="9 digits, such as 123-45-6789"
                           :value="old('ssn', '')"
                           hint="9 digits, such as 123-45-6789. It is stored encrypted and only office staff reviewing your application can see it." />
        @endif

        <p class="mt-6 text-gray-700">You will upload your ID, Social Security card and other documents together on step 5.</p>

        @include('public.apply.actions', ['back' => 'public.apply.start'])
    </form>
@endsection
