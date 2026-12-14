{{--
    Rental application — start.  [WP-58, reverses NG-7, D-05]

    Says what the form will ask for before anybody begins, so nobody reaches
    step 3 and discovers they need a pay stub they do not have to hand.

    While `applications.enabled` is off — which it is until the privacy notice
    is published — this page says so and offers the telephone. No form.
--}}
@extends('public.layout')

@section('title', 'Apply to rent — '.$company['name'])
@section('meta_description', 'Apply online to rent a home from '.$company['name'].'.')

@section('content')
    <div class="mx-auto max-w-3xl">
        <h1 class="text-3xl font-semibold">Apply to rent a home</h1>

        {{-- [WP-61] Told up front, before anything is typed: who referred them
             and exactly what that person will be able to see. --}}
        @if ($referrer)
            <div role="status" class="mt-6 rounded-lg border border-gray-300 bg-gray-50 p-4">
                <p class="font-semibold">You were referred by {{ $referrer }}</p>
                <p class="mt-1 text-gray-800">
                    If you apply, {{ $referrer }} will see your name and whether your application is in
                    progress, approved or not going ahead. They will never see your answers, your documents
                    or the reason for a decision.
                </p>
            </div>
        @endif

        @if (session('status'))
            <div role="status" class="mt-6 rounded-lg border-2 border-brand-600 bg-brand-50 p-4">
                <p class="text-gray-800">{{ session('status') }}</p>
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="mt-6 rounded-lg border border-overdue-border bg-overdue-bg p-4">
                <ul class="list-disc space-y-1 pl-5 text-gray-800">
                    @foreach (array_unique($errors->all()) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @unless ($open)
            <div class="mt-6 rounded-lg border border-gray-300 bg-gray-50 p-5">
                <p class="text-lg font-semibold">We are not taking applications online yet</p>
                <p class="mt-2 text-gray-700">
                    To ask about a home or apply, please
                    @if ($company['phone'])
                        telephone the office on
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $company['phone']) }}" class="font-semibold underline">{{ $company['phone'] }}</a>
                        or
                    @endif
                    <a href="{{ route('public.contact') }}" class="font-semibold underline">send us a message</a>.
                </p>
            </div>
        @else
            <p class="mt-3 text-lg text-gray-700">
                It takes about 15 minutes. Your answers are saved as you go, so you can stop and come back
                on the same device within a week.
            </p>

            @if ($draft)
                <div class="mt-6 rounded-lg border-2 border-brand-600 bg-white p-5">
                    <p class="text-lg font-semibold">You have an application in progress</p>
                    <p class="mt-1 text-gray-700">
                        {{ $draft->completed_steps }} of {{ count(\App\Models\RentalApplication::STEPS) }} steps finished.
                    </p>
                    <a href="{{ route($continueRoute) }}"
                       class="mt-4 inline-flex min-h-touch items-center rounded-md bg-brand-600 px-6 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Continue
                    </a>
                </div>
            @endif

            <h2 class="mt-8 text-2xl font-semibold">What you will need</h2>
            <ul class="mt-3 list-disc space-y-2 pl-6 text-lg text-gray-800">
                <li>A photo of a government-issued photo ID, such as a driver's licence or state ID</li>
                <li>Your Social Security number, and a photo of your Social Security card</li>
                <li>Proof of income — recent pay stubs, a benefits letter, or a letter from your employer</li>
                <li>Contact details for your employer and your current and previous landlords</li>
                <li>If you have a Housing Choice Voucher: your housing authority, caseworker and voucher details</li>
            </ul>
            <p class="mt-3 text-gray-700">
                Photos from a phone are fine. Files can be PDF, JPG or PNG, up to 10 MB each.
            </p>

            <h2 class="mt-8 text-2xl font-semibold">How we look after your information</h2>
            <p class="mt-3 text-gray-700">
                Your Social Security number, the documents you upload and your answers are stored encrypted,
                and only office staff reviewing applications can see them. Every time somebody views your
                Social Security number or a document, it is recorded. Read our
                <a href="{{ route('public.privacy') }}" class="font-semibold underline">privacy notice</a>.
            </p>

            <form method="POST" action="{{ route('public.apply.begin') }}" class="mt-8">
                @csrf

                <div aria-hidden="true" class="absolute left-[-9999px] top-auto h-px w-px overflow-hidden">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off" value="">
                </div>
                <input type="hidden" name="started_at" value="{{ $startedAt }}">

                <button type="submit"
                        class="inline-flex min-h-touch items-center rounded-md {{ $draft ? 'border border-gray-300 bg-white text-gray-800 hover:bg-gray-50' : 'bg-brand-600 text-white hover:bg-brand-700' }} px-6 text-base font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                    {{ $draft ? 'Start a new application instead' : 'Start application' }}
                </button>
            </form>
        @endunless
    </div>
@endsection
