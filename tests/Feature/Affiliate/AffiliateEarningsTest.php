<?php

use App\Domain\Affiliates\CommissionService;
use App\Domain\Affiliates\EarningsCalculator;
use App\Domain\Affiliates\ReferralService;
use App\Domain\Affiliates\WithdrawalService;
use App\Domain\Applications\ApplicationService;
use App\Domain\Leases\LeaseService;
use App\Exceptions\ImmutableRecordException;
use App\Mail\AffiliateWithdrawalRequestedMail;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliateWithdrawal;
use App\Models\Lease;
use App\Models\RentalApplication;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApplicationFixtures as Fx;

/*
|--------------------------------------------------------------------------
| Commissions and withdrawals  [WP-62, D-37]
|--------------------------------------------------------------------------
|
| A referred client's lease earns a commission at the affiliate's rate of the
| first month's rent. The office approves it; the affiliate asks to be paid;
| the office pays outside HUPM and records how. Nothing is stored as a
| balance (I-1) and nothing about a bank is held (I-5).
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    app(Settings::class)->set('company.email', 'office@heads-up.test');
    Fx::open();
    Storage::fake('local');
    Mail::fake();
    Queue::fake();

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->affiliate = Affiliate::factory()->commission('600.00')->create(['name' => 'Dana Reyes', 'email' => 'dana@reyes.test']);
    $this->affiliate->forceFill(['referral_code' => 'DANA2345'])->save();
    $this->user = User::factory()->create(['role' => User::ROLE_AFFILIATE, 'affiliate_id' => $this->affiliate->id]);
});

/** An application referred by Dana, approved, and turned into a tenant. */
function referredTenant(): Tenant
{
    $application = Fx::submitted();
    app(ReferralService::class)->attribute($application, 'DANA2345');
    $application->forceFill(['status' => RentalApplication::STATUS_APPROVED])->save();

    $tenant = Tenant::factory()->create();
    app(ApplicationService::class)->linkTenant($application, $tenant);

    return $tenant;
}

function leaseFor(Tenant $tenant, array $overrides = []): Lease
{
    return app(LeaseService::class)->create(array_merge([
        'unit_id' => Unit::factory()->create()->id,
        'tenant_id' => $tenant->id,
        'housing_authority_id' => null,
        'start_date' => '2027-01-01',
        'end_date' => '2027-12-31',
        'total_contract_rent' => '1200.00',
        'tenant_portion' => '1200.00',
        'ha_portion' => '0.00',
        'rent_due_day' => 1,
        'grace_period_days' => 5,
        'late_fee_flat' => '50.00',
        'late_fee_daily' => '5.00',
        'late_fee_max' => '150.00',
        'returned_payment_fee' => '35.00',
        'security_deposit' => '0.00',
        'is_subsidised' => false,
        'partial_payment_policy' => 'full_only',
        'partial_requires_approval' => true,
        'ledger_review_required' => false,
        'status' => 'active',
    ], $overrides));
}

/** An approved commission of $600 for Dana. */
function approvedCommission(): AffiliateCommission
{
    $tenant = referredTenant();
    leaseFor($tenant);
    $commission = AffiliateCommission::sole();
    app(CommissionService::class)->approve($commission, test()->admin);

    return $commission->fresh();
}

// --- Earning ----------------------------------------------------------------

it('AC-AFF-12 records one pending commission of the affiliate\'s fixed amount when a referred tenant\'s lease is created', function () {
    leaseFor(referredTenant());

    $commission = AffiliateCommission::sole();

    expect($commission->affiliate_id)->toBe($this->affiliate->id)
        ->and($commission->status)->toBe(AffiliateCommission::STATUS_PENDING)
        ->and($commission->amount->toDecimalString())->toBe('600.00');

    expect(DB::table('audit_logs')->where('action', 'affiliate.commission.earned')->exists())->toBeTrue();
});

it('AC-AFF-12 earns when the lease comes first and the application is linked afterwards', function () {
    $application = Fx::submitted();
    app(ReferralService::class)->attribute($application, 'DANA2345');
    $application->forceFill(['status' => RentalApplication::STATUS_APPROVED])->save();
    $tenant = Tenant::factory()->create();
    leaseFor($tenant);

    expect(AffiliateCommission::count())->toBe(0);

    app(ApplicationService::class)->linkTenant($application, $tenant);

    expect(AffiliateCommission::count())->toBe(1);
});

