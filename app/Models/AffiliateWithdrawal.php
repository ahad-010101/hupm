<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An affiliate asking to be paid.  [WP-62, D-37]
 *
 * The amount never changes once asked for. The office pays outside HUPM and
 * records how; no bank detail is held (I-5).
 */
class AffiliateWithdrawal extends Model
{
    use Immutable;

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const METHODS = [
        'check' => 'Check',
        'zelle' => 'Zelle',
        'bank_transfer' => 'Bank transfer',
        'other' => 'Other',
    ];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    protected function mutableAttributes(): array
    {
        return ['status', 'payout_method', 'payout_reference', 'rejection_reason', 'decided_at', 'decided_by'];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
