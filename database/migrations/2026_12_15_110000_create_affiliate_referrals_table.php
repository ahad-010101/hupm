<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An affiliate's clients: the renters they refer.  [WP-61, D-37]
 *
 * Added by hand (name and contact, before the person applies), created by the
 * referral link when someone applies through it, or set by the admin. At most
 * one referral per application, enforced here: the first match wins and only
 * the admin moves it.
 *
 * The client's progress is not stored. It is read from the application at
 * display time, so it cannot drift from the application's own status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->enum('source', ['manual', 'link', 'admin']);
            $table->foreignId('rental_application_id')->nullable()->unique()
                ->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['affiliate_id', 'created_at']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_referrals');
    }
};