it('AC-AFF-12 earns once per client: a repeat call, an edit or a second lease adds nothing', function () {
    $tenant = referredTenant();
    $lease = leaseFor($tenant);

    app(CommissionService::class)->earnFor($tenant);
    app(LeaseService::class)->update($lease, ['total_contract_rent' => '1500.00', 'tenant_portion' => '1500.00']);
    app(LeaseService::class)->terminate($lease, now()->toImmutable());
    leaseFor($tenant, ['start_date' => '2028-01-01', 'end_date' => '2028-12-31']);

    expect(AffiliateCommission::count())->toBe(1)
        ->and(AffiliateCommission::sole()->amount->toDecimalString())->toBe('600.00');
});

it('AC-AFF-12 keeps the amount it was earned at when the affiliate\'s amount changes later', function () {
    leaseFor(referredTenant());
    $this->affiliate->forceFill(['commission_amount' => '100.00'])->save();

    expect(AffiliateCommission::sole()->amount->toDecimalString())->toBe('600.00');
});

it('D-38 pays the same fixed amount whatever the rent', function () {
    leaseFor(referredTenant(), ['total_contract_rent' => '1001.00', 'tenant_portion' => '1001.00']);

    expect(AffiliateCommission::sole()->amount->toDecimalString())->toBe('600.00');
});

it('earns nothing while the affiliate has no commission amount', function () {
    $this->affiliate->forceFill(['commission_amount' => null])->save();
    leaseFor(referredTenant());

    expect(AffiliateCommission::count())->toBe(0);
});

it('earns nothing for a draft lease until it is made active', function () {
    $tenant = referredTenant();
    $lease = leaseFor($tenant, ['status' => 'draft']);

    expect(AffiliateCommission::count())->toBe(0);

    app(LeaseService::class)->update($lease, ['status' => 'active']);

    expect(AffiliateCommission::count())->toBe(1);
});

it('earns nothing for a tenant nobody referred, or for a suspended affiliate', function () {
    leaseFor(Tenant::factory()->create());
    expect(AffiliateCommission::count())->toBe(0);

    $tenant = referredTenant();
    $this->affiliate->forceFill(['status' => Affiliate::STATUS_SUSPENDED])->save();
    leaseFor($tenant);

    expect(AffiliateCommission::count())->toBe(0);
});

it('shows the client as leased once a commission stands', function () {
    leaseFor(referredTenant());

    $this->actingAs($this->user)->get('/affiliate/clients')
        ->assertInertia(fn ($page) => $page->where('clients.0.stage', 'leased'));
});

it('AC-AFF-16 refuses to change an approved or void commission\'s amount, or to delete any commission', function (string $status) {
    leaseFor(referredTenant());
    $commission = AffiliateCommission::sole();

    expect(fn () => $commission->fresh()->delete())->toThrow(ImmutableRecordException::class);

    $commission->forceFill(['status' => $status])->save();

    expect(fn () => $commission->fresh()->forceFill(['amount' => '999.00'])->save())->toThrow(ImmutableRecordException::class);
    expect(fn () => $commission->fresh()->forceFill(['lease_id' => 999])->save())->toThrow(ImmutableRecordException::class);
})->with(['approved' => ['approved'], 'void' => ['void']]);

// --- Adjusting a pending commission (WP-63) ----------------------------------

