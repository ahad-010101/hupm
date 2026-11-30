{{-- Application received.  [WP-58]
     Reached once, straight after submitting — the reference is flashed, not
     looked up, so this page reads nothing and reveals nothing to a later
     visitor on the same device. --}}
@extends('public.layout')

@section('title', 'Application received — '.$company['name'])

@section('content')
    <div class="mx-auto max-w-3xl">
        <div role="status" class="rounded-lg border-2 border-brand-600 bg-brand-50 p-6">
            <h1 class="text-3xl font-semibold">Thank you — your application has been received</h1>
            <p class="mt-3 text-lg text-gray-800">
                Your reference is <span class="font-bold">{{ $reference }}</span>. Please quote it if you contact us.
            </p>
        </div>

        <h2 class="mt-8 text-2xl font-semibold">What happens next</h2>
        <ol class="mt-3 list-decimal space-y-2 pl-6 text-lg text-gray-800">
            <li>We have emailed you a copy of your reference number.</li>
            <li>A member of the office reviews your application and may contact your employer, landlords and references.</li>
            <li>We will contact you about the outcome.</li>
        </ol>
        <p class="mt-4 text-gray-700">
            Submitting an application does not guarantee approval or that a home is available.
        </p>

        @if ($company['phone'])
            <p class="mt-6 text-lg">
                Questions? Telephone
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $company['phone']) }}" class="font-semibold underline">{{ $company['phone'] }}</a>.
            </p>
        @endif

        <p class="mt-6">
            <a href="{{ route('public.home') }}" class="font-semibold underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                Back to the home page
            </a>
        </p>
    </div>
@endsection
