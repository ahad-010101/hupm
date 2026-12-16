<?php

use App\Domain\Affiliates\AffiliateService;
use App\Domain\Auth\InvitationService;
use App\Models\Affiliate;
use App\Models\HousingAuthority;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
|--------------------------------------------------------------------------
| Affiliates in the admin console  [WP-59, WP-60, D-37]
|--------------------------------------------------------------------------
|
| The record, the review of a public sign-up, the invitation and the access
| boundary.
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
        'commission_amount' => '250.00',
    ], $overrides);
}

it('AC-AFF-01 adds an approved affiliate at a fixed commission, without creating an account', function () {
    $before = User::count();

    $this->actingAs($this->admin)
        ->post('/admin/affiliates', affiliatePayload(['commission_amount' => '300']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Dana Reyes was added.');

    $affiliate = Affiliate::sole();

    expect($affiliate->status)->toBe(Affiliate::STATUS_APPROVED)
        ->and($affiliate->source)->toBe(Affiliate::SOURCE_ADMIN)
        ->and($affiliate->commission_amount->toDecimalString())->toBe('300.00')
        ->and($affiliate->referral_code)->toHaveLength(8)
        // Access is a separate, deliberate act.
        ->and(User::count())->toBe($before);
});

it('AC-AFF-01 says what to fix when the form is wrong', function () {
    $this->actingAs($this->admin)
        ->post('/admin/affiliates', affiliatePayload(['name' => '', 'email' => 'not-an-address', 'commission_amount' => '']))
        ->assertSessionHasErrors([
            'name' => "Enter the affiliate's name.",
            'email' => 'Enter an email address the invitation can be sent to.',
            'commission_amount' => 'Enter what a referral pays this affiliate, for example 250.00.',
        ]);

    expect(Affiliate::count())->toBe(0);
});

it('refuses a commission that is not dollars and cents between $0.01 and $10,000.00', function (string $amount) {
    $this->actingAs($this->admin)
        ->post('/admin/affiliates', affiliatePayload(['commission_amount' => $amount]))
        ->assertSessionHasErrors('commission_amount');

    expect(Affiliate::count())->toBe(0);
})->with(['abc', '-5', '0', '10000.01', '250.005', '50%']);

it('AC-AFF-01 edits an affiliate, and a new commission applies from then on', function () {
    $affiliate = Affiliate::factory()->create(['name' => 'Dana Reyes']);

    $this->actingAs($this->admin)
        ->patch("/admin/affiliates/{$affiliate->id}", affiliatePayload(['company' => 'Reyes Homes', 'commission_amount' => '400.00']))
        ->assertRedirect("/admin/affiliates/{$affiliate->id}");

    expect($affiliate->fresh())
        ->company->toBe('Reyes Homes')
        ->and($affiliate->fresh()->commission_amount->toDecimalString())->toBe('400.00');
});

it('D-38 offers the standard commission from Settings when adding or approving an affiliate', function () {
    app(Settings::class)->set('affiliates.default_commission', '275.00');
    $pending = Affiliate::factory()->pending()->create();

    $this->actingAs($this->admin)->get('/admin/affiliates/create')
        ->assertInertia(fn ($page) => $page->where('defaultCommission', '275.00'));

    $this->actingAs($this->admin)->get("/admin/affiliates/{$pending->id}")
        ->assertInertia(fn ($page) => $page->where('defaultCommission', '275.00'));
});

it('D-38 ships with a standard commission of $250.00, editable from the settings screen', function () {
    expect(app(AffiliateService::class)->defaultCommission()->toDecimalString())->toBe('250.00');

    $this->actingAs($this->admin)
        ->patch('/admin/settings', ['key' => 'affiliates.default_commission', 'value' => '300.00'])
        ->assertSessionHasNoErrors();

    expect(app(AffiliateService::class)->defaultCommission()->toDecimalString())->toBe('300.00');

    $this->actingAs($this->admin)
        ->patch('/admin/settings', ['key' => 'affiliates.default_commission', 'value' => '0'])
        ->assertSessionHasErrors('value');
});

it('AC-AFF-01 invites an approved affiliate as one invited account bound to that record', function () {
    $affiliate = Affiliate::factory()->create(['name' => 'Dana Reyes', 'email' => 'dana@reyes.test']);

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
    $affiliate = Affiliate::factory()->create();

    $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/invite");
    $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasNoErrors();

    expect(User::where('affiliate_id', $affiliate->id)->count())->toBe(1)
        ->and(DB::table('notification_logs')->where('template', 'welcome_set_password')->count())->toBe(2);
});

it('AC-AFF-01 refuses to invite an affiliate with no email address', function () {
    $affiliate = Affiliate::factory()->create(['name' => 'Dana Reyes', 'email' => null]);

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasErrors(['invite' => 'Dana Reyes has no email address, so an account cannot be created. Add one first.']);

    expect(User::where('affiliate_id', $affiliate->id)->count())->toBe(0);
});

it('AC-AFF-06 will not invite an affiliate who has not been approved', function () {
    $affiliate = Affiliate::factory()->pending()->create();

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasErrors(['invite' => 'Approve this affiliate before inviting them.']);

    expect(User::where('affiliate_id', $affiliate->id)->count())->toBe(0);
});

it('AC-AFF-01 tells the admin to use password reset for an account already active', function () {
    $affiliate = Affiliate::factory()->create();
    User::factory()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $affiliate->id]);

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/invite")
        ->assertSessionHasErrors('invite');

    expect(User::where('affiliate_id', $affiliate->id)->count())->toBe(1);
});

