<?php

namespace App\Models;

use App\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Proof that somebody agreed to receive text messages.  [D-35]
 *
 * Written only by {@see \App\Domain\Notifications\SmsConsentService}.
 * Immutable: a consent record is evidence, and evidence is not edited.
 */
class SmsConsent extends Model
{
    use Immutable;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'consented_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
