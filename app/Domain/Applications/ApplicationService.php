<?php

namespace App\Domain\Applications;

use App\Domain\Affiliates\CommissionService;
use App\Domain\Notifications\NotificationService;
use App\Domain\Notifications\NotificationTemplate;
use App\Mail\ApplicationSubmittedMail;
use App\Models\RentalApplication;
use App\Models\RentalApplicationDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ApplicationCertification;
use App\Support\AuditLogger;
use App\Support\BusinessCalendar;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Rental applications, start to finish.  [WP-58, reverses NG-7]
 *
 * The only class that writes `rental_applications` and its documents (I-11).
 * Controllers validate and delegate; the rules — what order steps happen in,
 * which documents are required, who may move an application from one state to
 * another — exist here once.
 *
 * **What never leaves this class in an audit row:** answers, the SSN, a date of
 * birth, an address. Audit carries the reference number and the fact of the
 * event. The audit table is plaintext and kept indefinitely; it is exactly the
 * wrong place for what the encrypted columns exist to protect.
 */
class ApplicationService
{
    /** Cookie name holding the resume token. Encrypted by the public middleware group. */
    public const COOKIE = 'hupm_application';

    /** A week to come back and finish. Long enough to find a pay stub, short enough to forget. */
    public const COOKIE_MINUTES = 60 * 24 * 7;

    /** The documents a submitted application must carry. */
    public const REQUIRED_DOCUMENTS = ['photo_id', 'ssn_card', 'income'];

    /** What to say when a required document is still missing, keyed by kind. */
    public const MISSING_DOCUMENT_MESSAGES = [
        'photo_id' => 'Please upload a photo of your ID.',
        'ssn_card' => 'Please upload a photo of your Social Security card.',
        'income' => 'Please upload proof of income — recent pay stubs, a benefits letter, or a letter from your employer.',
    ];

    /** How many files of each kind one application may carry. */
    public const KIND_LIMITS = [
        'photo_id' => 2,
        'ssn_card' => 2,
        'income' => 6,
        'voucher' => 2,
        'other' => 3,
    ];

    /** Who may move an application where. Approved, declined and withdrawn are final. */
    private const TRANSITIONS = [
        RentalApplication::STATUS_SUBMITTED => [
            RentalApplication::STATUS_UNDER_REVIEW,
            RentalApplication::STATUS_APPROVED,
            RentalApplication::STATUS_DECLINED,
            RentalApplication::STATUS_WITHDRAWN,
        ],
        RentalApplication::STATUS_UNDER_REVIEW => [
            RentalApplication::STATUS_APPROVED,
            RentalApplication::STATUS_DECLINED,
            RentalApplication::STATUS_WITHDRAWN,
        ],
    ];

    public function __construct(
        private readonly ApplicationFileStore $files,
        private readonly ApplicationReferenceGenerator $references,
        private readonly ApplicationCertification $certification,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly Settings $settings,
        private readonly BusinessCalendar $calendar,
        private readonly CommissionService $commissions,
    ) {}

    public function isOpen(): bool
    {
        return $this->settings->bool('applications.enabled', false);
    }

    /**
     * A new, empty draft, and the token that reaches it.
     *
     * The token goes into the applicant's cookie; only its hash is stored, so a
     * read of the database cannot be turned into a way into somebody's form.
     *
     * @return array{0: RentalApplication, 1: string}
     */
    public function startDraft(): array
    {
        $token = Str::random(64);

        $application = new RentalApplication;
        $application->forceFill([
            'status' => RentalApplication::STATUS_DRAFT,
            'resume_token_hash' => hash('sha256', $token),
            'completed_steps' => 0,
        ])->save();

        return [$application, $token];
    }

