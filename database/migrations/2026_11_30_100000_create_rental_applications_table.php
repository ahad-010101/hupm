<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online rental applications.  [WP-58, reverses NG-7]
 *
 * Deliberately NOT a tenant. `tenants.status` is `active | former`, and an
 * applicant is neither — most applicants never become residents, and putting
 * them in the tenant table would make every query over residents start with
 * "and is not merely an applicant". An approved application becomes a tenant
 * by an admin pressing a button, which prefills the ordinary tenant form.
 *
 * **What is plaintext and why.** Only what the admin list must show or search:
 * the reference, the name, the contact details a person would phone, the
 * property asked about, and a few statuses. Everything else a stranger told us
 * about themselves — date of birth, address history, employer, income,
 * landlords, household — is in `answers`, encrypted as one blob (D-30). The
 * database is not encrypted at rest on shared hosting (R-12), so the
 * application layer does it, under APP_KEY.
 *
 * The SSN is its own encrypted column, with the last four digits beside it in
 * plaintext so the admin list can identify a person without anybody ever
 * decrypting the full number just to look at a screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_applications', function (Blueprint $table) {
            $table->id();

            // APP-1001. Null while a draft: a reference number is handed out on
            // submission, so abandoned drafts never consume one and the
            // sequence reads as the count of real applications.
            $table->string('reference', 20)->nullable()->unique();

            $table->enum('status', ['draft', 'submitted', 'under_review', 'approved', 'declined', 'withdrawn'])
                ->default('draft');

            // The furthest step completed, 0 to 5. Drives where the applicant
            // is sent back to after a timeout, and stops a skipped step.
            $table->unsignedTinyInteger('completed_steps')->default(0);

            // SHA-256 of the resume token held in the applicant's cookie. The
            // token itself is never stored, so a database read does not hand
            // somebody a way into another person's half-finished application.
            $table->char('resume_token_hash', 64)->unique();

            $table->string('property_choice', 200)->nullable();
            $table->date('desired_move_in')->nullable();

            $table->string('applicant_name', 200)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();

            $table->enum('section8_status', ['yes', 'no', 'pending'])->nullable();
            $table->string('referral_source', 60)->nullable();

            // D-30. Ciphertext, so TEXT: an encrypted payload is several times
            // the length of what it protects.
            $table->text('answers')->nullable();
            $table->text('ssn')->nullable();
            $table->char('ssn_last4', 4)->nullable();

            // The certification, as signed. The version and hash say exactly
            // which wording was on screen (the ElectronicRecordsConsent model).
            $table->string('typed_signature', 200)->nullable();
            $table->string('certification_version', 10)->nullable();
            $table->char('certification_sha256', 64)->nullable();
            $table->string('signed_ip', 45)->nullable();
            $table->string('signed_user_agent', 255)->nullable();
            $table->timestamp('submitted_at')->nullable();

            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamp('decided_at')->nullable();

            // Set when an approved application becomes a tenant record.
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();

            $table->index(['status', 'submitted_at']);
            $table->index('updated_at');
        });

        Schema::create('rental_application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_application_id')->constrained()->cascadeOnDelete();
            $table->enum('kind', ['photo_id', 'ssn_card', 'income', 'voucher', 'other']);

            // Display only. The applicant's filename never becomes a path.
            $table->string('original_name', 255);

            // applications/{id}/{uuid}.bin — the contents are encrypted, so the
            // extension says nothing about them and should not pretend to.
            $table->string('stored_path', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');

            // Of the plaintext, so the file can be proven unchanged after it is
            // decrypted for viewing.
            $table->char('sha256', 64);

            $table->timestamp('created_at')->useCurrent();

            $table->index(['rental_application_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_application_documents');
        Schema::dropIfExists('rental_applications');
    }
};
