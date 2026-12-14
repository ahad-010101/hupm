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
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Commissions: earned on a lease, approved or voided by the office.  [WP-62, D-37]
 *
 * The commission is the affiliate's rate of the lease's first month's rent,
 * taken as the lease's total contract rent (D-37, to be confirmed by the
 * client). The base and rate are copied onto the row, so later changes to
 * either never rewrite what was earned (AC-AFF-12, AC-AFF-16).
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

        if (! $referral || $referral->affiliate->commission_rate_bps === null) {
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

        $base = $lease->total_contract_rent;
        $rate = (int) $referral->affiliate->commission_rate_bps;

        $commission = new AffiliateCommission;
        $commission->forceFill([
            'affiliate_id' => $referral->affiliate_id,
            'affiliate_referral_id' => $referral->id,
            'lease_id' => $lease->id,
            'base_amount' => $base,
            'rate_bps' => $rate,
            'amount' => $base->prorate($rate, CommissionRate::MAX_BPS),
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

    /** For display: "50%" of "$1,200.00". */
    public static function describe(AffiliateCommission $c): string
    {
        return CommissionRate::toPercent($c->rate_bps).'% of '.$c->base_amount->format();
    }
}
