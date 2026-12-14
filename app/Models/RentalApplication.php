<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A rental application.  [WP-58, D-30]
 *
 * Every write goes through ApplicationService (I-11); nothing here is mass
 * assignable, so a controller cannot pour a request into it by accident.
 *
 * **Encrypted at the application layer.** `answers` and `ssn` are ciphertext in
 * the database and in every backup, decrypted only in memory under APP_KEY.
 * They are also `$hidden`, so serialising a model — into an Inertia prop, a
 * JSON response, an audit row built carelessly from toArray() — cannot carry
 * them by default. Anything that shows them does so field by field, on purpose.
 */
class RentalApplication extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /**
     * The six steps, in the order an applicant meets them. Keys are the URL segments.
     *
     * Documents are a step of their own (AC-APP-15), after Section 8 so the
     * voucher upload is offered only to somebody who said they hold one.
     */
    public const STEPS = [
        'personal' => 'Personal information',
        'employment' => 'Employment & income',
        'rental-history' => 'Rental history',
        'section-8' => 'Section 8',
        'documents' => 'Documents',
        'review' => 'Review & submit',
    ];

    protected $guarded = ['*'];

    protected $hidden = ['answers', 'ssn', 'resume_token_hash'];

    protected function casts(): array
    {
        return [
            'answers' => 'encrypted:array',
            'ssn' => 'encrypted',
            'desired_move_in' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'decided_at' => 'datetime',
            'completed_steps' => 'integer',
        ];
    }

    /** @return HasMany<RentalApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(RentalApplicationDocument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    /** [WP-61] The affiliate referral credited with this application, if any. */
    public function affiliateReferral(): HasOne
    {
        return $this->hasOne(AffiliateReferral::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** 1-based position of a step, or null for an unknown one. */
    public static function stepNumber(string $step): ?int
    {
        $index = array_search($step, array_keys(self::STEPS), true);

        return $index === false ? null : $index + 1;
    }

    /** The answers as a plain array, never null. */
    public function answerSet(): array
    {
        return $this->answers ?? [];
    }

    /** "•••-••-1234", or a dash when none was given. */
    public function maskedSsn(): string
    {
        return $this->ssn_last4 ? '•••-••-'.$this->ssn_last4 : '—';
    }

    public function isEditableByApplicant(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }
}
