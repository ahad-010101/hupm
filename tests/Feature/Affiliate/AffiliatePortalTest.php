<?php

use App\Domain\Affiliates\AffiliateService;
use App\Domain\Auth\InvitationService;
use App\Models\Affiliate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

/*
|--------------------------------------------------------------------------
| The affiliate's own area  [WP-59, D-36]
|--------------------------------------------------------------------------
|
| Until the client decides what affiliates are for, an affiliate reaches its
| own name and company and nothing else. These tests hold that boundary.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    $this->affiliate = Affiliate::factory()->create([
        'name' => 'Dana Reyes',
        'company' => 'Reyes Leasing',
        'email' => 'dana@reyes.test',
        'notes' => 'Office-only note.',
    ]);

    $this->user = User::factory()->create([
        'role' => User::ROLE_AFFILIATE,
        'affiliate_id' => $this->affiliate->id,
        'email' => 'dana@reyes.test',
    ]);
});

it('AC-AFF-02 takes an invited affiliate from the link to their own area', function () {
    $this->user->delete();
    $invitations = app(InvitationService::class);

    $account = $invitations->inviteAffiliate($this->affiliate->id, 'Dana Reyes', 'dana@reyes.test');
    $password = 'reyes-leasing-password-1';

    $this->post($invitations->setPasswordUrl($account), [
        'password' => $password,
        'password_confirmation' => $password,
    ]);

    auth()->logout();

    $this->post('/login', ['email' => 'dana@reyes.test', 'password' => $password])
        ->assertRedirect('/affiliate');

    $this->get('/affiliate')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Affiliate/Dashboard')
            ->where('affiliate.name', 'Dana Reyes')
            ->where('affiliate.company', 'Reyes Leasing'));
});

it('AC-AFF-03 sends nothing but the affiliate\'s own name, rate and referral link', function () {
    $this->actingAs($this->user)
        ->get('/affiliate')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Affiliate/Dashboard')
            // [WP-61] The rate and the link are theirs to know; nothing else is.
            ->where('affiliate', [
                'name' => 'Dana Reyes',
                'company' => 'Reyes Leasing',
                'commission_amount' => '250.00',
                'referral_link' => url('/apply?ref='.$this->affiliate->referral_code),
            ])
            ->missing('tenants')
            ->missing('leases')
            ->missing('balance')
            ->missing('ledger')
            ->missing('payments'));

    // Not even the office's own notes about them.
    $this->actingAs($this->user)->get('/affiliate')->assertDontSee('Office-only note.');
});

it('AC-AFF-03 keeps an affiliate out of every other area', function (string $path) {
    $this->actingAs($this->user)->get($path)->assertForbidden();
})->with(['/admin', '/admin/affiliates', '/portal', '/agency', '/work', '/owner']);

it('AC-AFF-03 keeps everyone else out of the affiliate area', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get('/affiliate')
        ->assertForbidden();
})->with(['admin', 'tenant', 'owner', 'housing_authority', 'vendor']);

it('AC-AFF-03 puts no route parameter naming an affiliate under its area', function () {
    $routes = collect(app('router')->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'affiliate/') || $route->uri() === 'affiliate');

    // [WP-61, WP-62] {client} and {withdrawal} are the only parameters, each
    // looked up among the signed-in affiliate's own records (AC-AFF-11). The
    // affiliate itself always comes from the session.
    expect($routes)->not->toBeEmpty()
        ->and($routes->flatMap(fn ($route) => $route->parameterNames())->unique()->sort()->values()->all())->toBe(['client', 'withdrawal']);
});

it('sends a signed-out visitor to the login page', function () {
    $this->get('/affiliate')->assertRedirect('/login');
});

it('does not let a suspended affiliate sign in', function () {
    $this->user->forceFill(['status' => User::STATUS_SUSPENDED, 'password' => bcrypt('reyes-leasing-password-1')])->save();

    $this->post('/login', ['email' => 'dana@reyes.test', 'password' => 'reyes-leasing-password-1']);

    $this->assertGuest();
});

it('AC-AFF-07 refuses the affiliate area unless the affiliate is approved', function (string $status) {
    $this->affiliate->forceFill(['status' => $status])->save();

    $this->actingAs($this->user)->get('/affiliate')->assertForbidden();
})->with(['pending', 'rejected', 'suspended']);

it('AC-AFF-07 closes a session that was open before the suspension', function () {
    $this->actingAs($this->user)->get('/affiliate')->assertOk();

    app(AffiliateService::class)
        ->suspend($this->affiliate, User::factory()->create(['role' => 'admin']));

    $this->actingAs($this->user->fresh())->get('/affiliate')->assertForbidden();
});
