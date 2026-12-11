<?php

use App\Domain\Notifications\SmsConsentService;
use App\Exceptions\ImmutableRecordException;
use App\Mail\ContactMessage;
use App\Models\SmsConsent;
use App\Providers\AppServiceProvider;
use App\Support\Settings;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Text message sign-up  [D-35]
|--------------------------------------------------------------------------
|
| The web-form opt-in a carrier reviewer looks for when the client's SMS
| registration is checked. What matters to them, and so what is asserted:
| the disclosures are on the page, the box is never ticked for you, the
| policies are linked beside it, and every sign-up keeps the exact words the
| person agreed to.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ContentSeeder::class);

    app(Settings::class)->set('company.name', 'Heads Up Enterprises');
    app(Settings::class)->set('company.phone', '401-373-3663');
    app(Settings::class)->set('company.email', 'customerservice@headsuppm.com');
});

function signUp(array $overrides = []): array
{
    return array_merge([
        'name' => 'Jordan Miller',
        'phone' => '(404) 555-0177',
        'consent' => '1',
        'website' => '',
        'started_at' => (string) (time() - 30),
    ], $overrides);
}

it('D-35 shows every disclosure a carrier asks for, with no script', function () {
    $html = $this->get('/sms')->assertOk()->getContent();

    expect($html)
        ->toContain('Text message updates')
        ->toContain('Message frequency varies')
        ->toContain('Message and data rates')
        ->toContain('<strong>STOP</strong>')
        ->toContain('<strong>HELP</strong>')
        ->toContain('tel:4013733663')
        ->toContain('mailto:customerservice@headsuppm.com')
        ->toContain('third parties or affiliates')
        ->not->toContain('marketing')
        ->toContain('href="'.route('public.privacy').'"')
        ->toContain('href="'.route('public.terms').'"')
        ->not->toContain('<script');
});

it('D-35 never ticks the consent box for the visitor, and never requires it', function () {
    $html = $this->get('/sms')->assertOk()->getContent();

    preg_match('/<input[^>]*id="consent"[^>]*>/s', $html, $box);

    expect($box)->not->toBeEmpty()
        ->and($box[0])->not->toContain('checked')
        ->and($box[0])->not->toContain('required');
});

it('D-35 uses the carrier consent template word for word', function () {
    expect(app(SmsConsentService::class)->consentText())->toBe(
        'By checking this box, I consent to receive customer care SMS from Heads Up Enterprises. '
        .'Reply STOP to opt-out; Reply HELP for support; Message & data rates may apply; '
        .'Messaging frequency may vary. Visit '.route('public.privacy').' to see our privacy policy '
        .'and '.route('public.terms').' for our Terms of Service.',
    );
});

it('D-35 leaves out a help number or email the office has not set', function () {
    app(Settings::class)->set('company.phone', '');
    app(Settings::class)->set('company.email', '');

    $html = $this->get('/sms')->assertOk()->getContent();

    expect($html)->not->toContain('tel:')
        ->not->toContain('mailto:')
        ->toContain('to any message or visit');
});

it('D-35 links the sign-up from the footer of every public page', function () {
    $this->get('/')->assertOk()->assertSee('href="'.route('public.sms').'"', escape: false);
});

it('D-35 records the sign-up with the exact wording agreed to', function () {
    $this->post('/sms', signUp())
        ->assertRedirect(route('public.sms'))
        ->assertSessionHas('status');

    $consent = SmsConsent::sole();

    expect($consent->name)->toBe('Jordan Miller')
        ->and($consent->phone)->toBe('+14045550177')
        ->and($consent->consent_text)->toBe(app(SmsConsentService::class)->consentText())
        ->and($consent->consent_text)->toContain('Heads Up Enterprises')
        ->and($consent->consent_version)->toBe(SmsConsentService::VERSION)
        ->and($consent->source)->toBe('web_form')
        ->and($consent->ip_address)->toBe('127.0.0.1')
        ->and($consent->consented_at)->not->toBeNull();
});

it('D-35 shows the same consent sentence on the page that it stores', function () {
    // As text: on the page the two addresses are links.
    $this->get('/sms')->assertOk()
        ->assertSeeText(app(SmsConsentService::class)->consentText());
});

