<?php

namespace App\Domain\Affiliates;

use App\Domain\Notifications\NotificationService;
use App\Domain\Notifications\NotificationTemplate;
use App\Mail\AffiliateWithdrawalRequestedMail;
use App\Models\Affiliate;
use App\Models\AffiliateWithdrawal;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

/**
 * Asking to be paid, and the office paying.  [WP-62, D-37, AC-AFF-14, AC-AFF-15]
 *
 * The office pays outside HUPM (check, Zelle, transfer) and records how. No
 * bank detail is ever taken or stored (I-5).
 */
class WithdrawalService
{
    /** Nine or more digits in a row looks like an account or routing number (I-5). */
    public const ACCOUNT_NUMBER_PATTERN = '/\d{9,}/';

    public function __construct(
        private readonly EarningsCalculator $earnings,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly Settings $settings,
        private readonly BusinessCalendar $calendar,
    ) {}

    public function minimum(): Money
    {
        return $this->settings->money('affiliates.minimum_withdrawal', Money::fromString('50.00'));
    }

    /**
     * Ask for an amount. The affiliate row is locked for the check and the
     * insert, so two tabs submitted together cannot draw more than is there.
     */
    public function request(Affiliate $affiliate, Money $amount): AffiliateWithdrawal
    {
        $withdrawal = DB::transaction(function () use ($affiliate, $amount) {
            $locked = Affiliate::query()->lockForUpdate()->findOrFail($affiliate->id);

            if (! $locked->isApproved()) {
                throw new InvalidArgumentException('Your affiliate account is not active. Please contact the office.');
            }

            $available = $this->earnings->available($locked);
            $minimum = $this->minimum();

            if (! $amount->isPositive()) {
                throw new InvalidArgumentException('Enter the amount you would like to withdraw.');
            }

            if ($amount->greaterThan($available)) {
                throw new InvalidArgumentException(
                    'You can withdraw up to '.$available->format().'. Enter that amount or less.'
                );
            }

            if ($amount->lessThan($minimum)) {
                throw new InvalidArgumentException(
                    'The smallest withdrawal is '.$minimum->format().'. '
                    .'Wait until more of your commission is approved, or enter a larger amount.'
                );
            }

            $withdrawal = new AffiliateWithdrawal;
            $withdrawal->forceFill([
                'affiliate_id' => $locked->id,
                'amount' => $amount,
                'status' => AffiliateWithdrawal::STATUS_REQUESTED,
                'requested_at' => now(),
            ])->save();

            $this->audit->record('affiliate.withdrawal.requested', $withdrawal, [
                'amount' => $amount->toDecimalString(),
            ]);

            return $withdrawal;
        });

        $this->tellOffice($affiliate, $withdrawal);

        return $withdrawal;
    }

    public function cancel(AffiliateWithdrawal $withdrawal): void
    {
        $this->transition($withdrawal, ['status' => AffiliateWithdrawal::STATUS_CANCELLED], null,
            'affiliate.withdrawal.cancelled');
    }

    public function markPaid(AffiliateWithdrawal $withdrawal, string $method, string $reference, User $actor): void
    {
        $reference = trim($reference);

        if (! array_key_exists($method, AffiliateWithdrawal::METHODS)) {
            throw new InvalidArgumentException('Choose how the payment was made.');
        }

        if (preg_match(self::ACCOUNT_NUMBER_PATTERN, $reference) === 1) {
            throw new InvalidArgumentException(
                'That looks like an account number. Enter a check number or a confirmation code instead.'
            );
        }

        $this->transition($withdrawal, [
            'status' => AffiliateWithdrawal::STATUS_PAID,
            'payout_method' => $method,
            'payout_reference' => $reference === '' ? null : $reference,
        ], $actor, 'affiliate.withdrawal.paid');

        $affiliate = $withdrawal->affiliate;

        $this->notifications->send(NotificationTemplate::AffiliateWithdrawalPaid, $affiliate->email, [
            'name' => $affiliate->name,
            'amount' => $withdrawal->amount->format(),
            'method' => AffiliateWithdrawal::METHODS[$method],
            'payoutReference' => $withdrawal->payout_reference,
            'date' => $this->calendar->today()->format('j F Y'),
        ], userId: $affiliate->user?->id);
    }

    /** The amount is free to draw again. */
    public function reject(AffiliateWithdrawal $withdrawal, string $reason, User $actor): void
    {
        $this->transition($withdrawal, [
            'status' => AffiliateWithdrawal::STATUS_REJECTED,
            'rejection_reason' => trim($reason) ?: null,
        ], $actor, 'affiliate.withdrawal.rejected');

        $affiliate = $withdrawal->affiliate;

        $this->notifications->send(NotificationTemplate::AffiliateWithdrawalRejected, $affiliate->email, [
            'name' => $affiliate->name,
            'amount' => $withdrawal->amount->format(),
            'reason' => $withdrawal->rejection_reason,
        ], userId: $affiliate->user?->id);
    }

    /** @param  array<string, mixed>  $changes */
    private function transition(AffiliateWithdrawal $withdrawal, array $changes, ?User $actor, string $action): void
    {
        DB::transaction(function () use ($withdrawal, $changes, $actor, $action) {
            $fresh = AffiliateWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

            if ($fresh->status !== AffiliateWithdrawal::STATUS_REQUESTED) {
                throw new InvalidArgumentException('This withdrawal has already been dealt with.');
            }

            $withdrawal->setRawAttributes($fresh->getAttributes(), true);
            $withdrawal->forceFill([
                ...$changes,
                'decided_at' => now(),
                'decided_by' => $actor?->id,
            ])->save();

            $this->audit->record($action, $withdrawal, [
                'amount' => $withdrawal->amount->toDecimalString(),
                'by' => $actor ? 'office' : 'affiliate',
            ]);
        });
    }

    private function tellOffice(Affiliate $affiliate, AffiliateWithdrawal $withdrawal): void
    {
        $office = trim($this->settings->string('company.email'));

        if ($office === '') {
            return;
        }

        try {
            Mail::to($office)->send(new AffiliateWithdrawalRequestedMail(
                name: $affiliate->name,
                amount: $withdrawal->amount->format(),
                url: url('/admin/affiliate-withdrawals'),
            ));
        } catch (Throwable $e) {
            // The request is saved and waiting in the withdrawals queue either way.
            Log::warning('Office notification for an affiliate withdrawal could not be sent.', [
                'withdrawal_id' => $withdrawal->id,
                'error' => $e::class,
            ]);
        }
    }
}
