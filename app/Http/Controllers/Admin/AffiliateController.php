<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Affiliates\AffiliateService;
use App\Domain\Affiliates\EarningsCalculator;
use App\Domain\Affiliates\ReferralService;
use App\Domain\Auth\InvitationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AffiliateRequest;
use App\Http\Requests\Admin\ApproveAffiliateRequest;
use App\Http\Requests\Admin\RejectAffiliateRequest;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliateReferral;
use App\Models\AffiliateWithdrawal;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Affiliates.  [WP-59, WP-60, D-37]
 *
 * A record, a review, and a separate decision to give it a login. Every
 * status change goes through AffiliateService.
 */
class AffiliateController extends Controller
{
    private const STATUSES = [
        Affiliate::STATUS_PENDING,
        Affiliate::STATUS_APPROVED,
        Affiliate::STATUS_SUSPENDED,
        Affiliate::STATUS_REJECTED,
    ];

    public function __construct(private readonly AffiliateService $affiliates) {}

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;

        $counts = Affiliate::query()
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        return Inertia::render('Admin/Affiliates/Index', [
            'affiliates' => Affiliate::query()
                ->with('user:id,affiliate_id,status')
                ->withCount('referrals')
                ->when($status, fn ($q) => $q->where('status', $status))
                // Waiting for a decision first, then by name.
                ->orderByRaw("status = 'pending' DESC")
                ->orderBy('name')
                ->get()
                ->map(fn (Affiliate $a) => [
                    ...$a->only(['id', 'name', 'company', 'email', 'phone', 'status', 'source']),
                    'commission_amount' => $a->commission_amount?->toDecimalString(),
                    // Null means no account has been created at all.
                    'account_status' => $a->user?->status,
                    'clients' => $a->referrals_count,
                    'is_deletable' => $a->user === null && $a->referrals_count === 0,
                ]),
            'filter' => $status,
            'counts' => collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
        ]);
    }

    public function show(Affiliate $affiliate, ReferralService $referrals, EarningsCalculator $earnings): Response
    {
        $affiliate->load(['user:id,affiliate_id,status', 'reviewer:id,name', 'referrals.application:id,reference,status', 'referrals.commission:id,affiliate_referral_id,status']);

        return Inertia::render('Admin/Affiliates/Show', [
            'affiliate' => [
                ...$affiliate->only([
                    'id', 'name', 'company', 'email', 'phone', 'notes', 'status', 'source',
                    'signup_note', 'rejection_reason', 'referral_code',
                ]),
                'commission_amount' => $affiliate->commission_amount?->toDecimalString(),
                'referral_link' => $affiliate->referral_code ? url('/apply?ref='.$affiliate->referral_code) : null,
                'reviewed_at' => $affiliate->reviewed_at?->toIso8601String(),
                'reviewed_by' => $affiliate->reviewer?->name,
                'created_at' => $affiliate->created_at?->toIso8601String(),
                'account_status' => $affiliate->user?->status,
                'is_deletable' => $affiliate->isDeletable(),
            ],
            // [WP-63] Offered in the approval form; the office may change it.
            'defaultCommission' => $this->affiliates->defaultCommission()->toDecimalString(),
            // [WP-61] Their clients, with the application each one led to.
            'clients' => $affiliate->referrals->sortByDesc('id')->values()->map(fn (AffiliateReferral $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'email' => $r->email,
                'phone' => $r->phone,
                'source' => $r->source,
                'stage' => $referrals->stage($r),
                'application' => $r->application ? ['id' => $r->application->id, 'reference' => $r->application->reference] : null,
                'added_on' => $r->created_at?->toIso8601String(),
            ]),
            // [WP-62] What they earned and drew. Every total is summed from the
            // rows on this request (I-1).
            'summary' => collect($earnings->summary($affiliate))->map(fn ($m) => $m->toDecimalString()),
            'paidByYear' => collect($earnings->paidByYear($affiliate))
                ->map(fn ($m, $year) => ['year' => $year, 'amount' => $m->toDecimalString()])
                ->values(),
            'commissions' => $affiliate->commissions()
                ->with(['referral:id,name,rental_application_id', 'lease:id,start_date'])
                ->latest('id')
                ->get()
                ->map(fn (AffiliateCommission $c) => [
                    'id' => $c->id,
                    'client' => $c->referral?->name,
                    'lease_id' => $c->lease_id,
                    'lease_start' => $c->lease?->start_date?->toDateString(),
                    'amount' => $c->amount->toDecimalString(),
                    'status' => $c->status,
                    'void_reason' => $c->void_reason,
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

    public function create(): Response
    {
        return Inertia::render('Admin/Affiliates/Form', [
            'affiliate' => null,
            'defaultCommission' => $this->affiliates->defaultCommission()->toDecimalString(),
        ]);
    }

    public function store(AffiliateRequest $request): RedirectResponse
    {
        $affiliate = $this->affiliates->createApproved(
            $request->attributesForModel(),
            $request->commission(),
            $request->user(),
        );

        return redirect()
            ->route('admin.affiliates.show', $affiliate)
            ->with('status', "{$affiliate->name} was added.");
    }

    public function edit(Affiliate $affiliate): Response
    {
        return Inertia::render('Admin/Affiliates/Form', [
            'affiliate' => [
                ...$affiliate->only(['id', 'name', 'company', 'email', 'phone', 'notes', 'status']),
                'commission_amount' => $affiliate->commission_amount?->toDecimalString(),
            ],
            'defaultCommission' => $this->affiliates->defaultCommission()->toDecimalString(),
        ]);
    }

    public function update(AffiliateRequest $request, Affiliate $affiliate): RedirectResponse
    {
        $this->affiliates->update($affiliate, $request->attributesForModel(), $request->commission());

        return redirect()
            ->route('admin.affiliates.show', $affiliate)
            ->with('status', 'Changes saved.');
    }

    public function destroy(Affiliate $affiliate, AuditLogger $audit): RedirectResponse
    {
        if (! $affiliate->isDeletable()) {
            return redirect()->route('admin.affiliates.index')->withErrors([
                'affiliate' => "{$affiliate->name} has a login or clients, so the record cannot be removed. "
                    .'Suspend them instead.',
            ]);
        }

        $audit->record('affiliate.deleted', $affiliate, $affiliate->only(['name']));
        $affiliate->delete();

        return redirect()
            ->route('admin.affiliates.index')
            ->with('status', 'Affiliate removed.');
    }

    /** Approve a sign-up at a fixed commission, and send the set-password link (AC-AFF-06). */
    public function approve(ApproveAffiliateRequest $request, Affiliate $affiliate): RedirectResponse
    {
        if ($affiliate->status !== Affiliate::STATUS_PENDING) {
            return $this->back($affiliate, 'review', 'This sign-up has already been reviewed.');
        }

        $this->affiliates->approve($affiliate, $request->commission(), $request->user());

        return redirect()->route('admin.affiliates.show', $affiliate)->with('status', $affiliate->email
            ? "{$affiliate->name} is approved and has been sent a link to set their password."
            : "{$affiliate->name} is approved. Add an email address, then invite them.");
    }

    public function reject(RejectAffiliateRequest $request, Affiliate $affiliate): RedirectResponse
    {
        if ($affiliate->status !== Affiliate::STATUS_PENDING) {
            return $this->back($affiliate, 'review', 'This sign-up has already been reviewed.');
        }

        $this->affiliates->reject($affiliate, $request->reason(), $request->user());

        return redirect()->route('admin.affiliates.show', $affiliate)
            ->with('status', "{$affiliate->name}'s sign-up was not approved. They have been told by email.");
    }

    public function suspend(Request $request, Affiliate $affiliate): RedirectResponse
    {
        if ($affiliate->status !== Affiliate::STATUS_APPROVED) {
            return $this->back($affiliate, 'review', 'Only an approved affiliate can be suspended.');
        }

        $this->affiliates->suspend($affiliate, $request->user());

        return redirect()->route('admin.affiliates.show', $affiliate)
            ->with('status', "{$affiliate->name} is suspended and can no longer sign in.");
    }

    public function reinstate(Request $request, Affiliate $affiliate): RedirectResponse
    {
        if ($affiliate->status !== Affiliate::STATUS_SUSPENDED) {
            return $this->back($affiliate, 'review', 'Only a suspended affiliate can be reinstated.');
        }

        $this->affiliates->reinstate($affiliate, $request->user());

        return redirect()->route('admin.affiliates.show', $affiliate)
            ->with('status', "{$affiliate->name} is reinstated.");
    }

    /**
     * Give an approved affiliate a login.  [WP-59]
     *
     * The same flow as every other invited account: a link, a password they
     * choose, nothing set by us.
     */
    public function invite(Affiliate $affiliate, InvitationService $invitations): RedirectResponse
    {
        if (! $affiliate->isApproved()) {
            return $this->back($affiliate, 'invite', 'Approve this affiliate before inviting them.');
        }

        if (! $affiliate->email) {
            return $this->back($affiliate, 'invite', "{$affiliate->name} has no email address, so an account "
                .'cannot be created. Add one first.');
        }

        $existing = User::where('affiliate_id', $affiliate->id)->first();

        if ($existing?->status === User::STATUS_ACTIVE) {
            return $this->back($affiliate, 'invite', "{$affiliate->name} already has an account. "
                .'Use password reset if they cannot sign in.');
        }

        if ($existing) {
            // Resend rather than create a second account.
            $invitations->sendSetPasswordLink($existing);
        } else {
            $invitations->inviteAffiliate($affiliate->id, $affiliate->name, $affiliate->email);
        }

        return redirect()->route('admin.affiliates.show', $affiliate)
            ->with('status', "Sent {$affiliate->name} a link to set their password.");
    }

    private function back(Affiliate $affiliate, string $key, string $message): RedirectResponse
    {
        return redirect()->route('admin.affiliates.show', $affiliate)->withErrors([$key => $message]);
    }
}
