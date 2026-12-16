<?php

use App\Domain\Affiliates\ReferralService;
use App\Domain\Applications\ApplicationService;
use App\Models\Affiliate;
use App\Models\AffiliateReferral;
use App\Models\RentalApplication;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApplicationFixtures as Fx;

/*
|--------------------------------------------------------------------------
| An affiliate's clients and who referred whom  [WP-61, D-37]
|--------------------------------------------------------------------------
|
| How an application comes to be credited to an affiliate (the link, an
| email match, the office), what the affiliate then sees of it (the stage,
| nothing else), and that one affiliate never reaches another's clients.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Fx::open();
    Storage::fake('local');
    Mail::fake();
    Queue::fake();

    $this->affiliate = Affiliate::factory()->create(['name' => 'Dana Reyes', 'company' => 'Reyes Leasing']);
    $this->affiliate->forceFill(['referral_code' => 'DANA2345'])->save();
    $this->user = User::factory()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $this->affiliate->id]);
});

/** Sign and submit a ready draft, with whatever cookies the browser carries. */
function submitDraft($test, string $token, ?string $ref = null)
{
    $request = $test->withCookie(ApplicationService::COOKIE, $token);

    if ($ref !== null) {
        $request = $request->withCookie(ReferralService::COOKIE, $ref);
    }

    return $request->post('/apply/review', [
        'referral_source' => 'friend_family',
        'certify_accurate' => '1',
        'consent_contact' => '1',
        'consent_esign' => '1',
        'typed_signature' => 'Denise Carter',
    ]);
}

// --- The referral link ------------------------------------------------------

it('AC-AFF-08 remembers a valid referral code and tells the applicant who referred them', function () {
    $this->get('/apply?ref=dana2345')
        ->assertOk()
        ->assertCookie(ReferralService::COOKIE, 'DANA2345')
        ->assertSee('You were referred by Reyes Leasing')
        ->assertSee('They will never see your answers, your documents');
});

it('AC-AFF-08 ignores an unknown code, or one belonging to an affiliate who is not approved', function (string $code) {
    Affiliate::factory()->suspended()->create()->forceFill(['referral_code' => 'SUSP2345'])->save();

    $this->get('/apply?ref='.$code)
        ->assertOk()
        ->assertCookieMissing(ReferralService::COOKIE)
        ->assertDontSee('You were referred by');
})->with(['NOPE2345', 'SUSP2345', '<script>', '']);

it('AC-AFF-08 credits an application submitted with the referral cookie', function () {
    [$draft, $token] = Fx::draftThrough(5);

    submitDraft($this, $token, 'DANA2345')->assertRedirect('/apply/submitted');

    $referral = AffiliateReferral::sole();

    expect($referral->affiliate_id)->toBe($this->affiliate->id)
        ->and($referral->source)->toBe(AffiliateReferral::SOURCE_LINK)
        ->and($referral->rental_application_id)->toBe($draft->id)
        // The name only, which is what the notice said they would see.
        ->and($referral->name)->toBe('Denise Carter')
        ->and($referral->email)->toBeNull()
        ->and($referral->phone)->toBeNull();

    expect(DB::table('audit_logs')->where('action', 'affiliate.referral.linked')->exists())->toBeTrue();
});

it('does not credit anyone when an application arrives with no referral', function () {
    [, $token] = Fx::draftThrough(5);

    submitDraft($this, $token)->assertRedirect('/apply/submitted');

    expect(AffiliateReferral::count())->toBe(0);
});

it('does not credit an affiliate suspended since the cookie was set', function () {
    [, $token] = Fx::draftThrough(5);
    $this->affiliate->forceFill(['status' => Affiliate::STATUS_SUSPENDED])->save();

    submitDraft($this, $token, 'DANA2345');

    expect(AffiliateReferral::count())->toBe(0);
});

// --- Clients added by hand --------------------------------------------------

it('AC-AFF-09 links a client added by hand when they apply with the same email', function () {
    $client = app(ReferralService::class)->addClient($this->affiliate, [
        'name' => 'Denise C', 'email' => 'DENISE@example.test', 'phone' => null,
    ]);
    [$draft, $token] = Fx::draftThrough(5);

    submitDraft($this, $token);

    expect($client->fresh()->rental_application_id)->toBe($draft->id)
        ->and(AffiliateReferral::count())->toBe(1);
});

