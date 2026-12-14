<?php

use App\Models\Affiliate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
|--------------------------------------------------------------------------
| Affiliates  [WP-59, D-36]
|--------------------------------------------------------------------------
|
| An outside party with its own login. What affiliates do is still open; this
| is the record, the invitation and the access boundary.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    $this->admin = User::factory()->create(['role' => 'admin']);
});

function affiliatePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Dana Reyes',
        'company' => 'Reyes Leasing',
        'email' => 'dana@reyes.test',
        'phone' => '(404) 555-0142',
        'notes' => 'Met at the landlord meetup.',
        'active' => true,
    ], $overrides);
}

it('AC-AFF-01 adds an affiliate without creating an account', function () {
    $before = User::count();

    $this->actingAs($this->admin)
        ->post('/admin/affiliates', affiliatePayload())
        ->assertRedirect('/admin/affiliates')
        ->assertSessionHas('status', 'Dana Reyes was added.');

    $affiliate = Affiliate::sole();

    expect($affiliate->company)->toBe('Reyes Leasing')
        ->and($affiliate->active)->toBeTrue()
        // Access is a separate, deliberate act.
        ->and(User::count())->toBe($before);
});

it('AC-AFF-01 says what to fix when the form is wrong', function () {
    $this->actingAs($this->admin)
        ->post('/admin/affiliates', affiliatePayload(['name' => '', 'email' => 'not-an-address']))
        ->assertSessionHasErrors([
            'name' => "Enter the affiliate's name.",
            'email' => 'Enter an email address the invitation can be sent to.',
        ]);

    expect(Affiliate::count())->toBe(0);
});

it('AC-AFF-01 edits an affiliate and can mark it inactive', function () {
    $affiliate = Affiliate::create(affiliatePayload());

    $this->actingAs($this->admin)
        ->patch("/admin/affiliates/{$affiliate->id}", affiliatePayload(['company' => 'Reyes Homes', 'active' => false]))
        ->assertRedirect('/admin/affiliates');

    expect($affiliate->fresh())
        ->company->toBe('Reyes Homes')
        ->active->toBeFalse();
});

it('AC-AFF-01 invites an affiliate as one invited account bound to that record', function () {
    $affiliate = Affiliate::create(affiliatePayload());

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Sent Dana Reyes a link to set their password.');

    $account = User::where('affiliate_id', $affiliate->id)->sole();

    expect($account->role)->toBe(User::ROLE_AFFILIATE)
        ->and($account->status)->toBe(User::STATUS_INVITED)
        ->and($account->password)->toBeNull()
        // Bound to one affiliate and to nothing else.
        ->and($account->tenant_id)->toBeNull()
        ->and($account->housing_authority_id)->toBeNull()
        ->and($account->vendor_id)->toBeNull();

    expect(DB::table('notification_logs')
        ->where('template', 'welcome_set_password')
        ->where('recipient', 'dana@reyes.test')
        ->exists())->toBeTrue();
});

it('AC-AFF-01 resends the link rather than creating a second account', function () {
    $affiliate = Affiliate::create(affiliatePayload());

    $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/invite");
    $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasNoErrors();

    expect(User::where('affiliate_id', $affiliate->id)->count())->toBe(1)
        ->and(DB::table('notification_logs')->where('template', 'welcome_set_password')->count())->toBe(2);
});

it('AC-AFF-01 refuses to invite an affiliate with no email address', function () {
    $affiliate = Affiliate::create(affiliatePayload(['email' => null]));

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasErrors(['invite' => 'Dana Reyes has no email address, so an account cannot be created. Add one first.']);

    expect(User::where('affiliate_id', $affiliate->id)->count())->toBe(0);
});

it('AC-AFF-01 tells the admin to use password reset for an account already active', function () {
    $affiliate = Affiliate::create(affiliatePayload());
    User::factory()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $affiliate->id]);

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasErrors('invite');

    expect(User::where('affiliate_id', $affiliate->id)->count())->toBe(1);
});

it('AC-AFF-04 removes an affiliate with no login', function () {
    $affiliate = Affiliate::create(affiliatePayload());

    $this->actingAs($this->admin)
        ->delete("/admin/affiliates/{$affiliate->id}")
        ->assertRedirect('/admin/affiliates');

    expect(Affiliate::count())->toBe(0);
});

it('AC-AFF-04 will not remove an affiliate that has a login', function () {
    $affiliate = Affiliate::create(affiliatePayload());
    User::factory()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $affiliate->id]);

    $this->actingAs($this->admin)
        ->delete("/admin/affiliates/{$affiliate->id}")
        ->assertSessionHasErrors('affiliate');

    expect(Affiliate::count())->toBe(1);
});

it('lists affiliates with their login state for the admin', function () {
    $invited = Affiliate::create(affiliatePayload());
    Affiliate::create(affiliatePayload(['name' => 'Ash Kim', 'email' => null]));
    User::factory()->invited()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $invited->id]);

    $this->actingAs($this->admin)
        ->get('/admin/affiliates')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Affiliates/Index')
            ->has('affiliates', 2)
            ->where('affiliates.0.name', 'Ash Kim')
            ->where('affiliates.0.account_status', null)
            ->where('affiliates.1.account_status', User::STATUS_INVITED)
            ->where('affiliates.1.is_deletable', false));
});

it('keeps the affiliate screens to admins', function (string $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/admin/affiliates')->assertForbidden();
    $this->actingAs($user)->post('/admin/affiliates', affiliatePayload())->assertForbidden();

    expect(Affiliate::count())->toBe(0);
})->with(['tenant', 'owner', 'housing_authority', 'vendor', 'affiliate']);

it('sends each invited role an invitation that names its own account', function (string $role, string $column, Closure $subject, string $expected) {
    // [WP-59] The subject actually logged for a real invitation, not just the
    // template in isolation: the role has to reach the email.
    $invitations = app(App\Domain\Auth\InvitationService::class);
    $id = $subject();

    match ($role) {
        'tenant' => $invitations->invite($id, 'Pat Lee', 'pat@example.test'),
        'vendor' => $invitations->inviteVendor($id, 'Pat Lee', 'pat@example.test'),
        'housing_authority' => $invitations->inviteHousingAuthority($id, 'Pat Lee', 'pat@example.test'),
        'affiliate' => $invitations->inviteAffiliate($id, 'Pat Lee', 'pat@example.test'),
    };

    expect(DB::table('notification_logs')
        ->where('template', 'welcome_set_password')
        ->where('recipient', 'pat@example.test')
        ->value('subject'))->toBe($expected);
})->with([
    'resident' => ['tenant', 'tenant_id', fn () => App\Models\Tenant::factory()->create()->id, 'Set up your resident account'],
    'contractor' => ['vendor', 'vendor_id', fn () => App\Models\Vendor::factory()->create()->id, 'Set up your contractor account'],
    'agency' => ['housing_authority', 'housing_authority_id', fn () => App\Models\HousingAuthority::factory()->create()->id, 'Set up your agency account'],
    'affiliate' => ['affiliate', 'affiliate_id', fn () => Affiliate::create(affiliatePayload())->id, 'Set up your affiliate account'],
]);
