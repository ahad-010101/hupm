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
| The public rental application  [WP-58, reverses NG-7, D-05, D-31, D-32]
|--------------------------------------------------------------------------
|
| Six server-side steps, no JavaScript. What is asserted here is what a
| stranger can and cannot do with the form: start one, skip nothing, upload
| only real PDFs and images — all on one step, keeping the good files when one
| is refused — lose nothing they typed when a step is rejected, and finish
| with a reference number.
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

it('asks for the home as one typed address, and stores what was typed', function () {
    /*
     | Client, 30 Nov: a dropdown of listings plus "Another home" plus a second
     | box was two fields to say one thing. One required address now.
    */
    [$draft, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)->get('/apply/personal')
        ->assertOk()
        ->assertSee('Address of the home you are applying for')
        ->assertDontSee('Another home, or I am not sure yet')
        ->assertDontSee('name="property_choice"', false);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput(['property_address' => '']))
        ->assertRedirect('/apply/personal')
        ->assertSessionHasErrors(['property_address' => 'Enter the address of the home you are applying for.']);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput(['property_address' => '  1420 Elm Street, Unit 2 ']))
        ->assertSessionHasNoErrors();

    expect($draft->fresh()->property_choice)->toBe('1420 Elm Street, Unit 2');
});

it('AC-APP-04 saves step one, with the SSN and answers encrypted at rest', function () {
    [$draft, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput())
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
        ->and($fresh->answerSet()['personal']['date_of_birth'])->toBe(Fx::DOB);
});

