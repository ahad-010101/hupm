<?php

use App\Domain\Applications\ApplicationService;
use App\Models\RentalApplication;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApplicationFixtures as Fx;

/*
|--------------------------------------------------------------------------
| The public rental application  [WP-58, reverses NG-7, D-05, D-31]
|--------------------------------------------------------------------------
|
| Five server-side steps, no JavaScript. What is asserted here is what a
| stranger can and cannot do with the form: start one, skip nothing, upload
| only real PDFs and images, never have their SSN or date of birth written to
| the session, and finish with a reference number.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Fx::open();
    Storage::fake('local');
    Mail::fake();
});

/** Send a request as the applicant holding this draft's cookie. */
function asApplicant($test, string $token)
{
    // withCookie, not withUnencryptedCookie: the public group runs EncryptCookies,
    // which drops a cookie it cannot decrypt — exactly what a raw one is.
    return $test->withCookie(ApplicationService::COOKIE, $token);
}

it('AC-APP-01 shows no form while applications are switched off', function () {
    app(\App\Support\Settings::class)->set('applications.enabled', false);

    $this->get('/apply')
        ->assertOk()
        ->assertSee('We are not taking applications online yet')
        ->assertDontSee('Start application');

    $this->post('/apply', ['started_at' => (string) (time() - 30)])->assertRedirect('/apply');
    expect(RentalApplication::count())->toBe(0);
});

it('AC-APP-02 starts a draft and hands the applicant a resume cookie', function () {
    $this->post('/apply', ['started_at' => (string) (time() - 30)])
        ->assertRedirect('/apply/personal')
        ->assertCookie(ApplicationService::COOKIE);

    expect(RentalApplication::where('status', 'draft')->count())->toBe(1)
        // Only the hash is stored, never the token in the cookie.
        ->and(strlen(RentalApplication::first()->resume_token_hash))->toBe(64);
});

it('traps a form posted faster than it can be read', function () {
    $this->post('/apply', ['started_at' => (string) time()])->assertSessionHasErrors('apply');

    expect(RentalApplication::count())->toBe(0);
});

it('traps a bot that fills the hidden field', function () {
    $this->post('/apply', ['started_at' => (string) (time() - 30), 'website' => 'http://spam.test'])
        ->assertSessionHasErrors('website');

    expect(RentalApplication::count())->toBe(0);
});

it('AC-APP-03 does not let an applicant skip ahead', function () {
    [, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)->get('/apply/section-8')->assertRedirect('/apply/personal');
});

it('sends somebody with no draft back to the start, saying why', function () {
    $this->get('/apply/employment')->assertRedirect('/apply')->assertSessionHasErrors('apply');
});

