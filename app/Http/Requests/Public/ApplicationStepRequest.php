<?php

namespace App\Http\Requests\Public;

use App\Domain\Applications\ApplicationFileStore;
use App\Domain\Applications\ApplicationService;
use App\Http\Requests\BaseFormRequest;
use App\Models\RentalApplication;
use Illuminate\Validation\Validator;

/**
 * Shared ground for the five application steps.  [WP-58]
 *
 * Anyone may post these, so they assume nothing. Two rules matter beyond the
 * field validation in each subclass:
 *
 * **Nothing sensitive is flashed.** On a validation failure Laravel puts the
 * submitted input into the session so the form can refill — and sessions are a
 * plaintext database table here (SESSION_ENCRYPT=false). A mistyped ZIP code
 * must not write somebody's Social Security number or date of birth into
 * `sessions`. Those two fields are re-typed instead, and the form says so.
 * The list that enforces this is `dontFlash()` in bootstrap/app.php — **not**
 * a `$dontFlash` property here, which looks like protection and does nothing:
 * the exception handler builds the redirect from its own list. AC-APP-06 is the
 * test that found that out.
 *
 * **Every rejection lands on a named step,** never back(), which follows the
 * Referer header and sends a phone that strips it to the home page with its
 * errors in a session it never sees.
 */
abstract class ApplicationStepRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The applicant's draft, from their cookie. Null when there is none. */
    protected function draft(): ?RentalApplication
    {
        return app(ApplicationService::class)->findDraft($this->cookie(ApplicationService::COOKIE));
    }

    /** A single-file upload rule. */
    protected function fileRule(): array
    {
        return [
            'nullable',
            'file',
            'max:'.intdiv(ApplicationFileStore::MAX_BYTES, 1024),
            'mimes:pdf,jpg,jpeg,png',
        ];
    }

    /** Require a document of this kind unless one is already on the application. */
    protected function requireUpload(Validator $validator, string $field, string $kind, string $message): void
    {
        $draft = $this->draft();

        $alreadyHave = $draft !== null && app(ApplicationService::class)->hasDocument($draft, $kind);
        $uploading = $this->hasFile($field) || (is_array($this->file($field)) && count(array_filter((array) $this->file($field))) > 0);

        if (! $alreadyHave && ! $uploading) {
            $validator->errors()->add($field, $message);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $types = 'Upload a PDF, JPG or PNG. On an iPhone, choose "Most Compatible" under Settings → Camera → Formats, or take a screenshot of the photo.';

        return [
            '*.mimes' => $types,
            '*.*.mimes' => $types,
            '*.max' => 'That file is over 10 MB. Try a smaller photo, or scan fewer pages into the PDF.',
            '*.*.max' => 'One of those files is over 10 MB. Try a smaller photo, or scan fewer pages into the PDF.',
            '*.required' => 'Please fill this in.',
            '*.required_if' => 'Please fill this in.',
            '*.email' => 'Enter an email address we can reach you at.',
            '*.date' => 'Enter a date.',
            '*.decimal' => 'Enter an amount in dollars and cents, such as 1250.00.',
            '*.numeric' => 'Enter an amount in dollars and cents, such as 1250.00.',
            '*.accepted' => 'Please tick this box to continue.',
        ];
    }
}