it('AC-APP-15 takes every document on one step, after Section 8', function () {
    [, $early] = Fx::draftThrough(3);

    // Not before the Section 8 answer is in.
    asApplicant($this, $early)->get('/apply/documents')->assertRedirect('/apply/section-8');

    [$draft, $token] = Fx::draftThrough(4);

    asApplicant($this, $token)->get('/apply/documents')->assertOk()
        ->assertSee('Photo ID')->assertSee('Social Security card')->assertSee('Proof of income')
        ->assertSee('Step 5 of 6');

    // The earlier steps no longer ask for files.
    foreach (['/apply/personal', '/apply/employment', '/apply/section-8'] as $url) {
        expect(asApplicant($this, $token)->get($url)->getContent())->not->toContain('type="file"', $url);
    }

    asApplicant($this, $token)
        ->post('/apply/documents', [
            'photo_id' => Fx::png('licence.png'),
            'ssn_card' => Fx::pdf('card.pdf'),
            'income' => [Fx::pdf('stub-1.pdf'), Fx::pdf('stub-2.pdf')],
            'voucher' => Fx::pdf('voucher.pdf'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/apply/review');

    expect($draft->documents()->count())->toBe(5)
        ->and($draft->refresh()->completed_steps)->toBe(5);
});

it('AC-APP-05 requires a photo ID, an SSN card and proof of income', function () {
    [$draft, $token] = Fx::draftThrough(4);

    asApplicant($this, $token)
        ->post('/apply/documents', [])
        ->assertRedirect('/apply/documents')
        ->assertSessionHasErrors(['photo_id', 'ssn_card', 'income']);

    expect($draft->refresh()->completed_steps)->toBe(4);
});

it('AC-APP-07 refuses PHP dressed up as a photo, and keeps the good files sent with it', function () {
    [$draft, $token] = Fx::draftThrough(4);

    asApplicant($this, $token)
        ->post('/apply/documents', [
            'photo_id' => Fx::shell('licence.jpg'),
            'ssn_card' => Fx::png('card.png'),
            'income' => [Fx::pdf('stub.pdf')],
        ])
        ->assertRedirect('/apply/documents')
        ->assertSessionHasErrors(['photo_id' => 'licence.jpg does not look like a JPG file inside. Please check it and try again.'])
        ->assertSessionDoesntHaveErrors(['ssn_card', 'income']);

    // The shell is stored nowhere; the two good files are, so only the ID has
    // to be chosen again.
    expect($draft->documents()->pluck('kind')->sort()->values()->all())->toBe(['income', 'ssn_card'])
        ->and($draft->refresh()->completed_steps)->toBe(4);

    asApplicant($this, $token)
        ->post('/apply/documents', ['photo_id' => Fx::png('licence.png')])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/apply/review');
});

it('AC-APP-08 requires proof of income', function () {
    [, $token] = Fx::draftThrough(4);

    asApplicant($this, $token)
        ->post('/apply/documents', ['photo_id' => Fx::png(), 'ssn_card' => Fx::png('card.png')])
        ->assertSessionHasErrors('income')
        ->assertSessionDoesntHaveErrors(['photo_id', 'ssn_card']);
});

it('AC-APP-16 brings back everything typed, SSN and date of birth included, on a rejection', function () {
    // D-32: safe only because the session is ciphertext.
    expect(config('session.encrypt'))->toBeTrue();

    [, $token] = Fx::draftThrough(0);

    asApplicant($this, $token)
        ->post('/apply/personal', Fx::personalInput(['postal_code' => 'not a zip']))
        ->assertRedirect('/apply/personal')
        ->assertSessionHasErrors('postal_code');

    expect(session()->getOldInput('ssn'))->toBe(Fx::SSN)
        ->and(session()->getOldInput('date_of_birth'))->toBe(Fx::DOB)
        ->and(session()->getOldInput('first_name'))->toBe('Denise');

    asApplicant($this, $token)
        ->get('/apply/personal')
        ->assertSee('value="'.Fx::SSN.'"', false)
        ->assertSee('value="'.Fx::DOB.'"', false)
        ->assertSee('value="Denise"', false)
        ->assertDontSee('enter them again');
});

it('AC-APP-16 lets the browser stop a missing answer before anything is sent', function () {
    [, $token] = Fx::draftThrough(4);

    foreach (['/apply/personal', '/apply/employment', '/apply/rental-history', '/apply/section-8', '/apply/documents'] as $url) {
        $html = asApplicant($this, $token)->get($url)->assertOk()->getContent();

        expect($html)->not->toContain('novalidate', $url)
            ->and($html)->toContain(' required', $url);
    }

    $personal = asApplicant($this, $token)->get('/apply/personal')->getContent();

    expect($personal)->toContain('pattern="\d{5}(-\d{4})?"')
        ->and($personal)->toContain('pattern="\d{3}-?\d{2}-?\d{4}"');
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
        ->post('/apply/personal', Fx::personalInput(['ssn' => '000-12-3456']))
        ->assertSessionHasErrors('ssn');
});

it('stores income as an exact decimal string, never a float', function () {
    [$draft, $token] = Fx::draftThrough(1);

    asApplicant($this, $token)
        ->post('/apply/employment', [
            'employment_status' => 'full_time', 'employer' => 'Acme', 'job_title' => 'Clerk',
            'employed_since' => '2020-01-01', 'employer_phone' => '404-555-0123',
            'monthly_income' => '2450.1',
        ])
        ->assertSessionHasNoErrors();

    expect($draft->refresh()->answerSet()['employment']['monthly_income'])->toBe('2450.10');
});

it('AC-APP-09 asks for voucher details, and the voucher itself, only when there is a voucher', function () {
    [$draft, $token] = Fx::draftThrough(3);

    asApplicant($this, $token)
        ->post('/apply/section-8', ['section8_status' => 'yes'])
        ->assertSessionHasErrors(['housing_authority', 'voucher_bedrooms']);

    asApplicant($this, $token)
        ->post('/apply/section-8', ['section8_status' => 'yes', 'housing_authority' => 'Example HA', 'voucher_bedrooms' => '3'])
        ->assertRedirect('/apply/documents');

    asApplicant($this, $token)->get('/apply/documents')->assertSee('Voucher document');

    asApplicant($this, $token)
        ->post('/apply/section-8', ['section8_status' => 'no'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/apply/documents');

    asApplicant($this, $token)->get('/apply/documents')->assertDontSee('Voucher document');

    // And a crafted post cannot add one.
    asApplicant($this, $token)->post('/apply/documents', [
        'photo_id' => Fx::png(), 'ssn_card' => Fx::png('card.png'), 'income' => [Fx::pdf()],
        'voucher' => Fx::pdf('voucher.pdf'),
    ])->assertRedirect('/apply/review');

    expect($draft->documents()->where('kind', 'voucher')->count())->toBe(0);
});

it('AC-APP-15 says what to do when the files together are too large to send', function () {
    [, $token] = Fx::draftThrough(4);

    // PHP drops the whole body above post_max_size; ValidatePostSize turns
    // that into a 413 before routing. The applicant gets their step back.
    $this->call('POST', '/apply/documents', server: ['CONTENT_LENGTH' => (string) (8 * 1024 ** 4)])
        ->assertRedirect('/apply/documents?too_large=1');

    asApplicant($this, $token)->get('/apply/documents?too_large=1')
        ->assertSee('Those files were too large to send together');
});

it('AC-APP-10 submits, issues a reference, emails the applicant and spends the cookie', function () {
    [$draft, $token] = Fx::draftThrough(5);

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
        ->and($application->completed_steps)->toBe(6)
        ->and($application->certification_version)->toBe('1.0')
        ->and(app(\App\Support\ApplicationCertification::class)->verify('1.0', $application->certification_sha256))->toBeTrue()
        ->and(DB::table('notification_logs')->where('template', 'application_received')->count())->toBe(1)
        // The old token no longer reaches the record.
        ->and(app(ApplicationService::class)->findDraft($token))->toBeNull();

    $this->withSession(['application_reference' => 'APP-1001'])
        ->get('/apply/submitted')->assertOk()->assertSee('APP-1001');
});

it('AC-APP-11 refuses a signature that is not the legal name', function () {
    [$draft, $token] = Fx::draftThrough(5);

    asApplicant($this, $token)
        ->post('/apply/review', [
            'referral_source' => 'website', 'certify_accurate' => '1', 'consent_contact' => '1',
            'consent_esign' => '1', 'typed_signature' => 'D Carter',
        ])
        ->assertSessionHasErrors('typed_signature');

    expect($draft->refresh()->status)->toBe('draft');
});

it('refuses to submit without every certification ticked', function () {
    [, $token] = Fx::draftThrough(5);

    asApplicant($this, $token)
        ->post('/apply/review', ['referral_source' => 'website', 'typed_signature' => 'Denise Carter'])
        ->assertSessionHasErrors(['certify_accurate', 'consent_contact', 'consent_esign']);
});

it('refuses to submit while a required document is missing', function () {
    // Every step done, then the pay stub removed by going back to Documents:
    // the service still checks at signing.
    [$draft] = Fx::draftThrough(5);
    app(ApplicationService::class)->removeDocument($draft, $draft->documents()->where('kind', 'income')->value('id'));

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
    [$draft, $token] = Fx::draftThrough(5);
    $document = $draft->documents()->first();

    asApplicant($this, $token)
        ->post("/apply/documents/{$document->id}/remove")
        ->assertRedirect('/apply/documents');

    expect($draft->documents()->count())->toBe(2);
    Storage::disk('local')->assertMissing($document->stored_path);
});

it('reads no tenant table and loads no script', function () {
    [, $token] = Fx::draftThrough(5);

    foreach (['/apply', '/apply/personal', '/apply/employment', '/apply/rental-history', '/apply/section-8', '/apply/documents', '/apply/review'] as $url) {
        $html = asApplicant($this, $token)->get($url)->assertOk()->getContent();

        expect($html)->not->toContain('<script', $url)
            ->and($html)->not->toContain('data-page', $url);
    }
});
