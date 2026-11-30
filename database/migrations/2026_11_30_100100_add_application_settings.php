<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The two decisions WP-58 cannot make for the client.  [WP-58]
 *
 * A migration as well as a seeder row, because an already-deployed database is
 * migrated and never re-seeded — a row added only to the seeder would silently
 * escape the go-live register (the reasoning in the WP-47 eCheck migration).
 *
 * Both are gated: WP-35 cannot complete while either is unconfirmed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            [
                'key' => 'applications.enabled',
                'value' => 'false',
                'type' => 'bool',
                'description' => 'WP-58. Whether /apply takes applications. Ships off: asking a stranger for '
                    .'a Social Security number with no published privacy notice is not defensible, and '
                    .'/privacy says "not published yet" until the client supplies it.',
                'is_gated' => true,
                'updated_at' => now(),
            ],
            [
                'key' => 'applications.retention_days',
                'value' => '',
                'type' => 'string',
                'description' => 'WP-58. Days a declined or withdrawn application, and its uploaded ID, SSN '
                    .'card and pay stubs, are kept before deletion. Blank means never (client decision, '
                    .'2026-11-30). An attorney may set a period; it is then a configuration change.',
                'is_gated' => true,
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', ['applications.enabled', 'applications.retention_days'])->delete();
    }
};
