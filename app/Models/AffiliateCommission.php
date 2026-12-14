<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A commission earned on one referred client's lease.  [WP-62, D-37]
 *
 * Immutable except the decision columns (AC-AFF-16): the base, rate and amount
 * are a record of what was agreed when it was earned. Correcting one is a
 * void, not an edit.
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
            'base_amount' => MoneyCast::class,
            'amount' => MoneyCast::class,
            'rate_bps' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    protected function mutableAttributes(): array
    {
        return ['status', 'decided_at', 'decided_by', 'void_reason'];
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
