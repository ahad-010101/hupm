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
    /**
     * The date the wording below was last changed.
     *
     * 2026-12-11: rewritten word for word to the carrier template after the
     * second 804 rejection. The message type, "customer care", must match the
     * use case selected for the RingCentral campaign.
     */
    public const VERSION = '2026-12-11';

    /** The /sms sign-up page. */
    public const SOURCE_WEB_FORM = 'web_form';

    /** The optional box on the contact form. */
    public const SOURCE_CONTACT_FORM = 'contact_form';

    public function __construct(private readonly Settings $settings) {}

    /**
     * The sentence beside the checkbox, word for word what is stored.
     *
     * Follows the carrier's required template exactly, punctuation included —
     * reviewers compare it against the template, so paraphrase is a rejection.
     */
    public function consentText(): string
    {
        $company = $this->settings->string('company.name', config('app.name'));

        return "By checking this box, I consent to receive customer care SMS from {$company}. "
            .'Reply STOP to opt-out; Reply HELP for support; Message & data rates may apply; '
            .'Messaging frequency may vary. '
            .'Visit '.route('public.privacy').' to see our privacy policy and '
            .route('public.terms').' for our Terms of Service.';
    }

    /**
     * The same sentence for a page, with the two addresses as links. Escaped
     * first, so the only markup in it is the two anchors added here.
     */
    public function consentHtml(): string
    {
        $html = e($this->consentText());

        foreach ([route('public.privacy'), route('public.terms')] as $url) {
            $safe = e($url);
            $html = str_replace($safe, '<a href="'.$safe.'" class="font-semibold underline">'.$safe.'</a>', $html);
        }

        return $html;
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

    public function record(
        string $name,
        string $phone,
        ?string $ip,
        ?string $userAgent,
        string $source = self::SOURCE_WEB_FORM,
    ): SmsConsent {
        return SmsConsent::forceCreate([
            'name' => $name,
            'phone' => $phone,
            'consent_text' => $this->consentText(),
            'consent_version' => self::VERSION,
            'source' => $source,
            'ip_address' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            'consented_at' => now(),
        ]);
    }
}
