<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * What an applicant signs.  [WP-58, ESIGN]
 *
 * The ElectronicRecordsConsent pattern, deliberately: the wording lives in
 * version control, its SHA-256 is stored on every submitted application, and
 * the two can be compared years later. An applicant has no user account, so
 * the resident e-signature machinery (which needs one) cannot be used — this is
 * what stands in for it.
 *
 * **Never edit a published version.** Add a new one. A changed character stops
 * `verify()` matching every application signed under the old text, which is the
 * point: that is how an after-the-fact edit shows up.
 *
 * The wording is a first draft for the client's attorney, not legal advice
 * (R-2). It says what the system does — it does not run a credit check, so it
 * does not claim to authorise one.
 */
class ApplicationCertification
{
    public const CURRENT_VERSION = '1.0';

    /** @var array<string, string> */
    private const TEXTS = [
        '1.0' => <<<'TEXT'
        Applicant certification

        I certify that the information in this application is true and complete to the
        best of my knowledge. I understand that false or incomplete information may be a
        reason to decline this application or, if a lease is signed, to end it.

        I give permission for the office to contact the employers, landlords and
        references I have named, and my housing authority caseworker if I have given one,
        to confirm what I have written.

        I understand that my Social Security number and the documents I have uploaded are
        used to process this application, are stored encrypted, and are seen only by the
        office staff who review it.

        I agree to sign this application electronically. Typing my full legal name below
        has the same effect as signing it in ink. I may ask the office for a paper copy
        of this application at no charge.

        Submitting an application does not guarantee approval or that a home is available.
        TEXT,
    ];

    public function version(): string
    {
        return self::CURRENT_VERSION;
    }

    public function text(?string $version = null): string
    {
        $version ??= self::CURRENT_VERSION;

        return self::TEXTS[$version]
            ?? throw new InvalidArgumentException("There is no certification text version '{$version}'.");
    }

    public function hashFor(?string $version = null): string
    {
        return hash('sha256', $this->text($version));
    }

    public function verify(string $version, string $storedHash): bool
    {
        if (! array_key_exists($version, self::TEXTS)) {
            return false;
        }

        return hash_equals($this->hashFor($version), $storedHash);
    }
}