    /** The draft behind a cookie token, or null. Never a submitted application. */
    public function findDraft(?string $token): ?RentalApplication
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        return RentalApplication::query()
            ->where('resume_token_hash', hash('sha256', $token))
            ->where('status', RentalApplication::STATUS_DRAFT)
            ->first();
    }

    /** May the applicant open this step yet? No skipping ahead past one unfinished. */
    public function canOpen(RentalApplication $application, string $step): bool
    {
        $number = RentalApplication::stepNumber($step);

        return $number !== null && $number <= $application->completed_steps + 1;
    }

    /** The first step not yet completed — where somebody returning is sent. */
    public function nextStep(RentalApplication $application): string
    {
        $keys = array_keys(RentalApplication::STEPS);

        return $keys[min($application->completed_steps, count($keys) - 1)];
    }

    /** The documents already uploaded, by kind, for the step screens to show. */
    public function documentsByKind(RentalApplication $application): array
    {
        return $application->documents()
            ->orderBy('id')
            ->get(['id', 'kind', 'original_name', 'size_bytes'])
            ->groupBy('kind')
            ->map(fn ($docs) => $docs->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->original_name,
                'size' => $d->size_bytes,
            ])->all())
            ->all();
    }

    public function hasDocument(RentalApplication $application, string $kind): bool
    {
        return $application->documents()->where('kind', $kind)->exists();
    }

    /**
     * Save one step.
     *
     * $plain are the columns kept in the clear; $answers merge into the
     * encrypted blob under the step's key. Files go through saveDocuments(),
     * not here — the text steps carry none since AC-APP-15.
     *
     * @param  array<string, mixed>  $plain
     * @param  array<string, mixed>  $answers
     *
     * @throws InvalidArgumentException with a message fit to show the applicant
     */
    public function saveStep(
        RentalApplication $application,
        string $step,
        array $plain,
        array $answers,
        ?string $ssn = null,
    ): void {
        $this->assertDraft($application);

        if (in_array($step, ['documents', 'review'], true) || ! $this->canOpen($application, $step)) {
            throw new InvalidArgumentException('Please finish the earlier steps first.');
        }

        DB::transaction(function () use ($application, $step, $plain, $answers, $ssn) {
            $stored = $application->answerSet();
            $stored[$step] = $answers;

            $fill = $plain + ['answers' => $stored];

            if ($ssn !== null && $ssn !== '') {
                $digits = preg_replace('/\D/', '', $ssn);
                $fill['ssn'] = substr($digits, 0, 3).'-'.substr($digits, 3, 2).'-'.substr($digits, 5, 4);
                $fill['ssn_last4'] = substr($digits, -4);
            }

            $fill['completed_steps'] = max($application->completed_steps, RentalApplication::stepNumber($step));

            $application->forceFill($fill)->save();
        });
    }

    /**
     * The Documents step (AC-APP-15): store every acceptable file, keep going
     * past the ones that are not.
     *
     * Each file is judged and stored on its own. One HEIC photo or one oversize
     * scan must not throw away the three pay stubs chosen alongside it — a
     * browser never refills a file input, so a rejected post costs the
     * applicant every file they picked, and on a phone that is the step people
     * give up on. Whatever passed is saved and shows with a tick; the errors
     * name only the files to choose again.
     *
     * The step counts as complete only when nothing was refused and every
     * required kind is on the application.
     *
     * @param  array<string, UploadedFile|list<UploadedFile>|null>  $uploads  kind => file(s)
     * @return array<string, string> field => message; empty when the step is done
     *
     * @throws InvalidArgumentException when the step cannot be opened yet
     */
    public function saveDocuments(RentalApplication $application, array $uploads): array
    {
        $this->assertDraft($application);

        if (! $this->canOpen($application, 'documents')) {
            throw new InvalidArgumentException('Please finish the earlier steps first.');
        }

        $errors = [];
        $total = $application->documents()->count();

        foreach ($uploads as $kind => $files) {
            if (! array_key_exists($kind, self::KIND_LIMITS)) {
                continue;
            }

            $ofKind = $application->documents()->where('kind', $kind)->count();

            foreach (is_array($files) ? $files : [$files] as $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $name = $file->getClientOriginalName();

                if (! $file->isValid()) {
                    $errors[$kind] = "{$name} did not finish uploading. Please choose it again, or try a smaller copy.";

                    continue;
                }

                if ($ofKind >= self::KIND_LIMITS[$kind]) {
                    $errors[$kind] = sprintf(
                        '%s was not added: this section takes up to %d files. Combine pages into one PDF where you can.',
                        $name,
                        self::KIND_LIMITS[$kind],
                    );

                    continue;
                }

                if ($total >= ApplicationFileStore::MAX_FILES_PER_APPLICATION) {
                    $errors[$kind] = sprintf(
                        '%s was not added: an application can carry %d files at most.',
                        $name,
                        ApplicationFileStore::MAX_FILES_PER_APPLICATION,
                    );

                    continue;
                }

                try {
                    DB::transaction(fn () => $this->files->store($application, $kind, $file));
                    $ofKind++;
                    $total++;
                } catch (InvalidArgumentException $e) {
                    $message = $e->getMessage();
                    $errors[$kind] = str_contains($message, $name) ? $message : "{$name}: {$message}";
                }
            }
        }

        foreach (self::REQUIRED_DOCUMENTS as $kind) {
            if (! isset($errors[$kind]) && ! $this->hasDocument($application, $kind)) {
                $errors[$kind] = self::MISSING_DOCUMENT_MESSAGES[$kind];
            }
        }

        if ($errors === []) {
            $application->forceFill([
                'completed_steps' => max($application->completed_steps, RentalApplication::stepNumber('documents')),
            ])->save();
        }

        return $errors;
    }

    /** An applicant removing a file they uploaded by mistake, while still a draft. */
    public function removeDocument(RentalApplication $application, int $documentId): void
    {
        $this->assertDraft($application);

        $document = $application->documents()->whereKey($documentId)->first();

        if ($document) {
            $this->files->delete($document);
        }
    }

    /**
     * Sign and submit.
     *
     * @throws InvalidArgumentException naming what is still missing
     */
    public function submit(
        RentalApplication $application,
        string $typedSignature,
        array $referral,
        string $ip,
        string $userAgent,
    ): RentalApplication {
        $this->assertDraft($application);

        if ($application->completed_steps < RentalApplication::stepNumber('documents')) {
            throw new InvalidArgumentException('Please complete every step before signing.');
        }

        foreach (self::REQUIRED_DOCUMENTS as $kind) {
            if (! $this->hasDocument($application, $kind)) {
                throw new InvalidArgumentException(sprintf(
                    'Please upload your %s before submitting.',
                    strtolower(RentalApplicationDocument::KINDS[$kind]),
                ));
            }
        }

        if ($this->normaliseName($typedSignature) !== $this->normaliseName((string) $application->applicant_name)) {
            throw new InvalidArgumentException(
                'Type your full legal name exactly as you entered it on the first step: '
                .$application->applicant_name.'.'
            );
        }

        DB::transaction(function () use ($application, $typedSignature, $referral, $ip, $userAgent) {
            $answers = $application->answerSet();
            $answers['review'] = ['referral_name' => $referral['name'] ?? null];

            $application->forceFill([
                'reference' => $this->references->next(),
                'status' => RentalApplication::STATUS_SUBMITTED,
                'referral_source' => $referral['source'] ?? null,
                'answers' => $answers,
                'completed_steps' => count(RentalApplication::STEPS),
                'typed_signature' => trim($typedSignature),
                'certification_version' => $this->certification->version(),
                'certification_sha256' => $this->certification->hashFor(),
                'signed_ip' => substr($ip, 0, 45),
                'signed_user_agent' => substr($userAgent, 0, 255),
                'submitted_at' => now(),
                // The token is spent. Rotating the hash means the cookie in the
                // applicant's browser no longer reaches the record at all.
                'resume_token_hash' => hash('sha256', Str::random(64)),
            ])->save();

            $this->audit->record('application.submitted', $application, [
                'reference' => $application->reference,
                'by' => 'applicant',
            ]);
        });

        // Outside the transaction, as everywhere else (ArrangementService): a
        // mail provider hiccup must not undo an application somebody just signed.
        $this->notifyOnSubmission($application);

        return $application;
    }

    public function beginReview(RentalApplication $application, User $actor): void
    {
        $this->transition($application, RentalApplication::STATUS_UNDER_REVIEW, $actor, null, 'application.review_started');
    }

    public function approve(RentalApplication $application, User $actor): void
    {
        $this->transition($application, RentalApplication::STATUS_APPROVED, $actor, null, 'application.approved');
    }

    public function decline(RentalApplication $application, User $actor, string $reason): void
    {
        $this->transition($application, RentalApplication::STATUS_DECLINED, $actor, $reason, 'application.declined');
    }

    public function withdraw(RentalApplication $application, User $actor, string $reason): void
    {
        $this->transition($application, RentalApplication::STATUS_WITHDRAWN, $actor, $reason, 'application.withdrawn');
    }

    /**
     * The full Social Security number, for one person, once, on the record.
     *
     * Returned to the caller rather than put anywhere it would persist: not a
     * flash message, not a page prop, not a log.
     */
    public function revealSsn(RentalApplication $application, User $actor): ?string
    {
        $this->audit->record('application.ssn.revealed', $application, [
            'reference' => $application->reference,
        ]);

        return $application->ssn;
    }

    public function recordDocumentViewed(RentalApplication $application, int $documentId): void
    {
        $this->audit->record('application.document.downloaded', $application, [
            'reference' => $application->reference,
            'document_id' => $documentId,
        ]);
    }

    /** The office downloaded the whole application (AC-APP-17). Reference only. */
    public function recordDownloaded(RentalApplication $application): void
    {
        $this->audit->record('application.downloaded', $application, [
            'reference' => $application->reference,
        ]);
    }

    /** Link the tenant record an approved application became. */
    public function linkTenant(RentalApplication $application, Tenant $tenant): void
    {
        if ($application->status !== RentalApplication::STATUS_APPROVED) {
            throw new InvalidArgumentException('Only an approved application can become a tenant.');
        }

        $application->forceFill(['tenant_id' => $tenant->id])->save();

        $this->audit->record('application.converted', $application, [
            'reference' => $application->reference,
            'tenant_id' => $tenant->id,
        ]);

        // [WP-62] If the lease came first, the referring affiliate earns now.
        $this->commissions->earnFor($tenant);
    }

    /**
     * Delete an application and every file it carried. Irreversible.
     *
     * The audit row keeps the reference and that it was deleted, and nothing
     * else — the point of deleting is that the rest is gone.
     */
    public function destroy(RentalApplication $application, ?User $actor, string $why): void
    {
        $reference = $application->reference;

        DB::transaction(function () use ($application) {
            $this->files->purge($application);
            $application->delete();
        });

        $this->audit->record('application.deleted', null, [
            'reference' => $reference,
            'why' => $why,
            'by' => $actor ? 'admin' : 'retention',
        ]);
    }

    private function transition(
        RentalApplication $application,
        string $to,
        User $actor,
        ?string $reason,
        string $action,
    ): void {
        if (! in_array($to, self::TRANSITIONS[$application->status] ?? [], true)) {
            throw new InvalidArgumentException(sprintf(
                'An application that is %s cannot be marked %s.',
                str_replace('_', ' ', $application->status),
                str_replace('_', ' ', $to),
            ));
        }

        if (in_array($to, [RentalApplication::STATUS_DECLINED, RentalApplication::STATUS_WITHDRAWN], true)
            && trim((string) $reason) === '') {
            throw new InvalidArgumentException('Recording this needs a reason. It goes on the application.');
        }

        DB::transaction(function () use ($application, $to, $actor, $reason, $action) {
            $fill = ['status' => $to];

            if ($to === RentalApplication::STATUS_UNDER_REVIEW) {
                $fill['reviewed_by_user_id'] = $actor->id;
                $fill['reviewed_at'] = now();
            } else {
                $fill['reviewed_by_user_id'] = $application->reviewed_by_user_id ?? $actor->id;
                $fill['reviewed_at'] = $application->reviewed_at ?? now();
                $fill['decided_at'] = now();
                $fill['decision_reason'] = $reason !== null ? trim($reason) : null;
            }

            $application->forceFill($fill)->save();

            $this->audit->record($action, $application, array_filter([
                'reference' => $application->reference,
                'reason' => $reason !== null ? trim($reason) : null,
            ]));
        });
    }

    private function notifyOnSubmission(RentalApplication $application): void
    {
        $this->notifications->send(
            NotificationTemplate::ApplicationReceived,
            $application->email,
            [
                'name' => $application->answerSet()['personal']['first_name'] ?? $application->applicant_name,
                'reference' => $application->reference,
                'phone' => $this->settings->string('company.phone'),
            ],
        );

        $office = trim($this->settings->string('company.email'));

        if ($office === '') {
            return;
        }

        try {
            Mail::to($office)->send(new ApplicationSubmittedMail(
                reference: (string) $application->reference,
                applicantName: (string) $application->applicant_name,
                property: (string) $application->property_choice,
                submittedAt: $this->calendar->now()->format('j F Y, g:ia'),
                url: url("/admin/applications/{$application->id}"),
            ));
        } catch (Throwable $e) {
            // The application is saved and on the dashboard either way. The log
            // gets the reference and the class of failure, never who applied.
            Log::warning('Office notification for a rental application could not be sent.', [
                'reference' => $application->reference,
                'error' => $e::class,
            ]);
        }
    }

    private function assertDraft(RentalApplication $application): void
    {
        if (! $application->isEditableByApplicant()) {
            throw new InvalidArgumentException('This application has already been submitted.');
        }
    }

    private function normaliseName(string $name): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim($name)));
    }
}
