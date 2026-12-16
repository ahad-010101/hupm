<?php

namespace App\Domain\Affiliates;

use App\Domain\Auth\InvitationService;
use App\Domain\Notifications\NotificationService;
use App\Domain\Notifications\NotificationTemplate;
use App\Mail\AffiliateRegisteredMail;
use App\Models\Affiliate;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * An affiliate's life: sign-up, review, suspension.  [WP-60, D-37]
 *
 * The only place an affiliate's status, commission or referral code changes, so
 * the rules live once: nobody gets a login before approval, approval always
 * sets what a referral pays them, and every decision is audited with who made
 * it.
 */
class AffiliateService
{
    /** No 0/O or 1/I: the code is read aloud and typed from paper. */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** What a referral pays when the office has not said otherwise (D-38). */
    public const DEFAULT_COMMISSION = '250.00';

    /** A ceiling against a stray keystroke, not a policy. */
    public const MAX_COMMISSION = '10000.00';

    public function __construct(
        private readonly InvitationService $invitations,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly Settings $settings,
        private readonly BusinessCalendar $calendar,
    ) {}

    /** The fixed amount offered when an affiliate is approved. Office-editable in Settings. */
    public function defaultCommission(): Money
    {
        return $this->settings->money('affiliates.default_commission', Money::fromString(self::DEFAULT_COMMISSION));
    }

    public function registrationOpen(): bool
    {
        return $this->settings->bool('affiliates.registration_open', true);
    }

