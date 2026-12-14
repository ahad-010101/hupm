<?php

namespace App\Domain\Affiliates;

use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliateReferral;
use App\Models\RentalApplication;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Who referred whom.  [WP-61, D-37]
 *
 * The single place an application is credited to an affiliate, and the single
 * place that decides what an affiliate may see about a client: its stage, and
 * nothing from inside the application (AC-AFF-10).
 */
class ReferralService
{
    /** The browser cookie a referral link leaves behind. Encrypted, like every cookie here. */
    public const COOKIE = 'hupm_ref';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Settings $settings,
    ) {}

    /** An approved affiliate for a referral code, or null. Unknown codes are ignored silently. */
    public function affiliateForCode(?string $code): ?Affiliate
    {
        $code = Str::upper(trim((string) $code));

        if (preg_match('/^[A-Z0-9]{8}$/', $code) !== 1) {
            return null;
        }

        return Affiliate::query()
            ->where('referral_code', $code)
            ->where('status', Affiliate::STATUS_APPROVED)
            ->first();
    }

    public function cookieMinutes(): int
    {
        return max(1, $this->settings->int('affiliates.referral_cookie_days', 30)) * 24 * 60;
    }

    /**
     * Credit a just-submitted application (AC-AFF-08, AC-AFF-09).
     *
     * First a client the affiliate added by hand with the same email address
     * (the oldest, if several affiliates added the same person), then the
     * referral link. Once credited it never moves except by the admin.
     */
    public function attribute(RentalApplication $application, ?string $code): ?AffiliateReferral
    {
        if ($application->affiliateReferral()->exists()) {
            return null;
        }

        $referral = $this->matchByEmail($application) ?? $this->createFromLink($application, $code);

        if ($referral) {
            $this->audit->record('affiliate.referral.linked', $application, [
                'affiliate_id' => $referral->affiliate_id,
                'source' => $referral->source,
            ]);
        }

        return $referral;
    }

    /** @param  array{name: string, email: ?string, phone: ?string}  $details */
    public function addClient(Affiliate $affiliate, array $details): AffiliateReferral
    {
        $email = isset($details['email']) && $details['email'] !== '' ? Str::lower($details['email']) : null;

        if ($email && $affiliate->referrals()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw new InvalidArgumentException('You have already added a client with this email address.');
        }

        $referral = new AffiliateReferral($details);
        $referral->forceFill([
            'affiliate_id' => $affiliate->id,
            'source' => AffiliateReferral::SOURCE_MANUAL,
        ])->save();

        $this->audit->record('affiliate.client.added', $referral);

        return $referral;
    }

    /** @param  array{name: string, email: ?string, phone: ?string}  $details */
    public function updateClient(AffiliateReferral $referral, array $details): void
    {
        $this->assertEditable($referral);

        $email = isset($details['email']) && $details['email'] !== '' ? Str::lower($details['email']) : null;

        if ($email && AffiliateReferral::query()
            ->where('affiliate_id', $referral->affiliate_id)
            ->whereKeyNot($referral->id)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->exists()) {
            throw new InvalidArgumentException('You have already added a client with this email address.');
        }

        $referral->fill($details);
        $this->audit->recordChange('affiliate.client.updated', $referral);
        $referral->save();
    }

    public function removeClient(AffiliateReferral $referral): void
    {
        $this->assertEditable($referral);

        $this->audit->record('affiliate.client.removed', $referral);
        $referral->delete();
    }

    /**
     * The admin's override: credit an application to a different affiliate, or
     * to none. A client the affiliate added by hand goes back to their list,
     * un-linked; a referral the link or the admin created is removed.
     */
    public function assign(RentalApplication $application, ?Affiliate $affiliate, User $actor): void
    {
        if ($affiliate && ! $affiliate->isApproved()) {
            throw new InvalidArgumentException('Only an approved affiliate can be credited with an application.');
        }

        DB::transaction(function () use ($application, $affiliate, $actor) {
            $current = $application->affiliateReferral()->lockForUpdate()->first();
            $previous = $current?->affiliate_id;

            // Any commission, even a void one: it is the record of who was
            // credited, and it is never rewritten.
            if ($current && $current->commission()->exists()) {
                throw new InvalidArgumentException('A commission has been recorded for this application, '
                    .'so who referred it can no longer be changed.');
            }

            if ($current?->source === AffiliateReferral::SOURCE_MANUAL) {
                $current->forceFill(['rental_application_id' => null])->save();
            } else {
                $current?->delete();
            }

            if ($affiliate) {
                $referral = new AffiliateReferral(['name' => (string) $application->applicant_name]);
                $referral->forceFill([
                    'affiliate_id' => $affiliate->id,
                    'source' => AffiliateReferral::SOURCE_ADMIN,
                    'rental_application_id' => $application->id,
                ])->save();
            }

            $this->audit->record('affiliate.referral.assigned', $application, [
                'from_affiliate_id' => $previous,
                'to_affiliate_id' => $affiliate?->id,
                'by' => $actor->id,
            ]);
        });
    }

    /**
     * What the affiliate may know about a client's progress (AC-AFF-10).
     *
     * Declined and withdrawn collapse into one "not going ahead": the reason,
     * and even which of the two it was, is the applicant's business.
     */
    public function stage(AffiliateReferral $referral): string
    {
        if ($this->hasCommission($referral)) {
            return AffiliateReferral::STAGE_LEASED;
        }

        return match ($referral->application?->status) {
            null, RentalApplication::STATUS_DRAFT => AffiliateReferral::STAGE_REFERRED,
            RentalApplication::STATUS_SUBMITTED, RentalApplication::STATUS_UNDER_REVIEW => AffiliateReferral::STAGE_APPLIED,
            RentalApplication::STATUS_APPROVED => AffiliateReferral::STAGE_APPROVED,
            default => AffiliateReferral::STAGE_CLOSED,
        };
    }

    /** [WP-62] Leased means a commission stands. A voided one falls back to the application. */
    private function hasCommission(AffiliateReferral $referral): bool
    {
        $commission = $referral->commission; // eager-load it for lists

        return $commission !== null && $commission->status !== AffiliateCommission::STATUS_VOID;
    }

    private function matchByEmail(RentalApplication $application): ?AffiliateReferral
    {
        $email = Str::lower(trim((string) $application->email));

        if ($email === '') {
            return null;
        }

        $referral = AffiliateReferral::query()
            ->where('source', AffiliateReferral::SOURCE_MANUAL)
            ->whereNull('rental_application_id')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereHas('affiliate', fn ($q) => $q->where('status', Affiliate::STATUS_APPROVED))
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        if (! $referral) {
            return null;
        }

        return $this->link(fn () => $referral->forceFill(['rental_application_id' => $application->id])->save())
            ? $referral
            : null;
    }

    private function createFromLink(RentalApplication $application, ?string $code): ?AffiliateReferral
    {
        $affiliate = $this->affiliateForCode($code);

        if (! $affiliate) {
            return null;
        }

        // The applicant's name only: that is what the disclosure on the start
        // page told them the affiliate would see. Not their email or phone.
        $referral = new AffiliateReferral(['name' => (string) $application->applicant_name]);
        $referral->forceFill([
            'affiliate_id' => $affiliate->id,
            'source' => AffiliateReferral::SOURCE_LINK,
            'rental_application_id' => $application->id,
        ]);

        return $this->link(fn () => $referral->save()) ? $referral : null;
    }

    /** Two submissions racing for one application: the unique index decides, and the loser is not an error. */
    private function link(callable $write): bool
    {
        try {
            $write();

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    private function assertEditable(AffiliateReferral $referral): void
    {
        if (! $referral->isEditableByAffiliate()) {
            throw new InvalidArgumentException('This client has applied, so their details can no longer be changed here.');
        }
    }
}