it('AC-AFF-09 credits the email match over somebody else\'s link, and the first added wins', function () {
    $other = Affiliate::factory()->create();
    $other->forceFill(['referral_code' => 'OTHR2345'])->save();
    $third = Affiliate::factory()->create();

    $first = app(ReferralService::class)->addClient($this->affiliate, ['name' => 'Denise', 'email' => 'denise@example.test', 'phone' => null]);
    $this->travel(1)->minutes();
    app(ReferralService::class)->addClient($third, ['name' => 'Denise', 'email' => 'denise@example.test', 'phone' => null]);

    [$draft, $token] = Fx::draftThrough(5);
    submitDraft($this, $token, 'OTHR2345');

    expect(RentalApplication::find($draft->id)->affiliateReferral->id)->toBe($first->id)
        ->and(AffiliateReferral::whereNotNull('rental_application_id')->count())->toBe(1);
});

it('AC-AFF-09 lets the office move a credit, and records it', function () {
    $application = Fx::submitted();
    $other = Affiliate::factory()->create(['name' => 'Sam Ortiz']);
    $admin = User::factory()->create(['role' => 'admin']);
    app(ReferralService::class)->attribute($application, 'DANA2345');

    $this->actingAs($admin)
        ->post("/admin/applications/{$application->id}/affiliate", ['affiliate_id' => $other->id])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'This application is now credited to Sam Ortiz.');

    expect($application->fresh()->affiliateReferral->affiliate_id)->toBe($other->id)
        ->and($this->affiliate->referrals()->count())->toBe(0);

    $this->actingAs($admin)
        ->post("/admin/applications/{$application->id}/affiliate", ['affiliate_id' => null])
        ->assertSessionHasNoErrors();

    expect($application->fresh()->affiliateReferral)->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'affiliate.referral.assigned')->count())->toBe(2);
});

it('AC-AFF-09 returns a hand-added client to the affiliate\'s list when the office moves the credit', function () {
    $client = app(ReferralService::class)->addClient($this->affiliate, ['name' => 'Denise', 'email' => 'denise@example.test', 'phone' => null]);
    $application = Fx::submitted();
    app(ReferralService::class)->attribute($application, null);

    app(ReferralService::class)->assign($application, null, User::factory()->create(['role' => 'admin']));

    expect($client->fresh())->not->toBeNull()
        ->rental_application_id->toBeNull();
});

it('AC-AFF-09 only credits an approved affiliate, and only the office can move a credit', function () {
    $application = Fx::submitted();
    $pending = Affiliate::factory()->pending()->create();

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->post("/admin/applications/{$application->id}/affiliate", ['affiliate_id' => $pending->id])
        ->assertSessionHasErrors(['affiliate_id' => 'Choose an approved affiliate, or none.']);

    $this->actingAs($this->user)
        ->post("/admin/applications/{$application->id}/affiliate", ['affiliate_id' => $this->affiliate->id])
        ->assertForbidden();

    expect(AffiliateReferral::count())->toBe(0);
});

// --- What the affiliate sees -------------------------------------------------

it('AC-AFF-10 shows each client\'s stage and nothing from inside the application', function () {
    $application = Fx::submitted();
    $application->forceFill(['decision_reason' => 'Income below the threshold.'])->save();
    app(ReferralService::class)->attribute($application, 'DANA2345');
    app(ReferralService::class)->addClient($this->affiliate, ['name' => 'Marcus Bell', 'email' => 'marcus@example.test', 'phone' => null]);

    $response = $this->actingAs($this->user)->get('/affiliate/clients')->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('Affiliate/Clients')
        ->has('clients', 2)
        ->where('clients.0.name', 'Marcus Bell')
        ->where('clients.0.stage', 'referred')
        ->where('clients.0.editable', true)
        ->where('clients.1.name', 'Denise Carter')
        ->where('clients.1.stage', 'applied')
        ->where('clients.1.editable', false)
        // Somebody who came through the link: their name, not their contact details.
        ->where('clients.1.email', null)
        ->missing('clients.1.application'));

    $props = json_encode($response->viewData('page')['props']);

    foreach (['denise@example.test', 'Income below', 'APP-', 'ssn', 'income', 'voucher', 'answers'] as $secret) {
        expect(stripos($props, $secret))->toBeFalse("The affiliate's props mention {$secret}");
    }
});

it('AC-AFF-10 says "not going ahead" for declined and withdrawn alike', function (string $status) {
    $application = Fx::submitted();
    app(ReferralService::class)->attribute($application, 'DANA2345');
    $application->forceFill(['status' => $status])->save();

    $this->actingAs($this->user)->get('/affiliate/clients')
        ->assertInertia(fn ($page) => $page->where('clients.0.stage', 'closed'));
})->with([RentalApplication::STATUS_DECLINED, RentalApplication::STATUS_WITHDRAWN]);

