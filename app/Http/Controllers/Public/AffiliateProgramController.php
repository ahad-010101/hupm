<?php

namespace App\Http\Controllers\Public;

use App\Domain\Affiliates\AffiliateService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\AffiliateSignupRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * "Become an affiliate".  [WP-60, D-37]
 *
 * Blade, like every public page (D-05). A sign-up is a pending record and
 * nothing else: no login exists until the office approves it.
 */
class AffiliateProgramController extends Controller
{
    public function __construct(private readonly AffiliateService $affiliates) {}

    public function show(): View
    {
        return view('public.affiliate-program', [
            'open' => $this->affiliates->registrationOpen(),
            // [WP-63] The standard fee, so a prospective affiliate knows what a referral is worth.
            'commission' => $this->affiliates->defaultCommission()->format(),
            'startedAt' => time(),
        ]);
    }

    public function store(AffiliateSignupRequest $request): RedirectResponse
    {
        if (! $this->affiliates->registrationOpen()) {
            return redirect()->route('public.affiliate-program');
        }

        // The same answer whether this is new or a repeat, so the form does
        // not tell a stranger who is already an affiliate.
        $this->affiliates->register($request->details());

        Log::info('Affiliate sign-up submitted.');

        return redirect()->route('public.affiliate-program')
            ->with('status', 'Thank you. We have your details, and the office will be in touch once '
                .'they have reviewed your sign-up. If you are approved you will get an email with a '
                .'link to set your password.');
    }
}
