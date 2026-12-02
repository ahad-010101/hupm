<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Month-to-month charging after a lease expires.  [D-33]
 *
 * An active lease past its expiration date now keeps posting rent until an
 * admin ends it. This setting is the first month that applies to, so periods
 * missed before the rule existed are skipped rather than billed all at once.
 *
 * Blank by default: a new installation charges every month since expiry,
 * still floored by `charges.post_from_period`. Production is set to 2026-12
 * at deploy, the month the client chose to start from.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key' => 'charges.holdover_from_period',
            'value' => '',
            'type' => 'string',
            'description' => 'D-33. First month an active lease past its expiration date is charged '
                .'month to month; earlier months are skipped, not back-posted. Blank charges every '
                .'month since expiry.',
            'is_gated' => false,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'charges.holdover_from_period')->delete();
    }
};
