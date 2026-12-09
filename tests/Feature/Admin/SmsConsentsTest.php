<?php

use App\Domain\Notifications\SmsConsentService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| Text sign-ups in the admin console  [D-35]
|--------------------------------------------------------------------------
|
| Read-only. The office reads it to add numbers to the messaging service and
| to answer a carrier asking for proof of opt-in.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'admin']);

    $service = app(SmsConsentService::class);
    $service->record('Jordan Miller', '+14045550177', '203.0.113.9', 'Test browser');
    $service->record('Ana Lopez', '+16785550142', '203.0.113.10', 'Test browser');
});

it('D-35 lists sign-ups newest first with the wording each agreed to', function () {
    $this->actingAs($this->admin)
        ->get('/admin/sms-consents')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/SmsConsents/Index')
            ->where('consents.total', 2)
            ->where('consents.data.0.name', 'Ana Lopez')
            ->where('consents.data.0.phone', '(678) 555-0142')
            ->where('consents.data.0.consent_version', SmsConsentService::VERSION)
            ->where('consents.data.0.ip_address', '203.0.113.10')
            ->has('consents.data.0.consent_text')
            ->has('consents.data.0.at'));
});

it('D-35 finds a sign-up by name or by number however it is typed', function (string $search) {
    $this->actingAs($this->admin)
        ->get('/admin/sms-consents?search='.urlencode($search))
        ->assertInertia(fn (Assert $page) => $page
            ->where('consents.total', 1)
            ->where('consents.data.0.name', 'Jordan Miller'));
})->with(['jordan', '(404) 555', '0177']);

it('D-35 keeps the list from other roles', function (string $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/admin/sms-consents')->assertForbidden();
})->with(['owner', 'vendor', 'housing_authority']);

it('D-35 sends a visitor who is not signed in to the sign-in page', function () {
    $this->get('/admin/sms-consents')->assertRedirect('/login');
});

it('D-35 offers no way to change or remove a sign-up', function () {
    $routes = collect(app('router')->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'admin/sms-consents'));

    expect($routes->flatMap->methods()->unique()->sort()->values()->all())->toBe(['GET', 'HEAD']);
});
