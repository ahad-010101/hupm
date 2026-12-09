<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Text message consent records.  [D-35]
 *
 * One row per agreement given on the public /sms page. Carriers reviewing the
 * client's SMS registration (TCR) ask for proof of opt-in, so each row keeps
 * the exact wording the person agreed to, its version, when, and from where.
 *
 * Append-only: the model refuses updates and deletes. An opt-out is a STOP
 * reply handled by the messaging provider, not an edit here — this table is
 * the history of what was agreed, and history is not rewritten.
 *
 * No message content and nothing about a tenancy: a name, a number and the
 * consent. HUPM still sends no SMS (CLAUDE.md, "Not being built").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_consents', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            // E.164, +1 and ten digits. Normalised on the way in so the office
            // can search for a number however the person typed it.
            $table->string('phone', 16)->index();
            $table->text('consent_text');
            $table->string('consent_version', 20);
            $table->string('source', 20);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('consented_at')->index();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_consents');
    }
};
