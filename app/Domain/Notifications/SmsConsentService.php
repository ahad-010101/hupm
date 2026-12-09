<?php

namespace App\Domain\Notifications;

use App\Models\SmsConsent;
use App\Support\Settings;

/**
 * Text message opt-in.  [D-35]
 *
 * Owns the consent wording and the record of who agreed to it. The wording
 * lives here, once, because it has two readers that must never disagree: the
 * public page that shows it beside the checkbox, and the row that proves what
 * was agreed. Change the wording and bump {@see self::VERSION} together.
 *
 * This records consent; it sends nothing. Messages go out from the client's
 * own messaging provider, which also handles STOP and HELP.
 */
class SmsConsentService
{
    /** The date the wording below was last changed. */
    public const VERSION = '2026-12-09';

    public const SOURCE_WEB_FORM = 'web_form';

    public function __construct(private readonly Settings $settings) {}

    /** The sentence beside the checkbox, word for word what is stored. */
    public function consentText(): string
    {
        $company = $this->settings->string('company.name', config('app.name'));

        return "I agree to receive text messages from {$company} at the mobile number above about "
            .'my account, rent reminders, maintenance appointments and customer service. '
            .'Message frequency varies. Message and data rates may apply. '
            .'Reply STOP to any message to opt out, or HELP for help. '
            .'Agreeing is not a condition of renting or of any purchase.';
    }

    /**
     * Ten US digits from whatever was typed, or null if it is not a US
     * number. Accepts a leading 1 and any punctuation.
     */
    public static function normalisePhone(string $input): ?string
    {
        $digits = preg_replace('/\D/', '', $input) ?? '';

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        // North American numbering: ten digits, and neither the area code nor
        // the exchange starts with 0 or 1.
        if (! preg_match('/^[2-9]\d{2}[2-9]\d{6}$/', $digits)) {
            return null;
        }

        return '+1'.$digits;
    }

    /** "+14045550123" → "(404) 555-0123". */
    public static function formatPhone(string $e164): string
    {
        $digits = substr($e164, -10);

        return sprintf('(%s) %s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6));
    }

    public function record(string $name, string $phone, ?string $ip, ?string $userAgent): SmsConsent
    {
        return SmsConsent::forceCreate([
            'name' => $name,
            'phone' => $phone,
            'consent_text' => $this->consentText(),
            'consent_version' => self::VERSION,
            'source' => self::SOURCE_WEB_FORM,
            'ip_address' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            'consented_at' => now(),
        ]);
    }
}
