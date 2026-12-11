<?php

use App\Domain\Content\PageContent;
use App\Models\ContentPage;
use App\Models\PageSection;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| Terms, a tidier Privacy Policy, and the office contact details  [D-35]
|--------------------------------------------------------------------------
|
| Production still holds the Terms holding text, the template label in the
| privacy heading, and blank contact settings. The migration changes each of
| those, and only those. Anything someone has already edited is theirs.
|
*/

uses(RefreshDatabase::class);

function legalPageWith(string $slug, string $body, ?string $title = null): PageSection
{
    $page = new ContentPage;
    $page->forceFill([
        'slug' => $slug, 'title' => $title ?? ucfirst($slug), 'is_published' => true,
        'show_in_nav' => false, 'nav_position' => 0,
    ])->save();

    return PageSection::create([
        'content_page_id' => $page->id, 'type' => 'prose', 'position' => 0, 'is_enabled' => true,
        'payload' => ['heading' => ucfirst($slug), 'body' => $body],
    ]);
}

function runPublishTerms(): void
{
    (require database_path('migrations/2026_12_11_100000_publish_terms_and_contact_details.php'))->up();
}

it('D-35 replaces the Terms holding text, and a second run changes nothing', function () {
    $section = legalPageWith('terms', '<p>This document is being prepared and is not published yet.</p>', 'Terms of Use');

    runPublishTerms();

    $body = $section->fresh()->field('body');
    expect($body)->toContain('SMS Terms of Service')
        ->and($body)->toContain('Messaging frequency may vary.')
        ->and($body)->not->toContain('not published yet')
        ->and($section->fresh()->field('heading'))->toBe('Terms of Service')
        ->and(ContentPage::where('slug', 'terms')->value('title'))->toBe('Terms of Service')
        ->and(app(PageContent::class)->forSlug('terms')['sections'][0]['payload']['body'])->toBe($body);

    runPublishTerms();
    expect($section->fresh()->field('body'))->toBe($body);
});

it('D-35 leaves Terms an admin has already written exactly as they are', function () {
    $section = legalPageWith('terms', '<p>Our own terms, written in the editor.</p>');

    runPublishTerms();

    expect($section->fresh()->field('body'))->toBe('<p>Our own terms, written in the editor.</p>');
});

it('D-35 drops the template label from the privacy heading and nothing else', function () {
    $section = legalPageWith('privacy', '<h3>5. Opt-Out Instructions (TCR-Approved Language)</h3><p>Reply STOP.</p>');

    runPublishTerms();

    expect($section->fresh()->field('body'))->toBe('<h3>5. Opt-Out Instructions</h3><p>Reply STOP.</p>');
});

it('D-35 fills in the office telephone and email only while they are blank', function () {
    $settings = app(Settings::class);
    $settings->set('company.phone', '');
    $settings->set('company.email', 'already@example.test');

    runPublishTerms();

    expect($settings->string('company.phone'))->toBe('+1 401-373-3663')
        ->and($settings->string('company.email'))->toBe('already@example.test');
});
