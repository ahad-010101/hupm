<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file an applicant uploaded.  [WP-58, D-30]
 *
 * The bytes on disk are encrypted; this row is where to find them and how to
 * prove they come back unchanged (`sha256` is of the plaintext).
 */
class RentalApplicationDocument extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = [
        'photo_id' => 'Photo ID',
        'ssn_card' => 'Social Security card',
        'income' => 'Proof of income',
        'voucher' => 'Housing voucher',
        'other' => 'Other supporting document',
    ];

    protected $guarded = ['*'];

    protected $hidden = ['stored_path'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    /** @return BelongsTo<RentalApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(RentalApplication::class, 'rental_application_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
