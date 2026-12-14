<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Affiliates: an outside party with its own login.  [WP-59, D-36]
 *
 * Same shape as housing authorities and vendors (2026_09_05_100000): one
 * record, at most one login bound to it through a single column on users.
 * What an affiliate can do is still open (D-36); this is the groundwork.
 *
 * No soft deletes: DB §A4 allows them on tenants and vendors only. An
 * affiliate that stops working with the office is marked inactive.
 */
return new class extends Migration
{
    private const OLD = "'admin','tenant','owner','housing_authority','vendor'";

    private const NEW = "'admin','tenant','owner','housing_authority','vendor','affiliate'";

    public function up(): void
    {
        Schema::create('affiliates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('company', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index('active');
        });

        DB::statement('ALTER TABLE users MODIFY COLUMN role ENUM('.self::NEW.") NOT NULL DEFAULT 'tenant'");

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('affiliate_id')->nullable()->after('vendor_id')
                ->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Narrowing is not additive: MySQL coerces any row using a removed
        // value to ''. Refuse rather than silently orphaning a login.
        $inUse = DB::table('users')->where('role', 'affiliate')->count();

        if ($inUse > 0) {
            throw new RuntimeException(
                "Cannot roll back: {$inUse} accounts use the affiliate role. Remove or re-role them first."
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('affiliate_id');
        });

        DB::statement('ALTER TABLE users MODIFY COLUMN role ENUM('.self::OLD.") NOT NULL DEFAULT 'tenant'");

        Schema::dropIfExists('affiliates');
    }
};