    /**
     * A sign-up from the public site (AC-AFF-05). Pending, no login.
     *
     * Returns null when this address is already pending, approved or
     * suspended: the person is told "we already have your details" either way,
     * so the form does not reveal who is an affiliate. A rejected address may
     * apply again.
     *
     * @param  array{name: string, company: ?string, email: string, phone: ?string, signup_note: ?string}  $details
     */
    public function register(array $details): ?Affiliate
    {
        $exists = Affiliate::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower($details['email'])])
            ->where('status', '!=', Affiliate::STATUS_REJECTED)
            ->exists();

        if ($exists) {
            $this->audit->record('affiliate.registration.duplicate');

            return null;
        }

        $affiliate = new Affiliate([
            'name' => $details['name'],
            'company' => $details['company'] ?? null,
            'email' => $details['email'],
            'phone' => $details['phone'] ?? null,
        ]);
        $affiliate->forceFill([
            'status' => Affiliate::STATUS_PENDING,
            'source' => Affiliate::SOURCE_SELF,
            'signup_note' => $details['signup_note'] ?? null,
        ])->save();

        $this->audit->record('affiliate.registered', $affiliate);
        $this->tellOffice($affiliate);

        return $affiliate;
    }

    /** Added by an admin: approved from the start, at the amount they set. No login until invited. */
    public function createApproved(array $attributes, Money $commission, User $actor): Affiliate
    {
        return DB::transaction(function () use ($attributes, $commission, $actor) {
            $affiliate = new Affiliate($attributes);
            $affiliate->forceFill([
                'status' => Affiliate::STATUS_APPROVED,
                'source' => Affiliate::SOURCE_ADMIN,
                'commission_amount' => $this->checkedCommission($commission),
                'referral_code' => $this->newReferralCode(),
                'reviewed_at' => now(),
                'reviewed_by' => $actor->id,
            ])->save();

            $this->audit->record('affiliate.created', $affiliate, [
                ...$attributes,
                'commission_amount' => $commission->toDecimalString(),
            ]);

            return $affiliate;
        });
    }

    /**
     * Contact details, and the commission once approved. A new amount applies
     * to commissions earned from now on; one already recorded keeps its own.
     */
    public function update(Affiliate $affiliate, array $attributes, ?Money $commission): void
    {
        $affiliate->fill($attributes);

        if ($commission !== null && $affiliate->status !== Affiliate::STATUS_PENDING) {
            $affiliate->commission_amount = $this->checkedCommission($commission);
        }

        $this->audit->recordChange('affiliate.updated', $affiliate);
        $affiliate->save();
    }

    /**
     * The office says yes (AC-AFF-06). Sets the commission and referral code, then
     * sends the set-password invite. An affiliate with no email address is
     * approved but cannot be invited until one is added.
     */
    public function approve(Affiliate $affiliate, Money $commission, User $actor): void
    {
        $this->assertStatus($affiliate, Affiliate::STATUS_PENDING, 'Only a pending affiliate can be approved.');

        DB::transaction(function () use ($affiliate, $commission, $actor) {
            $affiliate->forceFill([
                'status' => Affiliate::STATUS_APPROVED,
                'commission_amount' => $this->checkedCommission($commission),
                'referral_code' => $affiliate->referral_code ?? $this->newReferralCode(),
                'rejection_reason' => null,
                'reviewed_at' => now(),
                'reviewed_by' => $actor->id,
            ])->save();

            $this->audit->record('affiliate.approved', $affiliate, ['commission_amount' => $commission->toDecimalString()]);
        });

        if ($affiliate->email && ! $affiliate->user()->exists()) {
            $this->invitations->inviteAffiliate($affiliate->id, $affiliate->name, $affiliate->email);
        }
    }

    /** The office says no. A neutral email, no account. */
    public function reject(Affiliate $affiliate, string $reason, User $actor): void
    {
        $this->assertStatus($affiliate, Affiliate::STATUS_PENDING, 'Only a pending affiliate can be rejected.');

        $affiliate->forceFill([
            'status' => Affiliate::STATUS_REJECTED,
            'rejection_reason' => $reason,
            'reviewed_at' => now(),
            'reviewed_by' => $actor->id,
        ])->save();

        $this->audit->record('affiliate.rejected', $affiliate);

        if ($affiliate->email) {
            $this->notifications->send(
                NotificationTemplate::AffiliateRejected,
                $affiliate->email,
                ['name' => $affiliate->name, 'reason' => $reason],
            );
        }
    }

    /** Stops the affiliate signing in, now and in any session already open (AC-AFF-07). */
    public function suspend(Affiliate $affiliate, User $actor): void
    {
        $this->assertStatus($affiliate, Affiliate::STATUS_APPROVED, 'Only an approved affiliate can be suspended.');

        DB::transaction(function () use ($affiliate) {
            $affiliate->forceFill(['status' => Affiliate::STATUS_SUSPENDED])->save();
            $affiliate->user?->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        });

        $this->audit->record('affiliate.suspended', $affiliate, ['by' => $actor->id]);
    }

    /** Back to approved. A login that never set a password goes back to invited, not active. */
    public function reinstate(Affiliate $affiliate, User $actor): void
    {
        $this->assertStatus($affiliate, Affiliate::STATUS_SUSPENDED, 'Only a suspended affiliate can be reinstated.');

        DB::transaction(function () use ($affiliate) {
            $affiliate->forceFill(['status' => Affiliate::STATUS_APPROVED])->save();

            $user = $affiliate->user;
            $user?->forceFill([
                'status' => $user->password === null ? User::STATUS_INVITED : User::STATUS_ACTIVE,
            ])->save();
        });

        $this->audit->record('affiliate.reinstated', $affiliate, ['by' => $actor->id]);
    }

    private function tellOffice(Affiliate $affiliate): void
    {
        $office = trim($this->settings->string('company.email'));

        if ($office === '') {
            return;
        }

        try {
            Mail::to($office)->send(new AffiliateRegisteredMail(
                name: $affiliate->name,
                affiliateCompany: (string) $affiliate->company,
                receivedAt: $this->calendar->now()->format('j F Y, g:ia'),
                url: url("/admin/affiliates/{$affiliate->id}"),
            ));
        } catch (Throwable $e) {
            // The sign-up is saved and waiting in Admin → Affiliates either way.
            Log::warning('Office notification for an affiliate sign-up could not be sent.', [
                'affiliate_id' => $affiliate->id,
                'error' => $e::class,
            ]);
        }
    }

    private function assertStatus(Affiliate $affiliate, string $expected, string $message): void
    {
        if ($affiliate->status !== $expected) {
            throw new InvalidArgumentException($message);
        }
    }

    private function checkedCommission(Money $amount): Money
    {
        if (! $amount->isPositive() || $amount->greaterThan(Money::fromString(self::MAX_COMMISSION))) {
            throw new InvalidArgumentException('A commission is more than $0.00 and no more than $10,000.00.');
        }

        return $amount;
    }

    private function newReferralCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (Affiliate::where('referral_code', $code)->exists());

        return $code;
    }
}
