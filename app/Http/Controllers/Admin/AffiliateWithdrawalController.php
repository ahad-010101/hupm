<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Affiliates\WithdrawalService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AffiliateReasonRequest;
use App\Http\Requests\Admin\MarkWithdrawalPaidRequest;
use App\Models\AffiliateWithdrawal;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Withdrawal requests waiting for the office.  [WP-62, AC-AFF-15]
 *
 * The office pays outside HUPM, then records how here. Nothing about the
 * affiliate's bank is asked for or kept (I-5).
 */
class AffiliateWithdrawalController extends Controller
{
    public function __construct(private readonly WithdrawalService $withdrawals) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Affiliates/Withdrawals', [
            'withdrawals' => AffiliateWithdrawal::query()
                ->where('status', AffiliateWithdrawal::STATUS_REQUESTED)
                ->with('affiliate:id,name,company,email,phone')
                ->oldest('requested_at')
                ->get()
                ->map(fn (AffiliateWithdrawal $w) => $this->row($w)),
            'recent' => AffiliateWithdrawal::query()
                ->whereIn('status', [AffiliateWithdrawal::STATUS_PAID, AffiliateWithdrawal::STATUS_REJECTED])
                ->with('affiliate:id,name,company')
                ->latest('decided_at')
                ->limit(20)
                ->get()
                ->map(fn (AffiliateWithdrawal $w) => $this->row($w)),
            'methods' => AffiliateWithdrawal::METHODS,
        ]);
    }

    public function pay(MarkWithdrawalPaidRequest $request, AffiliateWithdrawal $withdrawal): RedirectResponse
    {
        return $this->act(fn () => $this->withdrawals->markPaid(
            $withdrawal,
            $request->validated('payout_method'),
            (string) ($request->validated('payout_reference') ?? ''),
            $request->user(),
        ), 'Marked paid. '.$withdrawal->affiliate->name.' has been emailed.');
    }

    public function reject(AffiliateReasonRequest $request, AffiliateWithdrawal $withdrawal): RedirectResponse
    {
        return $this->act(fn () => $this->withdrawals->reject($withdrawal, $request->reason(), $request->user()),
            'Request turned down. The amount is available to '.$withdrawal->affiliate->name.' again.');
    }

    /** @return array<string, mixed> */
    private function row(AffiliateWithdrawal $w): array
    {
        return [
            'id' => $w->id,
            'affiliate' => $w->affiliate?->only(['id', 'name', 'company', 'email', 'phone']),
            'amount' => $w->amount->toDecimalString(),
            'status' => $w->status,
            'requested_at' => $w->requested_at?->toIso8601String(),
            'decided_at' => $w->decided_at?->toIso8601String(),
            'method' => $w->payout_method ? AffiliateWithdrawal::METHODS[$w->payout_method] : null,
            'reference' => $w->payout_reference,
            'reason' => $w->rejection_reason,
        ];
    }

    private function act(callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['withdrawal' => $e->getMessage()]);
        }

        return back()->with('status', $done);
    }
}
