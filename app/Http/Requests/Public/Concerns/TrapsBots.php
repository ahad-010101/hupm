<?php

namespace App\Http\Requests\Public\Concerns;

use Illuminate\Validation\Validator;

/**
 * The two server-side bot traps shared by the public forms.  [AC-PUB-02, D-05, D-35]
 *
 * Bot protection has to work with **no JavaScript** (D-05), which rules out
 * every hosted captcha. So: a field a person cannot see and a bot will fill
 * (`website`, declared `prohibited` in the request's rules), and a timestamp
 * that catches a form posted faster than anybody could read it (`started_at`).
 * Neither asks a real visitor to prove anything.
 *
 * Moved here from ContactRequest unchanged when the text message sign-up
 * became the second public form.
 */
trait TrapsBots
{
    /** A person needs longer than this to read the form and fill it in. */
    private int $minimumSeconds = 3;

    /** Older than this and it is a stale tab, not a submission. */
    private int $maximumSeconds = 7200;

    /** @return array<string, mixed> */
    protected function trapRules(): array
    {
        return [
            // The trap. Never rendered visibly, so anything in it is a bot.
            'website' => ['prohibited'],
            'started_at' => ['required', 'string'],
        ];
    }

    /** Adds the timing check, reporting against $field. */
    protected function checkTiming(Validator $validator, string $field): void
    {
        $validator->after(function (Validator $validator) use ($field) {
            if ($validator->errors()->has('started_at')) {
                return;
            }

            $started = (int) $this->input('started_at');
            $elapsed = time() - $started;

            // A tampered or missing timestamp is treated as "too fast" rather
            // than as a separate case: both mean the form was not filled in by
            // somebody reading it.
            if ($started <= 0 || $elapsed < $this->minimumSeconds) {
                $validator->errors()->add($field, 'That was sent faster than it can be read. Please try again.');

                return;
            }

            if ($elapsed > $this->maximumSeconds) {
                $validator->errors()->add(
                    $field,
                    'This page has been open a long while. Please send it again so nothing is lost.',
                );
            }
        });
    }

    /**
     * A visitor who trips the honeypot is far likelier to be a confused
     * browser autofill than an attacker, so it must not read like an
     * accusation.
     */
    protected function trapMessage(): string
    {
        return 'Something went wrong sending that. Please try again, or telephone the office.';
    }
}
