<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Affiliate sign-up and approval.  [WP-60, D-37]
 *
 * WP-59's `active` flag becomes a status, because an affiliate now has a life
 * before approval: they register themselves and wait for the office. Active
 * maps to approved, inactive to suspended.
 *
 * The commission rate is integer basis points (I-10: no float near money).
 * 5000 is 50%.
 */
return new class extends Migration
{
    private const SETTINGS = [
        ['affiliates.registration_open', 'true', 'bool',
            'WP-60. Whether /affiliate-program takes new affiliate sign-ups. Off shows a closed page.'],
        ['affiliates.minimum_withdrawal', '50.00', 'string',
            'WP-62, D-37. Smallest withdrawal an affiliate may request. Default to be confirmed by the client.'],
        ['affiliates.referral_cookie_days', '30', 'int',
            'WP-61. Days a referral link keeps crediting the affiliate in the applicant\'s browser.'],
    ];

    public function up(): void
    {
        Schema::table('affiliates', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'suspended'])
                ->default('pending')->after('notes');
            $table->enum('source', ['admin', 'self'])->default('admin')->after('status');
            $table->unsignedInteger('commission_rate_bps')->nullable()->after('source');
            $table->char('referral_code', 8)->nullable()->unique()->after('commission_rate_bps');
            $table->text('signup_note')->nullable()->after('referral_code');
            $table->string('rejection_reason', 500)->nullable()->after('signup_note');
            $table->timestamp('reviewed_at')->nullable()->after('rejection_reason');
            $table->foreignId('reviewed_by')->nullable()->after('reviewed_at')
                ->constrained('users')->nullOnDelete();
            $table->index('status');
        });

        DB::table('affiliates')->where('active', true)->update(['status' => 'approved']);
        DB::table('affiliates')->where('active', false)->update(['status' => 'suspended']);

        // Affiliates added under WP-59 were already accepted by the office, so
        // they get a referral code now, as an approval would have given them.
        // Their rate stays empty until the office sets one; nothing is earned
        // without it. Same alphabet as AffiliateService (no 0/O, 1/I), inlined
        // so this migration never depends on code that may change.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        DB::table('affiliates')->whereNull('referral_code')->orderBy('id')->pluck('id')
            ->each(function (int $id) use ($alphabet) {
                do {
                    $code = '';
                    for ($i = 0; $i < 8; $i++) {
                        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                    }
                } while (DB::table('affiliates')->where('referral_code', $code)->exists());

                DB::table('affiliates')->where('id', $id)->update(['referral_code' => $code]);
            });

        Schema::table('affiliates', function (Blueprint $table) {
            $table->dropIndex(['active']);
            $table->dropColumn('active');
        });

        foreach (self::SETTINGS as [$key, $value, $type, $description]) {
            DB::table('settings')->insertOrIgnore([
                'key' => $key,
                'value' => $value,
                'type' => $type,
                'description' => $description,
                'is_gated' => false,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('affiliates', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('notes');
            $table->index('active');
        });

        DB::table('affiliates')->update([
            'active' => DB::raw("CASE WHEN status = 'approved' THEN 1 ELSE 0 END"),
        ]);

        Schema::table('affiliates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['status']);
            $table->dropUnique(['referral_code']);
            $table->dropColumn([
                'status', 'source', 'commission_rate_bps', 'referral_code',
                'signup_note', 'rejection_reason', 'reviewed_at',
            ]);
        });

        DB::table('settings')->whereIn('key', array_column(self::SETTINGS, 0))->delete();
    }
};