it('AC-AFF-06 approves a sign-up at a fixed commission and sends the sign-in link', function () {
    $affiliate = Affiliate::factory()->pending()->create(['name' => 'Sam Ortiz', 'email' => 'sam@ortiz.test']);

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/approve", ['commission_amount' => '250.00'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Sam Ortiz is approved and has been sent a link to set their password.');

    $affiliate->refresh();

    expect($affiliate->status)->toBe(Affiliate::STATUS_APPROVED)
        ->and($affiliate->commission_amount->toDecimalString())->toBe('250.00')
        ->and($affiliate->referral_code)->toMatch('/^[A-HJ-NP-Z2-9]{8}$/')
        ->and($affiliate->reviewed_by)->toBe($this->admin->id)
        ->and(User::where('affiliate_id', $affiliate->id)->sole()->status)->toBe(User::STATUS_INVITED);

    expect(DB::table('audit_logs')->where('action', 'affiliate.approved')->exists())->toBeTrue();
});

it('AC-AFF-06 will not approve without a commission', function () {
    $affiliate = Affiliate::factory()->pending()->create();

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/approve", ['commission_amount' => ''])
        ->assertSessionHasErrors(['commission_amount' => 'Enter what a referral pays this affiliate before approving, for example 250.00.']);

    expect($affiliate->fresh()->status)->toBe(Affiliate::STATUS_PENDING);
});

it('AC-AFF-06 rejects a sign-up with a neutral email and no account', function () {
    $affiliate = Affiliate::factory()->pending()->create(['email' => 'sam@ortiz.test']);

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/reject", ['reason' => 'We are not adding affiliates in your area yet.'])
        ->assertSessionHasNoErrors();

    expect($affiliate->fresh())
        ->status->toBe(Affiliate::STATUS_REJECTED)
        ->rejection_reason->toBe('We are not adding affiliates in your area yet.');

    expect(User::where('affiliate_id', $affiliate->id)->exists())->toBeFalse()
        ->and(DB::table('notification_logs')
            ->where('template', 'affiliate_rejected')
            ->where('recipient', 'sam@ortiz.test')
            ->exists())->toBeTrue();
});

it('AC-AFF-06 reviews a sign-up only once', function () {
    $affiliate = Affiliate::factory()->create();

    $this->actingAs($this->admin)
        ->post("/admin/affiliates/{$affiliate->id}/reject")
        ->assertSessionHasErrors(['review' => 'This sign-up has already been reviewed.']);

    expect($affiliate->fresh()->status)->toBe(Affiliate::STATUS_APPROVED);
});

