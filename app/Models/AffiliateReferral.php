<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One renter an affiliate referred.  [WP-61, D-37]
 *
 * The stage is derived from the application, never stored. What an affiliate
 * may see of it is decided in ReferralService::stage(): the stage and nothing
 * from inside the application.
 */
class AffiliateReferral extends Model
{
    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_LINK = 'link';

    public const SOURCE_ADMIN = 'admin';

    public const STAGE_REFERRED = 'referred';

    public const STAGE_APPLIED = 'applied';

    public const STAGE_APPROVED = 'approved';

    public const STAGE_LEASED = 'leased';

    public const STAGE_CLOSED = 'closed';

    protected $fillable = ['name', 'email', 'phone'];

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(RentalApplication::class, 'rental_application_id');
    }

    /** [WP-62] The commission this client earned, if any. */
    public function commission(): HasOne
    {
        return $this->hasOne(AffiliateCommission::class);
    }

    /** Only a client who has not applied yet may be edited or removed by the affiliate. */
    public function isEditableByAffiliate(): bool
    {
        return $this->rental_application_id === null;
    }
}
