<?php

namespace App\Domain\Affiliates;

use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliateReferral;
use App\Models\Lease;
use App\Models\RentalApplication;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Commissions: earned on a lease, approved or voided by the office.  [WP-62, D-37]
 *
 * A referral pays the affiliate's fixed amount, $250.00 unless the office set
 * another (D-38, which replaced D-37's percentage of rent). The amount is
 * copied onto the row when it is earned, so changing the affiliate's amount
 * never rewrites a commission already recorded (AC-AFF-12). The office may
 * adjust a pending commission before approving it; after that it is fixed
 * (AC-AFF-16).
 */
class CommissionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EarningsCalculator $earnings,
    ) {}

    /**
     * Record the commission a tenant's lease earns, if any.  (AC-AFF-12)
     *
     * Idempotent, and safe from either side: called when a lease is created or
     * changed, and when an application is linked to a tenant, so it does not
     * matter which of the two the office does first. One commission per
     * referred client, ever (the unique index decides a race).
     */
    public function earnFor(Tenant $tenant): ?AffiliateCommission
    {
        $referral = AffiliateReferral::query()
            ->whereIn('rental_application_id', RentalApplication::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', RentalApplication::STATUS_APPROVED)
                ->select('id'))
            ->whereHas('affiliate', fn ($q) => $q->where('status', Affiliate::STATUS_APPROVED))
            ->whereDoesntHave('commission')
            ->with('affiliate')
            ->oldest('id')
            ->first();

        if (! $referral || $referral->affiliate->commission_amount === null) {
            return null;
        }

        $lease = Lease::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', Lease::STATUS_ACTIVE)
            ->oldest('start_date')
            ->oldest('id')
            ->first();

        if (! $lease) {
            return null;
        }

        $commission = new AffiliateCommission;
        $commission->forceFill([
            'affiliate_id' => $referral->affiliate_id,
            'affiliate_referral_id' => $referral->id,
            'lease_id' => $lease->id,
            'amount' => $referral->affiliate->commission_amount,
            'status' => AffiliateCommission::STATUS_PENDING,
        ]);

        try {
            $commission->save();
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $this->audit->record('affiliate.commission.earned', $commission, [
            'affiliate_id' => $commission->affiliate_id,
            'lease_id' => $lease->id,
            'amount' => $commission->amount->toDecimalString(),
        ]);

        return $commission;
    }

    /**
     * Change what a pending commission pays, before the office approves it:
     * a fee agreed differently for this one client. Audited with the old and
     * new amounts. An approved or void commission cannot be adjusted.
     */
    public function adjust(AffiliateCommission $commission, Money $amount): void
    {
        if ($commission->status !== AffiliateCommission::STATUS_PENDING) {
            throw new InvalidArgumentException(
                'Only a commission waiting for approval can be changed. Void this one and record the correction outside HUPM.'
            );
        }

        if (! $amount->isPositive() || $amount->greaterThan(Money::fromString(AffiliateService::MAX_COMMISSION))) {
            throw new InvalidArgumentException('A commission is more than $0.00 and no more than $10,000.00.');
        }

        $was = $commission->amount;

        if ($was->toDecimalString() === $amount->toDecimalString()) {
            return;
        }

        $commission->forceFill(['amount' => $amount])->save();

        $this->audit->record('affiliate.commission.adjusted', $commission, [
            'from' => $was->toDecimalString(),
            'to' => $amount->toDecimalString(),
        ]);
    }

    public function approve(AffiliateCommission $commission, User $actor): void
    {
        $this->decide($commission, AffiliateCommission::STATUS_PENDING, [
            'status' => AffiliateCommission::STATUS_APPROVED,
        ], $actor, 'affiliate.commission.approved', 'Only a pending commission can be approved.');
    }

    /**
     * Cancel a commission: the lease fell through, or it was credited in error.
     *
     * An approved commission can be voided only while the affiliate has not
     * already drawn it, so the amount they can withdraw never goes below zero.
     */
    public function void(AffiliateCommission $commission, string $reason, User $actor): void
    {
        DB::transaction(function () use ($commission, $reason, $actor) {
            $affiliate = Affiliate::query()->lockForUpdate()->findOrFail($commission->affiliate_id);
            $commission->refresh();

            if ($commission->status === AffiliateCommission::STATUS_APPROVED
                && $this->earnings->available($affiliate)->lessThan($commission->amount)) {
                throw new InvalidArgumentException(
                    'This commission has already been withdrawn, so it cannot be voided. '
                    .'Reject or wait for the open withdrawal first, or record the correction outside HUPM.'
                );
            }

            $this->decide($commission, null, [
                'status' => AffiliateCommission::STATUS_VOID,
                'void_reason' => trim($reason) ?: null,
            ], $actor, 'affiliate.commission.voided', 'This commission is already void.');
        });
    }

    /** @param  array<string, mixed>  $changes */
    private function decide(
        AffiliateCommission $commission,
        ?string $from,
        array $changes,
        User $actor,
        string $action,
        string $refusal,
    ): void {
        $allowed = $from === null
            ? $commission->status !== AffiliateCommission::STATUS_VOID
            : $commission->status === $from;

        if (! $allowed) {
            throw new InvalidArgumentException($refusal);
        }

        $commission->forceFill([...$changes, 'decided_at' => now(), 'decided_by' => $actor->id])->save();

        $this->audit->record($action, $commission, [
            'amount' => $commission->amount->toDecimalString(),
            'reason' => $changes['void_reason'] ?? null,
        ]);
    }
}