it('D-35 stores nothing when the optional box is left unticked, and says so', function () {
    $this->post('/sms', signUp(['consent' => null]))
        ->assertRedirect(route('public.sms'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('notice');

    expect(SmsConsent::count())->toBe(0);
});

it('D-35 accepts a US number however it is typed', function (string $typed) {
    $this->post('/sms', signUp(['phone' => $typed]))->assertSessionHasNoErrors();

    expect(SmsConsent::sole()->phone)->toBe('+14045550177');
})->with(['404-555-0177', '404.555.0177', '4045550177', '+1 404 555 0177', '1 (404) 555-0177']);

it('D-35 refuses something that is not a US number', function (string $typed) {
    $this->post('/sms', signUp(['phone' => $typed]))->assertSessionHasErrors('phone');

    expect(SmsConsent::count())->toBe(0);
})->with(['555-0177', '0045550177', '+44 20 7946 0958', 'not a number']);

it('D-35 refuses a bot that fills the hidden field', function () {
    $this->post('/sms', signUp(['website' => 'http://spam.example']))
        ->assertSessionHasErrors('website');

    expect(SmsConsent::count())->toBe(0);
});

it('D-35 refuses a form posted faster than it can be read', function () {
    $this->post('/sms', signUp(['started_at' => (string) time()]))
        ->assertSessionHasErrors('phone');

    expect(SmsConsent::count())->toBe(0);
});

it('D-35 never edits or deletes a consent record', function () {
    $this->post('/sms', signUp());
    $consent = SmsConsent::sole();

    expect(fn () => $consent->forceFill(['phone' => '+14045550000'])->save())
        ->toThrow(ImmutableRecordException::class)
        ->and(fn () => $consent->delete())
        ->toThrow(ImmutableRecordException::class);
});

it('D-35 limits sign-ups to five an hour per address, and is wired to the route', function () {
    $limit = RateLimiter::limiter('sms-opt-in')(Request::create('/sms', 'POST'));

    expect($limit->maxAttempts)->toBe(AppServiceProvider::SMS_OPT_INS_PER_HOUR)
        ->and(AppServiceProvider::SMS_OPT_INS_PER_HOUR)->toBe(5)
        ->and($limit->decaySeconds)->toBe(3600)
        ->and(Route::getRoutes()->getByName('public.sms.store')->gatherMiddleware())
        ->toContain('throttle:sms-opt-in');
});

it('D-35 keeps names and numbers out of the log', function () {
    $log = storage_path('logs/sms-opt-in-test.log');
    @unlink($log);
    config(['logging.channels.single.path' => $log, 'logging.default' => 'single']);

    $this->post('/sms', signUp());

    $written = is_file($log) ? file_get_contents($log) : '';

    expect($written)->not->toContain('Jordan')
        ->not->toContain('555');

    @unlink($log);
});

/*
 |--------------------------------------------------------------------------
 | The same optional box on the contact form
 |--------------------------------------------------------------------------
 */

function contactWithTexts(array $overrides = []): array
{
    return array_merge([
        'name' => 'Jordan Miller',
        'email' => 'jordan@example.test',
        'phone' => '(404) 555-0177',
        'subject' => 'Repair update',
        'message' => 'Please text me when the plumber is booked, thank you.',
        'sms_consent' => '1',
        'website' => '',
        'started_at' => (string) (time() - 30),
    ], $overrides);
}

it('D-35 shows the office telephone and email, and an unticked, optional text box', function () {
    $html = $this->get('/contact')->assertOk()->getContent();

    preg_match('/<input[^>]*id="sms_consent"[^>]*>/s', $html, $box);

    expect($html)->toContain('tel:4013733663')
        ->toContain('href="mailto:customerservice@headsuppm.com"')
        ->toContain('By checking this box, I consent to receive customer care SMS from Heads Up Enterprises.')
        ->and($box)->not->toBeEmpty()
        ->and($box[0])->not->toContain('checked')
        ->and($box[0])->not->toContain('required');
});

it('D-35 records consent from the contact form when the box is ticked', function () {
    Mail::fake();

    $this->post('/contact', contactWithTexts())->assertSessionHasNoErrors();

    $consent = SmsConsent::sole();

    expect($consent->phone)->toBe('+14045550177')
        ->and($consent->source)->toBe(SmsConsentService::SOURCE_CONTACT_FORM)
        ->and($consent->consent_text)->toBe(app(SmsConsentService::class)->consentText());

    Mail::assertSent(ContactMessage::class);
});

it('D-35 sends a contact message without the box, and records no consent', function () {
    Mail::fake();

    $this->post('/contact', contactWithTexts(['sms_consent' => null, 'phone' => '']))
        ->assertSessionHasNoErrors();

    expect(SmsConsent::count())->toBe(0);
    Mail::assertSent(ContactMessage::class);
});

it('D-35 asks for a usable mobile number when the box is ticked', function (string $phone) {
    Mail::fake();

    $this->post('/contact', contactWithTexts(['phone' => $phone]))->assertSessionHasErrors('phone');

    expect(SmsConsent::count())->toBe(0);
    Mail::assertNothingSent();
})->with(['', '555-0177']);
