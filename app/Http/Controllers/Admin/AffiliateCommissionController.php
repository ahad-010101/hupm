<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Affiliates\CommissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustCommissionRequest;
use App\Http\Requests\Admin\AffiliateReasonRequest;
use App\Models\AffiliateCommission;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

/** The office adjusts, approves or voids a commission.  [WP-62, WP-63, AC-AFF-13, AC-AFF-17] */
class AffiliateCommissionController extends Controller
{
    public function __construct(private readonly CommissionService $commissions) {}

    public function adjust(AdjustCommissionRequest $request, AffiliateCommission $commission): RedirectResponse
    {
        return $this->act(fn () => $this->commissions->adjust($commission, $request->amount()),
            'Commission changed to '.$request->amount()->format().'.');
    }

    public function approve(AffiliateReasonRequest $request, AffiliateCommission $commission): RedirectResponse
    {
        return $this->act(fn () => $this->commissions->approve($commission, $request->user()),
            'Commission approved. '.$commission->affiliate->name.' can now withdraw it.');
    }

    public function void(AffiliateReasonRequest $request, AffiliateCommission $commission): RedirectResponse
    {
        return $this->act(fn () => $this->commissions->void($commission, $request->reason(), $request->user()),
            'Commission voided.');
    }

    private function act(callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['commission' => $e->getMessage()]);
        }

        return back()->with('status', $done);
    }
}
