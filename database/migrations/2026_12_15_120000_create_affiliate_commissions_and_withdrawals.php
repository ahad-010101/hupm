<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an affiliate earns and what they draw.  [WP-62, D-37]
 *
 * No balance column (I-1): what an affiliate can withdraw is
 * SUM(approved commissions) − SUM(requested and paid withdrawals), computed at
 * read time by EarningsCalculator.
 *
 * Commission rows are immutable except their status (I-3 by analogy): the
 * base, the rate and the amount are copied on at creation so that a later
 * change of the affiliate's rate, or of the lease's rent, never rewrites what
 * was earned.
 *
 * Withdrawals hold no bank details (I-5). The office pays outside HUPM and
 * records only how (check, Zelle, transfer) and a short reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->restrictOnDelete();
            // One commission per referred client, ever: a second lease for the
            // same person earns nothing more.
            $table->foreignId('affiliate_referral_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('lease_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('base_amount', 10, 2);
            $table->unsignedInteger('rate_bps');
            $table->decimal('amount', 10, 2);
            $table->enum('status', ['pending', 'approved', 'void'])->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['affiliate_id', 'status']);
        });

        Schema::create('affiliate_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->enum('status', ['requested', 'paid', 'rejected', 'cancelled'])->default('requested');
            $table->timestamp('requested_at');
            $table->enum('payout_method', ['check', 'zelle', 'bank_transfer', 'other'])->nullable();
            // A check number or a confirmation code. Validation refuses any
            // run of nine or more digits so an account number cannot land here.
            $table->string('payout_reference', 60)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['affiliate_id', 'status']);
            $table->index(['status', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_withdrawals');
        Schema::dropIfExists('affiliate_commissions');
    }
};
