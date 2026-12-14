<?php

namespace App\Domain\Affiliates;

use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliateWithdrawal;
use App\Support\BusinessCalendar;
use App\Support\Money;

/**
 * What an affiliate has earned and can draw.  [WP-62, AC-AFF-13, I-1]
 *
 * Read-only, and the only place these figures are worked out. Nothing here is
 * ever stored: available is approved commissions less every withdrawal that
 * is waiting or paid, summed from the rows each time.
 */
class EarningsCalculator
{
    public function __construct(private readonly BusinessCalendar $calendar) {}

    /** @return array{pending: Money, approved: Money, requested: Money, paid: Money, available: Money} */
    public function summary(Affiliate $affiliate): array
    {
        $commissions = $this->sumsByStatus($affiliate->commissions()->getQuery(), [
            AffiliateCommission::STATUS_PENDING, AffiliateCommission::STATUS_APPROVED,
        ]);
        $withdrawals = $this->sumsByStatus($affiliate->withdrawals()->getQuery(), [
            AffiliateWithdrawal::STATUS_REQUESTED, AffiliateWithdrawal::STATUS_PAID,
        ]);

        return [
            'pending' => $commissions[AffiliateCommission::STATUS_PENDING],
            'approved' => $commissions[AffiliateCommission::STATUS_APPROVED],
            'requested' => $withdrawals[AffiliateWithdrawal::STATUS_REQUESTED],
            'paid' => $withdrawals[AffiliateWithdrawal::STATUS_PAID],
            'available' => $commissions[AffiliateCommission::STATUS_APPROVED]
                ->minus($withdrawals[AffiliateWithdrawal::STATUS_REQUESTED])
                ->minus($withdrawals[AffiliateWithdrawal::STATUS_PAID]),
        ];
    }

    public function available(Affiliate $affiliate): Money
    {
        return $this->summary($affiliate)['available'];
    }

    /**
     * Paid to the affiliate per calendar year (America/New_York), newest first.
     * What the office needs for its own year-end reporting; HUPM files nothing.
     *
     * @return array<int, Money>
     */
    public function paidByYear(Affiliate $affiliate): array
    {
        $years = [];

        $affiliate->withdrawals()
            ->where('status', AffiliateWithdrawal::STATUS_PAID)
            ->get(['amount', 'decided_at'])
            ->each(function (AffiliateWithdrawal $w) use (&$years) {
                $year = (int) $this->calendar->toBusinessDate($w->decided_at)->format('Y');
                $years[$year] = ($years[$year] ?? Money::zero())->plus($w->amount);
            });

        krsort($years);

        return $years;
    }

    /**
     * SUM(amount) per status, as Money. The database sums DECIMAL exactly; the
     * string goes straight into Money, never through a float (I-10).
     *
     * @param  list<string>  $statuses
     * @return array<string, Money>
     */
    private function sumsByStatus($query, array $statuses): array
    {
        $sums = $query->whereIn('status', $statuses)
            ->groupBy('status')
            ->selectRaw('status, SUM(amount) as total')
            ->pluck('total', 'status');

        return collect($statuses)
            ->mapWithKeys(fn (string $s) => [$s => Money::fromString((string) ($sums[$s] ?? '0.00'))])
            ->all();
    }
}