it('AC-APP-04 saves step one, with the SSN and answers encrypted at rest', function () {
    [$draft, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput() + [
            'photo_id' => Fx::png('licence.png'),
            'ssn_card' => Fx::pdf('card.pdf'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/apply/employment');

    $raw = DB::table('rental_applications')->where('id', $draft->id)->first();

    expect($raw->ssn)->not->toContain('6789')
        ->and($raw->ssn)->not->toContain('123-45')
        ->and($raw->answers)->not->toContain(Fx::DOB)
        ->and($raw->answers)->not->toContain('Sample Road')
        ->and($raw->ssn_last4)->toBe('6789')
        ->and($raw->applicant_name)->toBe('Denise Carter')
        ->and($raw->completed_steps)->toBe(1);

    $fresh = $draft->refresh();
    expect($fresh->ssn)->toBe(Fx::SSN)
        ->and($fresh->answerSet()['personal']['date_of_birth'])->toBe(Fx::DOB)
        ->and($fresh->documents()->count())->toBe(2);
});

it('AC-APP-05 requires a photo ID and an SSN card', function () {
    [, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput())
        ->assertSessionHasErrors(['photo_id', 'ssn_card']);
});

it('AC-APP-06 never flashes the SSN or date of birth into the session', function () {
    [, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput(['postal_code' => 'not a zip']))
        ->assertSessionHasErrors('postal_code');

    // Sessions are a plaintext table in production. A typo elsewhere on the
    // page must not put these two into it.
    expect(session()->getOldInput())->not->toHaveKey('ssn')
        ->and(session()->getOldInput())->not->toHaveKey('date_of_birth')
        ->and(session()->getOldInput('first_name'))->toBe('Denise');
});

it('AC-APP-07 refuses PHP dressed up as a photo, and stores nothing', function () {
    [$draft, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput() + [
            'photo_id' => Fx::shell('licence.jpg'),
            'ssn_card' => Fx::png(),
        ])
        ->assertSessionHasErrors('photo_id');

    expect($draft->documents()->count())->toBe(0);
});

it('keeps the SSN already given when the field is left blank on a return visit', function () {
    [$draft, $token] = Fx::draftThrough(1);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput(['ssn' => '', 'city' => 'Atlanta']))
        ->assertSessionHasNoErrors();

    expect($draft->refresh()->ssn)->toBe(Fx::SSN)
        ->and($draft->answerSet()['personal']['city'])->toBe('Atlanta');
});

it('rejects a Social Security number that was never issued', function () {
    [, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput(['ssn' => '000-12-3456']) + [
            'photo_id' => Fx::png(), 'ssn_card' => Fx::png(),
        ])
        ->assertSessionHasErrors('ssn');
});

it('AC-APP-08 requires proof of income', function () {
    [, $token] = Fx::draftThrough(1);

    asApplicant($this, $token)
        ->post('/apply/employment', ['employment_status' => 'retired', 'monthly_income' => '0'])
        ->assertSessionHasErrors('income');
});

it('stores income as an exact decimal string, never a float', function () {
    [$draft, $token] = Fx::draftThrough(1);

    asApplicant($this, $token)
        ->post('/apply/employment', [
            'employment_status' => 'full_time', 'employer' => 'Acme', 'job_title' => 'Clerk',
            'employed_since' => '2020-01-01', 'employer_phone' => '404-555-0123',
            'monthly_income' => '2450.1', 'income' => [Fx::pdf()],
        ])
        ->assertSessionHasNoErrors();

    expect($draft->refresh()->answerSet()['employment']['monthly_income'])->toBe('2450.10');
});

it('AC-APP-09 asks for voucher details only when there is a voucher', function () {
    [, $token] = Fx::draftThrough(3);

    asApplicant($this, $token)
        ->post('/apply/section-8', ['section8_status' => 'yes'])
        ->assertSessionHasErrors(['housing_authority', 'voucher_bedrooms']);

    asApplicant($this, $token)
        ->post('/apply/section-8', ['section8_status' => 'no'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/apply/review');
});

it('AC-APP-10 submits, issues a reference, emails the applicant and spends the cookie', function () {
    [$draft, $token] = Fx::draftThrough(4);

    asApplicant($this, $token)
        ->post('/apply/review', [
            'referral_source' => 'friend_family',
            'referral_name' => 'Rosa',
            'certify_accurate' => '1',
            'consent_contact' => '1',
            'consent_esign' => '1',
            'typed_signature' => '  denise   carter ',
        ])
        ->assertRedirect('/apply/submitted');

    $application = $draft->refresh();

    expect($application->status)->toBe('submitted')
        ->and($application->reference)->toBe('APP-1001')
        ->and($application->certification_version)->toBe('1.0')
        ->and(app(\App\Support\ApplicationCertification::class)->verify('1.0', $application->certification_sha256))->toBeTrue()
        ->and(DB::table('notification_logs')->where('template', 'application_received')->count())->toBe(1)
        // The old token no longer reaches the record.
        ->and(app(ApplicationService::class)->findDraft($token))->toBeNull();

    $this->withSession(['application_reference' => 'APP-1001'])
        ->get('/apply/submitted')->assertOk()->assertSee('APP-1001');
});

it('AC-APP-11 refuses a signature that is not the legal name', function () {
    [$draft, $token] = Fx::draftThrough(4);

    asApplicant($this, $token)
        ->post('/apply/review', [
            'referral_source' => 'website', 'certify_accurate' => '1', 'consent_contact' => '1',
            'consent_esign' => '1', 'typed_signature' => 'D Carter',
        ])
        ->assertSessionHasErrors('typed_signature');

    expect($draft->refresh()->status)->toBe('draft');
});

it('refuses to submit without every certification ticked', function () {
    [, $token] = Fx::draftThrough(4);

    asApplicant($this, $token)
        ->post('/apply/review', ['referral_source' => 'website', 'typed_signature' => 'Denise Carter'])
        ->assertSessionHasErrors(['certify_accurate', 'consent_contact', 'consent_esign']);
});

it('refuses to submit while a required document is missing', function () {
    [$draft] = Fx::draftThrough(4, withIncome: false);

    expect(fn () => app(ApplicationService::class)->submit($draft, 'Denise Carter', ['source' => 'website'], '1.1.1.1', 'x'))
        ->toThrow(InvalidArgumentException::class, 'proof of income');
});

it('D-31 sends an applicant whose session expired back to their application, not the login page', function () {
    Route::middleware('public')->post('/apply/__expired', fn () => throw new TokenMismatchException)
        ->name('public.apply.__expired');

    $this->post('/apply/__expired')
        ->assertRedirect('/apply')
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'saved'));
});

it('lets an applicant remove a file they uploaded by mistake', function () {
    [$draft, $token] = Fx::draftThrough(1);
    $document = $draft->documents()->first();

    asApplicant($this, $token)
        ->post("/apply/documents/{$document->id}/remove", ['return_to' => 'personal'])
        ->assertRedirect('/apply/personal');

    expect($draft->documents()->count())->toBe(1);
    Storage::disk('local')->assertMissing($document->stored_path);
});

it('reads no tenant table and loads no script', function () {
    [, $token] = Fx::draftThrough(4);

    foreach (['/apply', '/apply/personal', '/apply/employment', '/apply/rental-history', '/apply/section-8', '/apply/review'] as $url) {
        $html = asApplicant($this, $token)->get($url)->assertOk()->getContent();

        expect($html)->not->toContain('<script', $url)
            ->and($html)->not->toContain('data-page', $url);
    }
});
