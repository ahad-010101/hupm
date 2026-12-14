<?php

namespace App\Http\Controllers\Affiliate;

use App\Domain\Affiliates\CommissionRate;
use App\Domain\Affiliates\EarningsCalculator;
use App\Domain\Affiliates\WithdrawalService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Affiliate\WithdrawalRequest;
use App\Models\AffiliateCommission;
use App\Models\AffiliateWithdrawal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * An affiliate's commissions and withdrawals.  [WP-62, AC-AFF-13..15]
 *
 * Every figure comes from EarningsCalculator, worked out from the rows on
 * each request (I-1). Another affiliate's withdrawal is a 404 (I-9).
 */
class EarningsController extends Controller
{
    public function __construct(
        private readonly EarningsCalculator $earnings,
        private readonly WithdrawalService $withdrawals,
    ) {}

    public function index(Request $request): Response
    {
        $affiliate = $request->user()->affiliate;
        $summary = $this->earnings->summary($affiliate);

        return Inertia::render('Affiliate/Earnings', [
            'affiliate' => $affiliate->only(['name', 'company']),
            'summary' => collect($summary)->map(fn ($m) => $m->toDecimalString()),
            'minimum' => $this->withdrawals->minimum()->toDecimalString(),
            'commissions' => $affiliate->commissions()
                ->with(['referral:id,name', 'lease:id,start_date'])
                ->latest('id')
                ->get()
                ->map(fn (AffiliateCommission $c) => [
                    'id' => $c->id,
                    'client' => $c->referral?->name,
                    'lease_start' => $c->lease?->start_date?->toDateString(),
                    'base' => $c->base_amount->toDecimalString(),
                    'rate' => CommissionRate::toPercent($c->rate_bps),
                    'amount' => $c->amount->toDecimalString(),
                    'status' => $c->status,
                    'earned_on' => $c->created_at?->toIso8601String(),
                ]),
            'withdrawals' => $affiliate->withdrawals()
                ->latest('requested_at')
                ->latest('id')
                ->get()
                ->map(fn (AffiliateWithdrawal $w) => [
                    'id' => $w->id,
                    'amount' => $w->amount->toDecimalString(),
                    'status' => $w->status,
                    'requested_at' => $w->requested_at?->toIso8601String(),
                    'decided_at' => $w->decided_at?->toIso8601String(),
                    'method' => $w->payout_method ? AffiliateWithdrawal::METHODS[$w->payout_method] : null,
                    'reference' => $w->payout_reference,
                    'reason' => $w->rejection_reason,
                ]),
        ]);
    }

    public function store(WithdrawalRequest $request): RedirectResponse
    {
        try {
            $withdrawal = $this->withdrawals->request($request->user()->affiliate, $request->amount());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('affiliate.earnings.index')
            ->with('status', 'We have your request for '.$withdrawal->amount->format().'. The office will be in touch when it is paid.');
    }

    public function cancel(Request $request, int $withdrawal): RedirectResponse
    {
        $own = $request->user()->affiliate->withdrawals()->findOrFail($withdrawal);

        try {
            $this->withdrawals->cancel($own);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['withdrawal' => $e->getMessage()]);
        }

        return redirect()->route('affiliate.earnings.index')->with('status', 'Request cancelled.');
    }
}
