<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Affiliates\ReferralService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignReferralRequest;
use App\Models\Affiliate;
use App\Models\RentalApplication;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

/**
 * The office decides who referred an application.  [WP-61, AC-AFF-09]
 *
 * The dispute path: the link and the email match credit automatically, and
 * only this moves a credit afterwards. Audited with the before and after.
 */
class ApplicationReferralController extends Controller
{
    public function __invoke(
        AssignReferralRequest $request,
        RentalApplication $application,
        ReferralService $referrals,
    ): RedirectResponse {
        $affiliate = $request->validated('affiliate_id') ? Affiliate::find($request->validated('affiliate_id')) : null;

        try {
            $referrals->assign($application, $affiliate, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['affiliate_id' => $e->getMessage()]);
        }

        return back()->with('status', $affiliate
            ? "This application is now credited to {$affiliate->name}."
            : 'This application is no longer credited to an affiliate.');
    }
}
