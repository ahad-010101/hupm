{{--
    Text message sign-up.  [D-35]

    The web-form opt-in a carrier reviewer looks for: what the messages are,
    how often, what they cost, how to stop and get help, links to the privacy
    policy and terms beside the box, and a box that is never ticked for you.

    Plain server-side form, no JavaScript (D-05), with the contact form's two
    bot traps. The consent sentence comes from SmsConsentService, which stores
    the same words with every sign-up.
--}}
@extends('public.layout')

@section('title', 'Text Message Sign-up — '.$company['name'])
@section('meta_description', 'Sign up for customer care text messages from '.$company['name'].'.')

@section('content')
    <h1 class="text-3xl font-semibold">Text message updates</h1>

    <p class="mt-4 max-w-prose text-lg text-gray-700">
        {{ $company['name'] }} can send you customer care text messages: replies to your questions,
        updates on your maintenance and repair requests, and help with your account.
    </p>

    @if (session('notice'))
        <div role="status" class="mt-6 rounded-lg border border-gray-300 bg-gray-50 p-4">
            <p class="font-semibold">Not signed up</p>
            <p class="mt-1 text-gray-800">{{ session('notice') }}</p>
        </div>
    @endif

    @if (session('status'))
        <div role="status" class="mt-6 rounded-lg border-2 border-brand-600 bg-brand-50 p-4">
            <p class="font-semibold text-brand-700">You are signed up</p>
            <p class="mt-1 text-gray-800">{{ session('status') }}</p>
        </div>
    @endif

    <div class="mt-6 grid gap-8 lg:grid-cols-2">

        <div>
            <h2 class="text-2xl font-semibold">What to expect</h2>

            <dl class="mt-4 space-y-4">
                <div>
                    <dt class="font-semibold">How often</dt>
                    <dd class="mt-1 text-gray-700">Message frequency varies with your account and any open repairs.</dd>
                </div>
                <div>
                    <dt class="font-semibold">Cost</dt>
                    <dd class="mt-1 text-gray-700">
                        We do not charge for texts. Message and data rates from your mobile carrier may apply.
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold">To stop</dt>
                    <dd class="mt-1 text-gray-700">
                        Reply <strong>STOP</strong> to any message at any time. You will get one message
                        confirming you have opted out, and no more after that.
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold">For help</dt>
                    <dd class="mt-1 text-gray-700">
                        @php
                            // Assembled here so a blank phone or email drops out
                            // cleanly, with no stray commas or spaces.
                            $help = ['reply <strong>HELP</strong> to any message'];
                            if ($company['phone']) {
                                $help[] = 'call <a href="tel:'.e(preg_replace('/[^0-9+]/', '', $company['phone'])).'" class="font-semibold underline">'.e($company['phone']).'</a>';
                            }
                            if ($company['email']) {
                                $help[] = 'email <a href="mailto:'.e($company['email']).'" class="font-semibold underline">'.e($company['email']).'</a>';
                            }
                            $last = 'visit <a href="'.e(route('public.contact')).'" class="font-semibold underline">our contact page</a>';
                        @endphp
                        {!! ucfirst(implode(', ', $help)) !!} or {!! $last !!}.
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold">Your number stays with us</dt>
                    <dd class="mt-1 text-gray-700">
                        We do not sell your mobile number, and we do not share it or your agreement to
                        receive texts with third parties or affiliates.
                    </dd>
                </div>
            </dl>
        </div>

        <div>
            <h2 class="text-2xl font-semibold">Sign up</h2>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-lg border border-overdue-border bg-overdue-bg p-4">
                    <p class="font-semibold text-overdue-fg">You have not been signed up yet</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-800">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('public.sms.store') }}" class="mt-4">
                @csrf

                {{-- The honeypot. See contact.blade.php. --}}
                <div aria-hidden="true" class="absolute left-[-9999px] top-auto h-px w-px overflow-hidden">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off" value="">
                </div>

                <input type="hidden" name="started_at" value="{{ old('started_at', $startedAt) }}">

                <div class="space-y-4">
                    <div>
                        <label for="name" class="mb-1 block text-base font-medium">
                            Your name <span aria-hidden="true" class="text-overdue-fg">*</span>
                            <span class="sr-only">(required)</span>
                        </label>
                        <input type="text" id="name" name="name" required maxlength="120"
                               autocomplete="name" value="{{ old('name') }}"
                               @if ($errors->has('name')) aria-invalid="true" @endif
                               class="block min-h-touch w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600">
                    </div>

                    <div>
                        <label for="phone" class="mb-1 block text-base font-medium">
                            Mobile number <span aria-hidden="true" class="text-overdue-fg">*</span>
                            <span class="sr-only">(required)</span>
                        </label>
                        <p id="phone-hint" class="mb-1 text-sm text-gray-600">A US mobile number, with the area code.</p>
                        <input type="tel" id="phone" name="phone" required maxlength="40"
                               autocomplete="tel" value="{{ old('phone') }}" aria-describedby="phone-hint"
                               @if ($errors->has('phone')) aria-invalid="true" @endif
                               class="block min-h-touch w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600">
                    </div>

                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                        <div class="flex items-start gap-3">
                            {{-- Never ticked by default, and not required (carrier
                                 rule). Kept ticked after an error only because the
                                 person ticked it. --}}
                            <input type="checkbox" id="consent" name="consent" value="1"
                                   @checked(old('consent'))
                                   @if ($errors->has('consent')) aria-invalid="true" @endif
                                   class="mt-1 h-5 w-5 shrink-0 rounded border-gray-300 text-brand-600 focus:ring-brand-600">
                            {{-- Escaped in SmsConsentService::consentHtml(); its only
                                 markup is the two policy links. --}}
                            <label for="consent" class="text-base text-gray-800">{!! $consentHtml !!}</label>
                        </div>
                    </div>
                </div>

                <button type="submit"
                        class="mt-4 inline-flex min-h-touch items-center rounded-md bg-brand-600 px-5 py-2 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                    Sign up for texts
                </button>
            </form>

            <p class="mt-4 text-sm text-gray-600">
                You can also agree by telephone when you speak to the office.
            </p>
        </div>
    </div>
@endsection