it('AC-AFF-17 lets the office change a pending commission\'s amount, audited with the old and new figures', function () {
    leaseFor(referredTenant());
    $commission = AffiliateCommission::sole();

    $this->actingAs($this->admin)
        ->patch("/admin/affiliate-commissions/{$commission->id}", ['amount' => '275.50'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Commission changed to $275.50.');

    expect($commission->fresh()->amount->toDecimalString())->toBe('275.50')
        ->and(app(EarningsCalculator::class)->summary($this->affiliate)['pending']->toDecimalString())->toBe('275.50');

    $log = DB::table('audit_logs')->where('action', 'affiliate.commission.adjusted')->sole();
    expect(json_decode($log->changes, true))->toMatchArray(['from' => '600.00', 'to' => '275.50']);
});

it('AC-AFF-17 refuses to change a commission once it is approved', function () {
    $commission = approvedCommission();

    $this->actingAs($this->admin)
        ->patch("/admin/affiliate-commissions/{$commission->id}", ['amount' => '100.00'])
        ->assertSessionHasErrors(['commission' => 'Only a commission waiting for approval can be changed. Void this one and record the correction outside HUPM.']);

    expect($commission->fresh()->amount->toDecimalString())->toBe('600.00');
});

it('AC-AFF-17 refuses an amount that is not dollars and cents between $0.01 and $10,000.00', function (string $amount) {
    leaseFor(referredTenant());
    $commission = AffiliateCommission::sole();

    $this->actingAs($this->admin)
        ->patch("/admin/affiliate-commissions/{$commission->id}", ['amount' => $amount])
        ->assertSessionHasErrors('amount');

    expect($commission->fresh()->amount->toDecimalString())->toBe('600.00');
})->with(['zero' => ['0'], 'negative' => ['-5'], 'too large' => ['10000.01'], 'fraction of a cent' => ['250.005'], 'words' => ['lots']]);

it('AC-AFF-17 lets only an admin change a commission', function () {
    leaseFor(referredTenant());
    $commission = AffiliateCommission::sole();

    $this->actingAs($this->user)
        ->patch("/admin/affiliate-commissions/{$commission->id}", ['amount' => '1000.00'])
        ->assertForbidden();

    expect($commission->fresh()->amount->toDecimalString())->toBe('600.00');
});

// --- The office's decision ---------------------------------------------------

it('AC-AFF-13 makes only approved commissions available to withdraw', function () {
    leaseFor(referredTenant());
    $calc = app(EarningsCalculator::class);

    expect($calc->available($this->affiliate)->toDecimalString())->toBe('0.00')
        ->and($calc->summary($this->affiliate)['pending']->toDecimalString())->toBe('600.00');

    $this->actingAs($this->admin)
        ->post('/admin/affiliate-commissions/'.AffiliateCommission::sole()->id.'/approve')
        ->assertSessionHasNoErrors();

    expect($calc->available($this->affiliate)->toDecimalString())->toBe('600.00')
        ->and($calc->summary($this->affiliate)['pending']->toDecimalString())->toBe('0.00');
});

it('voids a commission, with a reason only the office sees', function () {
    leaseFor(referredTenant());
    $commission = AffiliateCommission::sole();

    $this->actingAs($this->admin)
        ->post("/admin/affiliate-commissions/{$commission->id}/void", ['reason' => 'Lease fell through in week one.'])
        ->assertSessionHasNoErrors();

    expect($commission->fresh()->status)->toBe(AffiliateCommission::STATUS_VOID);

    $this->actingAs($this->user)->get('/affiliate/earnings')
        ->assertInertia(fn ($page) => $page->where('commissions.0.status', 'void')->missing('commissions.0.void_reason'));
    $this->actingAs($this->user)->get('/affiliate/earnings')->assertDontSee('Lease fell through');
});

it('will not void a commission the affiliate has already drawn', function () {
    $commission = approvedCommission();
    app(WithdrawalService::class)->request($this->affiliate, Money::fromString('600.00'));

    $this->actingAs($this->admin)
        ->post("/admin/affiliate-commissions/{$commission->id}/void")
        ->assertSessionHasErrors('commission');

    expect($commission->fresh()->status)->toBe(AffiliateCommission::STATUS_APPROVED);
});

it('keeps commission decisions to the office', function () {
    leaseFor(referredTenant());

    $this->actingAs($this->user)
        ->post('/admin/affiliate-commissions/'.AffiliateCommission::sole()->id.'/approve')
        ->assertForbidden();

    expect(AffiliateCommission::sole()->status)->toBe(AffiliateCommission::STATUS_PENDING);
});

// --- Withdrawing -------------------------------------------------------------

it('AC-AFF-14 takes a withdrawal request, emails the office and holds the amount', function () {
    approvedCommission();

    $this->actingAs($this->user)
        ->post('/affiliate/earnings/withdrawals', ['amount' => '250.00'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/affiliate/earnings');

    $withdrawal = AffiliateWithdrawal::sole();

    expect($withdrawal->status)->toBe(AffiliateWithdrawal::STATUS_REQUESTED)
        ->and($withdrawal->amount->toDecimalString())->toBe('250.00')
        ->and(app(EarningsCalculator::class)->available($this->affiliate)->toDecimalString())->toBe('350.00');

    Mail::assertSent(AffiliateWithdrawalRequestedMail::class, fn ($m) => $m->hasTo('office@heads-up.test'));
});

it('AC-AFF-14 refuses more than is available, or less than the minimum, and says what to do', function (string $amount, string $message) {
    approvedCommission();

    $this->actingAs($this->user)
        ->post('/affiliate/earnings/withdrawals', ['amount' => $amount])
        ->assertSessionHasErrors(['amount' => $message]);

    expect(AffiliateWithdrawal::count())->toBe(0);
})->with([
    'too much' => ['600.01', 'You can withdraw up to $600.00. Enter that amount or less.'],
    'too little' => ['49.99', 'The smallest withdrawal is $50.00. Wait until more of your commission is approved, or enter a larger amount.'],
    'nothing' => ['0', 'Enter an amount greater than zero.'],
    'fractions of a cent' => ['10.001', 'Enter the amount in dollars and cents, for example 150.00.'],
]);

it('AC-AFF-14 cannot draw the same money twice', function () {
    approvedCommission();
    $service = app(WithdrawalService::class);

    $service->request($this->affiliate, Money::fromString('400.00'));

    expect(fn () => $service->request($this->affiliate, Money::fromString('400.00')))
        ->toThrow(InvalidArgumentException::class, 'You can withdraw up to $200.00.');

    expect(AffiliateWithdrawal::count())->toBe(1);
});

it('uses the minimum from settings', function () {
    approvedCommission();
    app(Settings::class)->set('affiliates.minimum_withdrawal', '10.00');

    $this->actingAs($this->user)
        ->post('/affiliate/earnings/withdrawals', ['amount' => '20.00'])
        ->assertSessionHasNoErrors();
});

it('lets the affiliate cancel a request that has not been dealt with', function () {
    approvedCommission();
    $withdrawal = app(WithdrawalService::class)->request($this->affiliate, Money::fromString('100.00'));

    $this->actingAs($this->user)->post("/affiliate/earnings/withdrawals/{$withdrawal->id}/cancel")->assertSessionHasNoErrors();

    expect($withdrawal->fresh()->status)->toBe(AffiliateWithdrawal::STATUS_CANCELLED)
        ->and(app(EarningsCalculator::class)->available($this->affiliate)->toDecimalString())->toBe('600.00');
});

it('answers 404 for another affiliate\'s withdrawal', function () {
    $other = Affiliate::factory()->create();
    $theirs = new AffiliateWithdrawal;
    $theirs->forceFill([
        'affiliate_id' => $other->id, 'amount' => '75.00', 'status' => 'requested', 'requested_at' => now(),
    ])->save();

    $this->actingAs($this->user)->post("/affiliate/earnings/withdrawals/{$theirs->id}/cancel")->assertNotFound();

    expect($theirs->fresh()->status)->toBe(AffiliateWithdrawal::STATUS_REQUESTED);
});

// --- Paying ------------------------------------------------------------------

it('AC-AFF-15 marks a withdrawal paid, emails the affiliate, and counts it as paid', function () {
    approvedCommission();
    $withdrawal = app(WithdrawalService::class)->request($this->affiliate, Money::fromString('600.00'));

    $this->actingAs($this->admin)
        ->post("/admin/affiliate-withdrawals/{$withdrawal->id}/pay", ['payout_method' => 'check', 'payout_reference' => 'Check 1042'])
        ->assertSessionHasNoErrors();

    expect($withdrawal->fresh())
        ->status->toBe(AffiliateWithdrawal::STATUS_PAID)
        ->payout_method->toBe('check')
        ->payout_reference->toBe('Check 1042')
        ->decided_by->toBe($this->admin->id);

    $summary = app(EarningsCalculator::class)->summary($this->affiliate);
    expect($summary['paid']->toDecimalString())->toBe('600.00')
        ->and($summary['available']->toDecimalString())->toBe('0.00');

    expect(DB::table('notification_logs')
        ->where('template', 'affiliate_withdrawal_paid')
        ->where('recipient', 'dana@reyes.test')
        ->exists())->toBeTrue();

    expect(app(EarningsCalculator::class)->paidByYear($this->affiliate))->toHaveCount(1);
});

it('AC-AFF-15 refuses a payout reference that looks like an account number (I-5)', function (string $reference) {
    approvedCommission();
    $withdrawal = app(WithdrawalService::class)->request($this->affiliate, Money::fromString('100.00'));

    $this->actingAs($this->admin)
        ->post("/admin/affiliate-withdrawals/{$withdrawal->id}/pay", ['payout_method' => 'bank_transfer', 'payout_reference' => $reference])
        ->assertSessionHasErrors(['payout_reference' => 'That looks like an account number. Enter a check number or a confirmation code instead.']);

    expect($withdrawal->fresh()->status)->toBe(AffiliateWithdrawal::STATUS_REQUESTED);

    // And the service refuses it too, whatever reaches it.
    expect(fn () => app(WithdrawalService::class)->markPaid($withdrawal, 'bank_transfer', $reference, $this->admin))
        ->toThrow(InvalidArgumentException::class);
})->with(['021000021', 'acct 123456789012', 'ref-0000000001']);

it('AC-AFF-15 turns a request down, frees the amount and tells the affiliate', function () {
    approvedCommission();
    $withdrawal = app(WithdrawalService::class)->request($this->affiliate, Money::fromString('600.00'));

    $this->actingAs($this->admin)
        ->post("/admin/affiliate-withdrawals/{$withdrawal->id}/reject", ['reason' => 'Please call us to confirm your mailing address.'])
        ->assertSessionHasNoErrors();

    expect($withdrawal->fresh()->status)->toBe(AffiliateWithdrawal::STATUS_REJECTED)
        ->and(app(EarningsCalculator::class)->available($this->affiliate)->toDecimalString())->toBe('600.00')
        ->and(DB::table('notification_logs')->where('template', 'affiliate_withdrawal_rejected')->exists())->toBeTrue();
});

it('deals with a request only once', function () {
    approvedCommission();
    $withdrawal = app(WithdrawalService::class)->request($this->affiliate, Money::fromString('100.00'));
    app(WithdrawalService::class)->markPaid($withdrawal, 'zelle', 'ZL-55', $this->admin);

    $this->actingAs($this->admin)
        ->post("/admin/affiliate-withdrawals/{$withdrawal->id}/reject")
        ->assertSessionHasErrors(['withdrawal' => 'This withdrawal has already been dealt with.']);

    $this->actingAs($this->user)
        ->post("/affiliate/earnings/withdrawals/{$withdrawal->id}/cancel")
        ->assertSessionHasErrors('withdrawal');

    expect($withdrawal->fresh()->status)->toBe(AffiliateWithdrawal::STATUS_PAID);
});

it('refuses to change a withdrawal\'s amount', function () {
    approvedCommission();
    $withdrawal = app(WithdrawalService::class)->request($this->affiliate, Money::fromString('100.00'));

    expect(fn () => $withdrawal->forceFill(['amount' => '600.00'])->save())->toThrow(ImmutableRecordException::class);
});

// --- Pages -------------------------------------------------------------------

it('shows the affiliate their earnings and nothing about the tenant\'s lease beyond its start', function () {
    approvedCommission();

    $response = $this->actingAs($this->user)->get('/affiliate/earnings')->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('Affiliate/Earnings')
        ->where('summary.available', '600.00')
        ->where('minimum', '50.00')
        ->has('commissions', 1)
        ->where('commissions.0.amount', '600.00')
        ->missing('commissions.0.rate')
        ->missing('commissions.0.base')
        ->where('commissions.0.client', 'Denise Carter'));

    $props = json_encode($response->viewData('page')['props']);

    foreach (['tenant_portion', 'ha_portion', 'contract_rent', '1200', 'housing', 'unit', 'balance', 'ledger'] as $secret) {
        expect(stripos($props, $secret))->toBeFalse("The affiliate's earnings mention {$secret}");
    }
});

it('lists open requests for the office, oldest first', function () {
    approvedCommission();
    app(WithdrawalService::class)->request($this->affiliate, Money::fromString('100.00'));
    $this->travel(1)->hours();
    app(WithdrawalService::class)->request($this->affiliate, Money::fromString('200.00'));

    $this->actingAs($this->admin)->get('/admin/affiliate-withdrawals')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Affiliates/Withdrawals')
            ->has('withdrawals', 2)
            ->where('withdrawals.0.amount', '100.00')
            ->where('withdrawals.0.affiliate.name', 'Dana Reyes'));

    $this->actingAs($this->user)->get('/admin/affiliate-withdrawals')->assertForbidden();
});

it('shows the office an affiliate\'s commissions, withdrawals and totals', function () {
    approvedCommission();
    app(WithdrawalService::class)->request($this->affiliate, Money::fromString('100.00'));

    $this->actingAs($this->admin)->get("/admin/affiliates/{$this->affiliate->id}")
        ->assertInertia(fn ($page) => $page
            ->has('commissions', 1)
            ->has('withdrawals', 1)
            ->where('summary.available', '500.00')
            ->where('summary.requested', '100.00')
            ->where('clients.0.stage', 'leased'));
});

it('will not move the credit for an application that has earned a commission', function () {
    leaseFor(referredTenant());
    $application = RentalApplication::sole();

    $this->actingAs($this->admin)
        ->post("/admin/applications/{$application->id}/affiliate", ['affiliate_id' => null])
        ->assertSessionHasErrors('affiliate_id');

    expect($application->fresh()->affiliateReferral)->not->toBeNull();
});
