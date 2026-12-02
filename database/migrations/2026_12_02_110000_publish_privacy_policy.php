<?php

use App\Domain\Content\PageContent;
use App\Models\ContentPage;
use App\Support\HtmlSanitiser;
use Illuminate\Database\Migrations\Migration;

/**
 * Publish the client's Privacy Policy.  [D-34]
 *
 * The privacy page shipped with holding text ("is not published yet") because
 * a made-up policy is a promise nobody has checked we keep. The client supplied
 * the real text on 2 Dec 2026; it lives in database/content/privacy-policy.html
 * so the seeder and this migration publish the same words.
 *
 * Replaces the body ONLY while it still holds the holding sentence. Once an
 * admin has edited the page in the website editor, the page is theirs and this
 * migration leaves it alone — including on a re-run.
 */
return new class extends Migration
{
    private const HOLDING = 'is not published yet';

    public function up(): void
    {
        $page = ContentPage::query()->where('slug', 'privacy')->first();

        if (! $page) {
            return; // A fresh install seeds the policy itself (ContentSeeder).
        }

        $body = app(HtmlSanitiser::class)->clean(
            (string) file_get_contents(database_path('content/privacy-policy.html')),
        );

        $changed = false;

        foreach ($page->sections()->where('type', 'prose')->get() as $section) {
            $payload = $section->payload ?? [];

            if (! str_contains((string) ($payload['body'] ?? ''), self::HOLDING)) {
                continue;
            }

            $payload['body'] = $body;
            $payload['heading'] = ($payload['heading'] ?? '') !== '' ? $payload['heading'] : 'Privacy Policy';
            $section->payload = $payload;
            $section->save();
            $changed = true;
        }

        if ($changed) {
            app(PageContent::class)->flush();
        }
    }

    public function down(): void
    {
        // Content is not ours to roll back: by then it may have been edited.
    }
};
