<?php

namespace App\Http\Requests\Public;

use App\Domain\Applications\ApplicationService;
use App\Http\Requests\BaseFormRequest;
use App\Models\RentalApplication;

/**
 * Shared ground for the application steps.  [WP-58]
 *
 * Anyone may post these, so they assume nothing. Two rules matter beyond the
 * field validation in each subclass:
 *
 * **Nothing typed is lost on a rejection (AC-APP-16).** On a validation failure
 * Laravel flashes the submitted input to the session so the form refills. That
 * includes the Social Security number and date of birth, which is safe only
 * because sessions are encrypted (D-32, `SESSION_ENCRYPT=true`): the `sessions`
 * row is ciphertext under APP_KEY, the same protection as the `ssn` column.
 * Before D-32 those two were withheld from the flash and the applicant had to
 * type them again, which read as the page wiping the section. Most rejections
 * no longer reach the server at all — the forms carry `required` and `pattern`
 * and the browser stops the post (no JavaScript, D-05).
 *
 * **Every rejection lands on a named step,** never back(), which follows the
 * Referer header and sends a phone that strips it to the home page with its
 * errors in a session it never sees.
 *
 * Files are not validated here. The Documents step judges each file on its own
 * in ApplicationService::saveDocuments(), so one bad file cannot reject the
 * others posted beside it (AC-APP-15).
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

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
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
