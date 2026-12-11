<?php

use App\Domain\Content\PageContent;
use App\Models\ContentPage;
use App\Support\HtmlSanitiser;
use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * Terms of Service, a tidier Privacy Policy, and the office's contact details.  [D-35]
 *
 * The client's SMS registration was rejected a second time (804, 11 Dec 2026):
 * the consent sentence must link a real Terms of Service, and the Contact page
 * showed no telephone or email. Three changes, each made only where the
 * production data is still in its untouched state, so nothing an admin has
 * already edited is overwritten — including on a re-run:
 *
 * 1. Terms: replaces the holding text with database/content/terms-of-service.html
 *    (the SMS terms the client approved, 11 Dec 2026), and renames the page
 *    from "Terms of Use" to "Terms of Service" if it still has the old name.
 * 2. Privacy: drops "(TCR-Approved Language)" from the section 5 heading, a
 *    template label copied in with the client's text.
 * 3. company.phone and company.email, supplied by the client 11 Dec 2026, set
 *    only while blank. Setting the email also switches the contact form on.
 */
return new class extends Migration
{
    private const HOLDING = 'is not published yet';

    private const TEMPLATE_LABEL = ' (TCR-Approved Language)';

    public function up(): void
    {
        $changed = false;

        $terms = ContentPage::query()->where('slug', 'terms')->first();

        if ($terms) {
            // The consent sentence says "Terms of Service"; the page should too.
            if ($terms->title === 'Terms of Use') {
                $terms->forceFill(['title' => 'Terms of Service'])->save();
                $changed = true;
            }

            $body = app(HtmlSanitiser::class)->clean(
                (string) file_get_contents(database_path('content/terms-of-service.html')),
            );

            foreach ($terms->sections()->where('type', 'prose')->get() as $section) {
                $payload = $section->payload ?? [];

                if (! str_contains((string) ($payload['body'] ?? ''), self::HOLDING)) {
                    continue;
                }

                $payload['body'] = $body;
                $payload['heading'] = 'Terms of Service';
                $section->payload = $payload;
                $section->save();
                $changed = true;
            }
        }

        $privacy = ContentPage::query()->where('slug', 'privacy')->first();

        if ($privacy) {
            foreach ($privacy->sections()->where('type', 'prose')->get() as $section) {
                $payload = $section->payload ?? [];
                $body = (string) ($payload['body'] ?? '');

                if (! str_contains($body, self::TEMPLATE_LABEL)) {
                    continue;
                }

                $payload['body'] = str_replace(self::TEMPLATE_LABEL, '', $body);
                $section->payload = $payload;
                $section->save();
                $changed = true;
            }
        }

        if ($changed) {
            app(PageContent::class)->flush();
        }

        $settings = app(Settings::class);

        foreach ([
            'company.phone' => '+1 401-373-3663',
            'company.email' => 'customerservice@headsuppm.com',
        ] as $key => $value) {
            if (trim($settings->string($key)) === '') {
                $settings->set($key, $value);
            }
        }
    }

    public function down(): void
    {
        // Content and settings are not ours to roll back: by then they may have been edited.
    }
};
