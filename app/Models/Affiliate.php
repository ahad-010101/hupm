<?php

namespace App\Models;

use App\Domain\Affiliates\CommissionRate;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An outside party who refers renters.  [WP-59, WP-60, D-37]
 *
 * They either sign up on the public site (pending until the office approves)
 * or are added by an admin. Approval sets their commission rate and referral
 * code. Status, rate, code and review fields are privilege and are never
 * mass-assigned (I-11): AffiliateService sets them.
 */
class Affiliate extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUSPENDED = 'suspended';

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_SELF = 'self';

    protected $fillable = [
        'name',
        'company',
        'phone',
        'email',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'commission_rate_bps' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /** Its login, if it has been invited. At most one, like vendors. */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** [WP-61] The renters this affiliate referred. */
    public function referrals(): HasMany
    {
        return $this->hasMany(AffiliateReferral::class);
    }

    /** [WP-62] What they earned, and what they drew. */
    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(AffiliateWithdrawal::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** "50" for 5000 bps; null until a rate is set. */
    public function commissionPercent(): ?string
    {
        return $this->commission_rate_bps === null ? null : CommissionRate::toPercent($this->commission_rate_bps);
    }

    /** A record with a login or clients is not deleted; the affiliate is suspended instead. */
    public function isDeletable(): bool
    {
        return ! $this->user()->exists() && ! $this->referrals()->exists();
    }
}
