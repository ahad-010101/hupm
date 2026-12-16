<?php

use App\Mail\AffiliateRegisteredMail;
use App\Models\Affiliate;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Settings;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/*
|--------------------------------------------------------------------------
| Become an affiliate  [WP-60, D-37]
|--------------------------------------------------------------------------
|
| A public sign-up is a pending record and nothing else. No login exists
| until the office approves it.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Queue::fake();
    $this->seed(SettingsSeeder::class);
    app(Settings::class)->set('company.email', 'office@heads-up.test');
});

function signup(array $overrides = []): array
{
    return array_merge([
        'name' => 'Sam Ortiz',
        'company' => 'Ortiz Relocation',
        'email' => 'sam@ortiz.test',
        'phone' => '(404) 555-0170',
        'signup_note' => 'I help families relocating to Atlanta find rentals.',
        'website' => '',
        'started_at' => (string) (time() - 30),
    ], $overrides);
}

it('shows the sign-up page as plain Blade with a form', function () {
    $this->get('/affiliate-program')
        ->assertOk()
        ->assertSee('Affiliate program')
        ->assertSee('Send my sign-up')
        ->assertDontSee('data-page=', false);
});

it('D-38 tells a prospective affiliate the standard commission from Settings', function () {
    $this->get('/affiliate-program')->assertSee('you earn $250.00.', false);

    app(Settings::class)->set('affiliates.default_commission', '300.00');

    $this->get('/affiliate-program')->assertSee('you earn $300.00.', false)->assertDontSee('first month');
});

it('AC-AFF-05 creates one pending affiliate, no account, and tells the office', function () {
    $users = User::count();

    $this->post('/affiliate-program', signup())
        ->assertRedirect('/affiliate-program')
        ->assertSessionHas('status');

    $affiliate = Affiliate::sole();

    expect($affiliate->status)->toBe(Affiliate::STATUS_PENDING)
        ->and($affiliate->source)->toBe(Affiliate::SOURCE_SELF)
        ->and($affiliate->signup_note)->toBe('I help families relocating to Atlanta find rentals.')
        ->and($affiliate->commission_amount)->toBeNull()
        ->and($affiliate->referral_code)->toBeNull()
        ->and(User::count())->toBe($users);

    Mail::assertSent(AffiliateRegisteredMail::class, fn ($mail) => $mail->hasTo('office@heads-up.test'));
});

it('AC-AFF-05 accepts a repeated email without a second record, and says the same thing', function () {
    $this->post('/affiliate-program', signup());
    $this->post('/affiliate-program', signup(['email' => 'SAM@ortiz.test']))
        ->assertSessionHas('status');

    expect(Affiliate::count())->toBe(1);
});

it('lets somebody who was not approved sign up again', function () {
    Affiliate::factory()->pending()->create(['email' => 'sam@ortiz.test'])
        ->forceFill(['status' => Affiliate::STATUS_REJECTED])->save();

    $this->post('/affiliate-program', signup());

    expect(Affiliate::where('status', Affiliate::STATUS_PENDING)->count())->toBe(1);
});

it('says what is missing', function () {
    $this->post('/affiliate-program', signup(['email' => '', 'signup_note' => '']))
        ->assertRedirect('/affiliate-program')
        ->assertSessionHasErrors([
            'email' => 'Enter your email address. Your sign-in link is sent there once you are approved.',
            'signup_note' => 'Tell us briefly how you would refer renters to us.',
        ]);

    expect(Affiliate::count())->toBe(0);
});

it('turns away a bot that fills the honeypot or posts instantly', function (array $trap) {
    $this->post('/affiliate-program', signup($trap))->assertSessionHasErrors();

    expect(Affiliate::count())->toBe(0);
})->with([
    'honeypot' => [fn () => ['website' => 'http://spam.test']],
    // A closure, so the timestamp is taken when the test runs, not when the
    // file loads.
    'too fast' => [fn () => ['started_at' => (string) time()]],
]);

it('AC-AFF-05 is closed when sign-ups are switched off', function () {
    app(Settings::class)->set('affiliates.registration_open', 'false');

    $this->get('/affiliate-program')->assertSee('Sign-ups are closed at the moment')->assertDontSee('Send my sign-up');
    $this->post('/affiliate-program', signup());

    expect(Affiliate::count())->toBe(0);
});

it('limits sign-ups from one address', function () {
    foreach (range(1, AppServiceProvider::AFFILIATE_SIGNUPS_PER_HOUR) as $i) {
        $this->post('/affiliate-program', signup(['email' => "sam{$i}@ortiz.test"]));
    }

    $this->post('/affiliate-program', signup(['email' => 'one-more@ortiz.test']))
        ->assertSessionHasErrors('signup_note');

    expect(Affiliate::count())->toBe(AppServiceProvider::AFFILIATE_SIGNUPS_PER_HOUR);
});

it('renders the office email with the affiliate\'s company, not the office\'s details', function () {
    // Mail::fake() never renders a view, so render it here: the layout's
    // composer owns $company, and a Mailable property of that name is lost.
    $html = (new AffiliateRegisteredMail('Sam Ortiz', 'Ortiz Relocation', '14 December 2026, 9:00am', 'https://hupm.test/admin/affiliates/1'))->render();

    expect($html)->toContain('Sam Ortiz (Ortiz Relocation) signed up as an affiliate')
        ->not->toContain('Array');
});
