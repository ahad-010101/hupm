{{--
    Become an affiliate.  [WP-60, WP-63, D-37, D-38]

    Plain server-side form, no JavaScript (D-05), with the contact form's two
    bot traps. A sign-up is a pending record and nothing more: the office
    reviews it, confirms the commission, and only then is a login created.
--}}
@extends('public.layout')

@section('title', 'Affiliate Program — '.$company['name'])
@section('meta_description', 'Refer renters to '.$company['name'].' and earn a commission when they lease.')

@section('content')
    <h1 class="text-3xl font-semibold">Affiliate program</h1>

    <p class="mt-4 max-w-prose text-lg text-gray-700">
        Know people looking for a home to rent? Refer them to {{ $company['name'] }}. When someone you
        referred is approved and signs a lease, you earn {{ $commission }}.
    </p>

    @if (session('status'))
        <div role="status" class="mt-6 rounded-lg border-2 border-brand-600 bg-brand-50 p-4">
            <p class="font-semibold text-brand-700">Sign-up received</p>
            <p class="mt-1 text-gray-800">{{ session('status') }}</p>
        </div>
    @endif

    <div class="mt-6 grid gap-8 lg:grid-cols-2">
        <div>
            <h2 class="text-2xl font-semibold">How it works</h2>

            <ol class="mt-4 list-decimal space-y-3 pl-5 text-gray-700">
                <li><strong>Sign up</strong> with the form on this page.</li>
                <li><strong>We review your sign-up.</strong> If you are approved, the office confirms
                    your commission per referral and emails you a link to set your password.</li>
                <li><strong>Refer renters.</strong> Share your personal application link, or add the
                    people you refer in your dashboard.</li>
                <li><strong>Earn.</strong> When someone you referred is approved and signs a lease, the
                    commission appears in your dashboard. Once the office confirms it, you can ask for
                    it to be paid out.</li>
            </ol>

            <p class="mt-4 text-gray-700">
                You will see whether each person you refer has applied, been approved or signed a lease.
                You will never see their application answers, documents or account.
            </p>
        </div>

        <div>
            <h2 class="text-2xl font-semibold">Sign up</h2>

            @if (! $open)
                <div role="status" class="mt-4 rounded-lg border border-gray-300 bg-gray-50 p-4">
                    <p class="font-semibold">Sign-ups are closed at the moment</p>
                    <p class="mt-1 text-gray-800">
                        Please <a href="{{ route('public.contact') }}" class="font-semibold underline">contact the office</a>
                        if you would like to refer renters to us.
                    </p>
                </div>
            @else
                @if ($errors->any())
                    <div role="alert" class="mt-4 rounded-lg border border-overdue-border bg-overdue-bg p-4">
                        <p class="font-semibold text-overdue-fg">Your sign-up has not been sent yet</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-800">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('public.affiliate-program.store') }}" class="mt-4">
                    @csrf

                    {{-- The honeypot. See contact.blade.php. --}}
                    <div aria-hidden="true" class="absolute left-[-9999px] top-auto h-px w-px overflow-hidden">
                        <label for="website">Website</label>
                        <input type="text" id="website" name="website" tabindex="-1" autocomplete="off" value="">
                    </div>

                    <input type="hidden" name="started_at" value="{{ old('started_at', $startedAt) }}">

                    @php
                        $input = 'block min-h-touch w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600';
                    @endphp

                    <div class="space-y-4">
                        <div>
                            <label for="name" class="mb-1 block text-base font-medium">
                                Your name <span aria-hidden="true" class="text-overdue-fg">*</span>
                                <span class="sr-only">(required)</span>
                            </label>
                            <input type="text" id="name" name="name" required maxlength="150" autocomplete="name"
                                   value="{{ old('name') }}" @if ($errors->has('name')) aria-invalid="true" @endif
                                   class="{{ $input }}">
                        </div>

                        <div>
                            <label for="company" class="mb-1 block text-base font-medium">Company <span class="font-normal text-gray-600">(optional)</span></label>
                            <input type="text" id="company" name="company" maxlength="150" autocomplete="organization"
                                   value="{{ old('company') }}" class="{{ $input }}">
                        </div>

                        <div>
                            <label for="email" class="mb-1 block text-base font-medium">
                                Email address <span aria-hidden="true" class="text-overdue-fg">*</span>
                                <span class="sr-only">(required)</span>
                            </label>
                            <input type="email" id="email" name="email" required maxlength="255" autocomplete="email"
                                   value="{{ old('email') }}" @if ($errors->has('email')) aria-invalid="true" @endif
                                   class="{{ $input }}">
                        </div>

                        <div>
                            <label for="phone" class="mb-1 block text-base font-medium">
                                Telephone <span aria-hidden="true" class="text-overdue-fg">*</span>
                                <span class="sr-only">(required)</span>
                            </label>
                            <input type="tel" id="phone" name="phone" required maxlength="30" autocomplete="tel"
                                   value="{{ old('phone') }}" @if ($errors->has('phone')) aria-invalid="true" @endif
                                   class="{{ $input }}">
                        </div>

                        <div>
                            <label for="signup_note" class="mb-1 block text-base font-medium">
                                How would you refer renters to us? <span aria-hidden="true" class="text-overdue-fg">*</span>
                                <span class="sr-only">(required)</span>
                            </label>
                            <p id="signup_note-hint" class="mb-1 text-sm text-gray-600">
                                For example, you work with families looking for housing, or you are a leasing agent.
                            </p>
                            <textarea id="signup_note" name="signup_note" rows="4" required maxlength="1000"
                                      aria-describedby="signup_note-hint"
                                      @if ($errors->has('signup_note')) aria-invalid="true" @endif
                                      class="{{ $input }}">{{ old('signup_note') }}</textarea>
                        </div>
                    </div>

                    <button type="submit"
                            class="mt-4 inline-flex min-h-touch items-center rounded-md bg-brand-600 px-5 py-2 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Send my sign-up
                    </button>
                </form>
            @endif
        </div>
    </div>
@endsection