it('AC-AFF-07 suspends an affiliate and their login, and reinstates both', function () {
    $affiliate = Affiliate::factory()->create();
    $user = User::factory()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $affiliate->id]);

    $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/suspend")->assertSessionHasNoErrors();

    expect($affiliate->fresh()->status)->toBe(Affiliate::STATUS_SUSPENDED)
        ->and($user->fresh()->status)->toBe(User::STATUS_SUSPENDED);

    $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/reinstate")->assertSessionHasNoErrors();

    expect($affiliate->fresh()->status)->toBe(Affiliate::STATUS_APPROVED)
        ->and($user->fresh()->status)->toBe(User::STATUS_ACTIVE);
});

it('reinstates a login that never set a password as invited, not active', function () {
    $affiliate = Affiliate::factory()->suspended()->create();
    $user = User::factory()->invited()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $affiliate->id]);
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();

    $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/reinstate");

    expect($user->fresh()->status)->toBe(User::STATUS_INVITED);
});

it('AC-AFF-04 removes an affiliate with no login', function () {
    $affiliate = Affiliate::factory()->create();

    $this->actingAs($this->admin)
        ->delete("/admin/affiliates/{$affiliate->id}")
        ->assertRedirect('/admin/affiliates');

    expect(Affiliate::count())->toBe(0);
});

it('AC-AFF-04 will not remove an affiliate that has a login', function () {
    $affiliate = Affiliate::factory()->create();
    User::factory()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $affiliate->id]);

    $this->actingAs($this->admin)
        ->delete("/admin/affiliates/{$affiliate->id}")
        ->assertSessionHasErrors('affiliate');

    expect(Affiliate::count())->toBe(1);
});

it('lists affiliates with sign-ups waiting first, and filters by status', function () {
    $invited = Affiliate::factory()->create(['name' => 'Ash Kim']);
    Affiliate::factory()->create(['name' => 'Bo Park']);
    Affiliate::factory()->pending()->create(['name' => 'Zed Young']);
    User::factory()->invited()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $invited->id]);

    $this->actingAs($this->admin)
        ->get('/admin/affiliates')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Affiliates/Index')
            ->has('affiliates', 3)
            ->where('affiliates.0.name', 'Zed Young')
            ->where('affiliates.1.name', 'Ash Kim')
            ->where('affiliates.1.account_status', User::STATUS_INVITED)
            ->where('affiliates.1.commission_amount', '250.00')
            ->where('counts.pending', 1)
            ->where('counts.approved', 2));

    $this->actingAs($this->admin)
        ->get('/admin/affiliates?status=pending')
        ->assertInertia(fn ($page) => $page->has('affiliates', 1)->where('filter', 'pending'));
});

it('shows a sign-up with what they wrote, for review', function () {
    $affiliate = Affiliate::factory()->pending()->create();
    $affiliate->forceFill(['signup_note' => 'I run a housing help desk.'])->save();

    $this->actingAs($this->admin)
        ->get("/admin/affiliates/{$affiliate->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Affiliates/Show')
            ->where('affiliate.signup_note', 'I run a housing help desk.')
            ->where('affiliate.referral_link', null));
});

it('keeps the affiliate screens to admins', function (string $role) {
    $user = User::factory()->create(['role' => $role]);
    $affiliate = Affiliate::factory()->pending()->create();

    $this->actingAs($user)->get('/admin/affiliates')->assertForbidden();
    $this->actingAs($user)->post('/admin/affiliates', affiliatePayload())->assertForbidden();
    $this->actingAs($user)->post("/admin/affiliates/{$affiliate->id}/approve", ['commission_amount' => '250.00'])->assertForbidden();

    expect($affiliate->fresh()->status)->toBe(Affiliate::STATUS_PENDING);
})->with(['tenant', 'owner', 'housing_authority', 'vendor', 'affiliate']);

it('sends each invited role an invitation that names its own account', function (string $role, Closure $subject, string $expected) {
    // [WP-59] The subject actually logged for a real invitation, not just the
    // template in isolation: the role has to reach the email.
    $invitations = app(InvitationService::class);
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
    'resident' => ['tenant', fn () => Tenant::factory()->create()->id, 'Set up your resident account'],
    'contractor' => ['vendor', fn () => Vendor::factory()->create()->id, 'Set up your contractor account'],
    'agency' => ['housing_authority', fn () => HousingAuthority::factory()->create()->id, 'Set up your agency account'],
    'affiliate' => ['affiliate', fn () => Affiliate::factory()->create()->id, 'Set up your affiliate account'],
]);
