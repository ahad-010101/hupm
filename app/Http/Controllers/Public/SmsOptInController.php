<?php

namespace App\Http\Controllers\Public;

use App\Domain\Notifications\SmsConsentService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\SmsOptInRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * Text message sign-up.  [D-35]
 *
 * The public, web-form opt-in that carriers look for when they review the
 * client's SMS registration: what the messages are, how often, what it costs,
 * how to stop, and an unticked box. Blade and a server-side post, like the
 * contact form (D-05).
 *
 * Reads no tenant table (AC-PUB-01). Somebody signing up is not matched to a
 * resident here: confirming that a number belongs to a tenant would disclose
 * a tenancy to whoever typed it in.
 */
class SmsOptInController extends Controller
{
    public function __construct(private readonly SmsConsentService $consents) {}

    public function show(): View
    {
        return view('public.sms', [
            'startedAt' => time(),
            'consentHtml' => $this->consents->consentHtml(),
        ]);
    }

    public function store(SmsOptInRequest $request): RedirectResponse
    {
        // The box is optional (carrier rule). Unticked means no consent, so
        // nothing is stored and the page says so plainly.
        if (! $request->boolean('consent')) {
            return redirect()->route('public.sms')
                ->withInput($request->only('name', 'phone'))
                ->with('notice', 'You have not been signed up, because the box was not ticked. '
                    .'Tick it and send the form again if you would like texts from the office.');
        }

        $this->consents->record(
            name: $request->validated('name'),
            phone: $request->phone(),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        // No name and no number in the log; the table is the record.
        Log::info('Text message sign-up recorded.');

        return redirect()->route('public.sms')
            ->with('status', 'Thank you, you are signed up for text messages from the office. '
                .'Reply STOP to any message to opt out at any time.');
    }
}
