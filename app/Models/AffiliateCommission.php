<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A commission earned on one referred client's lease.  [WP-62, D-37]
 *
 * Immutable except the decision columns (AC-AFF-16). The amount is the
 * affiliate's fixed fee when it was earned (D-38); the office may adjust it
 * while the commission is pending, never once it is approved or void.
 * Correcting a decided one is a void, not an edit.
 */
class AffiliateCommission extends Model
{
    use Immutable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_VOID = 'void';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'decided_at' => 'datetime',
        ];
    }

    protected function mutableAttributes(): array
    {
        $decision = ['status', 'decided_at', 'decided_by', 'void_reason'];

        // Judged on the status it had when loaded: once a commission is
        // approved or void, what it pays is history.
        return $this->getOriginal('status') === self::STATUS_PENDING
            ? [...$decision, 'amount']
            : $decision;
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(AffiliateReferral::class, 'affiliate_referral_id');
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }
}
