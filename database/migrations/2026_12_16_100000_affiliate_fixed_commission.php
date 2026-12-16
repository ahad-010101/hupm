<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A referral earns a fixed amount, not a percentage of rent.  [WP-63, D-38]
 *
 * The client decided (16 Dec 2026) that a referral pays a flat fee, $250.00 by
 * default, which the office can change for each affiliate. The percentage
 * machinery goes: an affiliate holds an amount, and a commission records only
 * what it pays.
 *
 * Every affiliate already past review gets the default, so nobody is left
 * earning nothing; the office can change it on their page. A pending sign-up
 * gets its amount when it is approved.
 *
 * The rollback restores the columns but not the rates that were in them.
 */
return new class extends Migration
{
    private const DEFAULT = '250.00';

    public function up(): void
    {
        Schema::table('affiliates', function (Blueprint $table) {
            $table->decimal('commission_amount', 10, 2)->nullable()->after('source');
        });

        DB::table('affiliates')
            ->whereIn('status', ['approved', 'suspended'])
            ->update(['commission_amount' => self::DEFAULT]);

        Schema::table('affiliates', function (Blueprint $table) {
            $table->dropColumn('commission_rate_bps');
        });

        Schema::table('affiliate_commissions', function (Blueprint $table) {
            $table->dropColumn(['base_amount', 'rate_bps']);
        });

        DB::table('settings')->insertOrIgnore([
            'key' => 'affiliates.default_commission',
            'value' => self::DEFAULT,
            'type' => 'string',
            'description' => 'WP-63, D-38. The fixed amount a referral pays, offered when an affiliate is approved. The office can set a different amount for each affiliate.',
            'is_gated' => false,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'affiliates.default_commission')->delete();

        Schema::table('affiliate_commissions', function (Blueprint $table) {
            $table->decimal('base_amount', 10, 2)->nullable()->after('lease_id');
            $table->unsignedInteger('rate_bps')->nullable()->after('base_amount');
        });

        Schema::table('affiliates', function (Blueprint $table) {
            $table->unsignedInteger('commission_rate_bps')->nullable()->after('source');
        });

        Schema::table('affiliates', function (Blueprint $table) {
            $table->dropColumn('commission_amount');
        });
    }
};
