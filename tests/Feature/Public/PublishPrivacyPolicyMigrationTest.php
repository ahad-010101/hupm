<?php

use App\Domain\Content\PageContent;
use App\Models\ContentPage;
use App\Models\PageSection;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| Publishing the client's Privacy Policy  [D-34]
|--------------------------------------------------------------------------
|
| Production's privacy page still holds the holding text. The migration
| replaces that — and only that. A page someone has edited is theirs.
|
*/

uses(RefreshDatabase::class);

function privacyPageWith(string $body): PageSection
{
    $page = new ContentPage;
    $page->forceFill([
        'slug' => 'privacy', 'title' => 'Privacy Policy', 'is_published' => true,
        'show_in_nav' => false, 'nav_position' => 0,
    ])->save();

    return PageSection::create([
        'content_page_id' => $page->id, 'type' => 'prose', 'position' => 0, 'is_enabled' => true,
        'payload' => ['heading' => 'Privacy Policy', 'body' => $body],
    ]);
}

function runPublishPrivacyPolicy(): void
{
    (require database_path('migrations/2026_12_02_110000_publish_privacy_policy.php'))->up();
}

it('replaces the holding text with the policy', function () {
    $section = privacyPageWith('<p>This document is being prepared and is not published yet.</p>');

    runPublishPrivacyPolicy();

    $body = $section->fresh()->field('body');
    expect($body)->toContain('1. Introduction')
        ->and($body)->toContain('mailto:customerservice@headsuppm.com')
        ->and($body)->not->toContain('not published yet')
        ->and(app(PageContent::class)->forSlug('privacy')['sections'][0]['payload']['body'])->toBe($body);

    // A second run finds no holding text and changes nothing.
    runPublishPrivacyPolicy();
    expect($section->fresh()->field('body'))->toBe($body);
});

it('leaves a policy an admin has already edited exactly as it is', function () {
    $section = privacyPageWith('<p>Our own policy, written in the editor.</p>');

    runPublishPrivacyPolicy();

    expect($section->fresh()->field('body'))->toBe('<p>Our own policy, written in the editor.</p>');
});
