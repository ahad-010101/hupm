<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An outside party with its own login.  [WP-59, D-36]
 *
 * What an affiliate is for is still open (D-36). Until a later work package
 * says otherwise it can see its own record and nothing else.
 */
class Affiliate extends Model
{
    protected $fillable = [
        'name',
        'company',
        'phone',
        'email',
        'notes',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /** Its login, if it has been invited. At most one, like vendors. */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** A record with a login is not deleted; the account is suspended instead. */
    public function isDeletable(): bool
    {
        return ! $this->user()->exists();
    }
}
