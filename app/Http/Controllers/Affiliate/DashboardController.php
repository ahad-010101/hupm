<?php

namespace App\Http\Controllers\Affiliate;

use App\Domain\Affiliates\ReferralService;
use App\Http\Controllers\Controller;
use App\Models\AffiliateReferral;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The affiliate's overview.  [WP-59, WP-61, D-37]
 *
 * Their referral link and how their clients are getting on. The affiliate
 * comes from the session, never the request. Nothing here reaches tenant,
 * lease, ledger, payment or maintenance data.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function index(Request $request): Response
    {
        $affiliate = $request->user()->affiliate;

        $stages = $affiliate->referrals()
            ->with('application:id,status')
            ->get()
            ->countBy(fn (AffiliateReferral $r) => $this->referrals->stage($r));

        return Inertia::render('Affiliate/Dashboard', [
            'affiliate' => [
                ...$affiliate->only(['name', 'company']),
                'commission_percent' => $affiliate->commissionPercent(),
                'referral_link' => url('/apply?ref='.$affiliate->referral_code),
            ],
            'stages' => collect([
                AffiliateReferral::STAGE_REFERRED,
                AffiliateReferral::STAGE_APPLIED,
                AffiliateReferral::STAGE_APPROVED,
                AffiliateReferral::STAGE_LEASED,
                AffiliateReferral::STAGE_CLOSED,
            ])->mapWithKeys(fn ($s) => [$s => (int) ($stages[$s] ?? 0)]),
        ]);
    }
}