it('shows the referral link and the counts by stage on the overview', function () {
    app(ReferralService::class)->addClient($this->affiliate, ['name' => 'Marcus Bell', 'email' => null, 'phone' => '404-555-0101']);

    $this->actingAs($this->user)->get('/affiliate')
        ->assertInertia(fn ($page) => $page
            ->component('Affiliate/Dashboard')
            ->where('affiliate.referral_link', url('/apply?ref=DANA2345'))
            ->where('affiliate.commission_amount', '250.00')
            ->where('stages.referred', 1)
            ->where('stages.applied', 0));
});

// --- Managing clients --------------------------------------------------------

it('adds, edits and removes a client who has not applied', function () {
    $this->actingAs($this->user)
        ->post('/affiliate/clients', ['name' => 'Marcus Bell', 'email' => 'marcus@example.test', 'phone' => ''])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/affiliate/clients');

    $client = AffiliateReferral::sole();
    expect($client->source)->toBe(AffiliateReferral::SOURCE_MANUAL);

    $this->actingAs($this->user)
        ->patch("/affiliate/clients/{$client->id}", ['name' => 'Marcus J Bell', 'email' => 'marcus@example.test', 'phone' => '404-555-0101'])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->name)->toBe('Marcus J Bell');

    $this->actingAs($this->user)->delete("/affiliate/clients/{$client->id}")->assertSessionHasNoErrors();

    expect(AffiliateReferral::count())->toBe(0);
});

it('asks for a way to match the client', function () {
    $this->actingAs($this->user)
        ->post('/affiliate/clients', ['name' => 'Marcus Bell', 'email' => '', 'phone' => ''])
        ->assertSessionHasErrors(['email' => 'Enter an email address or a telephone number, so we can match their application to you.']);
});

it('refuses the same client twice', function () {
    $this->actingAs($this->user)->post('/affiliate/clients', ['name' => 'Marcus', 'email' => 'marcus@example.test']);
    $this->actingAs($this->user)
        ->post('/affiliate/clients', ['name' => 'Marcus B', 'email' => 'MARCUS@example.test'])
        ->assertSessionHasErrors(['email' => 'You have already added a client with this email address.']);

    expect(AffiliateReferral::count())->toBe(1);
});

it('AC-AFF-11 freezes a client once they have applied', function () {
    $application = Fx::submitted();
    $referral = app(ReferralService::class)->attribute($application, 'DANA2345');

    $this->actingAs($this->user)
        ->patch("/affiliate/clients/{$referral->id}", ['name' => 'Someone Else', 'email' => 'x@example.test'])
        ->assertSessionHasErrors(['client' => 'This client has applied, so their details can no longer be changed here.']);
    $this->actingAs($this->user)->delete("/affiliate/clients/{$referral->id}")->assertSessionHasErrors('client');

    expect($referral->fresh()->name)->toBe('Denise Carter');
});

it('AC-AFF-11 answers 404 for another affiliate\'s client', function () {
    $other = Affiliate::factory()->create();
    $theirs = app(ReferralService::class)->addClient($other, ['name' => 'Not Yours', 'email' => 'nope@example.test', 'phone' => null]);

    $this->actingAs($this->user)->patch("/affiliate/clients/{$theirs->id}", ['name' => 'Mine', 'email' => 'nope@example.test'])->assertNotFound();
    $this->actingAs($this->user)->delete("/affiliate/clients/{$theirs->id}")->assertNotFound();

    $this->actingAs($this->user)->get('/affiliate/clients')
        ->assertInertia(fn ($page) => $page->has('clients', 0));

    expect($theirs->fresh()->name)->toBe('Not Yours');
});

it('keeps the clients pages to approved affiliates', function () {
    $this->affiliate->forceFill(['status' => Affiliate::STATUS_SUSPENDED])->save();
    $this->actingAs($this->user)->get('/affiliate/clients')->assertForbidden();

    $tenant = User::factory()->create(['role' => 'tenant']);
    $this->actingAs($tenant)->get('/affiliate/clients')->assertForbidden();
});

it('shows the office each affiliate\'s clients and refuses to delete an affiliate who has some', function () {
    app(ReferralService::class)->addClient($this->affiliate, ['name' => 'Marcus Bell', 'email' => 'marcus@example.test', 'phone' => null]);
    $lonely = Affiliate::factory()->create();
    app(ReferralService::class)->addClient($lonely, ['name' => 'Kim', 'email' => 'kim@example.test', 'phone' => null]);
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get("/admin/affiliates/{$this->affiliate->id}")
        ->assertInertia(fn ($page) => $page
            ->has('clients', 1)
            ->where('clients.0.name', 'Marcus Bell')
            ->where('clients.0.stage', 'referred'));

    $this->actingAs($admin)->delete("/admin/affiliates/{$lonely->id}")->assertSessionHasErrors('affiliate');

    expect(Affiliate::whereKey($lonely->id)->exists())->toBeTrue();
});
