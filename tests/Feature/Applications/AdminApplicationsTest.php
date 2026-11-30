<?php

use App\Domain\Reporting\ExceptionFeed;
use App\Models\RentalApplication;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ApplicationFixtures as Fx;

/*
|--------------------------------------------------------------------------
| Rental applications in the admin console  [WP-58, D-30]
|--------------------------------------------------------------------------
|
| The office reads an application, decides, and — on approval — turns it into
| a tenant record. What is asserted beyond the happy path: the SSN never sits
| in page props, every reveal and every document view is audited, a decline
| needs a reason, and nobody but an admin gets in.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Fx::open();
    Storage::fake('local');
    Mail::fake();

    $this->admin = User::factory()->create(['role' => 'admin']);
});

it('AC-APP-12 lists submitted applications and never a draft', function () {
    $submitted = Fx::submitted();
    Fx::draftThrough(2);

    $this->actingAs($this->admin)
        ->get('/admin/applications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Applications/Index')
            ->where('filters.status', 'submitted')
            ->has('applications.data', 1)
            ->where('applications.data.0.reference', $submitted->reference));
});

it('a draft does not exist as far as the office is concerned', function () {
    [$draft] = Fx::draftThrough(2);

    $this->actingAs($this->admin)->get("/admin/applications/{$draft->id}")->assertNotFound();
});

it('D-30 keeps the SSN out of the page props, showing only the last four', function () {
    $application = Fx::submitted();

    $response = $this->actingAs($this->admin)->get("/admin/applications/{$application->id}")->assertOk();

    $props = json_encode($response->viewData('page')['props']);

    expect($props)->not->toContain('123-45-6789')
        ->and($props)->not->toContain('123456789')
        ->and($props)->toContain('6789');
});

it('D-30 reveals the SSN as JSON, audited, and keeps it out of the session', function () {
    $application = Fx::submitted();

    $this->actingAs($this->admin)
        ->postJson("/admin/applications/{$application->id}/reveal-ssn")
        ->assertOk()
        ->assertJson(['ssn' => Fx::SSN])
        ->assertHeader('Cache-Control', 'no-store, private');

    expect(DB::table('audit_logs')->where('action', 'application.ssn.revealed')->count())->toBe(1)
        ->and(json_encode(session()->all()))->not->toContain('6789');
});

it('starts a review and takes the application off the dashboard', function () {
    $application = Fx::submitted();
    $feed = app(ExceptionFeed::class);

    expect(collect($feed->items())->where('kind', 'new_application')->count())->toBe(1);

    $this->actingAs($this->admin)->post("/admin/applications/{$application->id}/review")->assertSessionHas('status');

    expect($application->refresh()->status)->toBe('under_review')
        ->and($application->reviewed_by_user_id)->toBe($this->admin->id)
        ->and(collect($feed->items())->where('kind', 'new_application')->count())->toBe(0);
});

it('AC-APP-13 will not decline without a reason', function () {
    $application = Fx::submitted();

    $this->actingAs($this->admin)
        ->post("/admin/applications/{$application->id}/decline", ['reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($application->refresh()->status)->toBe('submitted');
});

it('declines with a reason and keeps it, in the audit row too', function () {
    $application = Fx::submitted();

    $this->actingAs($this->admin)
        ->post("/admin/applications/{$application->id}/decline", ['reason' => 'Income below 2.5 times the rent.'])
        ->assertSessionHas('status');

    expect($application->refresh()->status)->toBe('declined')
        ->and($application->decision_reason)->toBe('Income below 2.5 times the rent.')
        ->and($application->decided_at)->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'application.declined')->value('changes'))
        ->toContain('Income below');
});

it('will not approve an application that was declined', function () {
    $application = Fx::submitted();
    $this->actingAs($this->admin)->post("/admin/applications/{$application->id}/decline", ['reason' => 'No vacancy.']);

    $this->actingAs($this->admin)
        ->post("/admin/applications/{$application->id}/approve")
        ->assertSessionHasErrors('application');

    expect($application->refresh()->status)->toBe('declined');
});

it('serves a document decrypted, only through a signed link, and audits it', function () {
    $application = Fx::submitted();
    $document = $application->documents()->where('kind', 'income')->first();
    $url = URL::temporarySignedRoute('admin.applications.documents.show', now()->addMinutes(5), [
        'application' => $application->id, 'document' => $document->id,
    ]);

    $response = $this->actingAs($this->admin)->get($url)->assertOk();

    expect($response->getContent())->toStartWith('%PDF-')
        ->and($response->headers->get('Content-Disposition'))->toContain($application->reference)
        ->and(DB::table('audit_logs')->where('action', 'application.document.downloaded')->count())->toBe(1);

    $this->actingAs($this->admin)
        ->get("/admin/applications/{$application->id}/documents/{$document->id}")
        ->assertForbidden();
});

it('AC-APP-17 downloads the whole application as a ZIP, SSN masked, audited', function () {
    $application = Fx::submitted();
    $ref = $application->reference;

    $url = $this->actingAs($this->admin)->get("/admin/applications/{$application->id}")
        ->assertInertia(fn (Assert $page) => $page->has('downloadUrl'))
        ->viewData('page')['props']['downloadUrl'];

    $response = $this->actingAs($this->admin)->get($url)->assertOk()
        ->assertHeader('Content-Type', 'application/zip')
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($response->headers->get('Content-Disposition'))->toContain("{$ref}-application.zip");

    // Read the archive the response streamed, then check it is gone from disk.
    $path = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }

    expect($names)->toContain("{$ref}-application.pdf", "{$ref}-photo_id-1.png", "{$ref}-ssn_card-1.png", "{$ref}-income-1.pdf")
        ->and($zip->getFromName("{$ref}-application.pdf"))->toStartWith('%PDF-')
        // Decrypted, and byte-for-byte what the store holds.
        ->and($zip->getFromName("{$ref}-income-1.pdf"))
        ->toBe(app(\App\Domain\Applications\ApplicationFileStore::class)->read($application->documents()->where('kind', 'income')->first()));
    $zip->close();
    @unlink($path); // A test response is never sent, so deleteFileAfterSend never runs.

    expect(DB::table('audit_logs')->where('action', 'application.downloaded')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'application.downloaded')->value('changes'))->not->toContain('Denise');

    // The PDF's text: masked SSN, never the full number. Read from the
    // rendered view, since a compressed PDF stream cannot prove an absence.
    $packet = app(\App\Domain\Applications\ApplicationPacket::class);
    $html = view('pdf.application', $packet->viewData($application))->render();

    expect($html)->toContain('6789')
        ->and($html)->not->toContain(Fx::SSN)
        ->and($html)->not->toContain('123456789')
        ->and($html)->toContain('Denise Carter')
        ->and($html)->toContain('$2,450.00');

    // Unsigned, it is refused; and nobody but an admin gets it signed or not.
    $this->actingAs($this->admin)->get("/admin/applications/{$application->id}/download")->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'tenant']))->get($url)->assertForbidden();
});

it('I-9 404s a document addressed through the wrong application', function () {
    $first = Fx::submitted();
    $second = Fx::submitted();
    $document = $first->documents()->first();

    $url = URL::temporarySignedRoute('admin.applications.documents.show', now()->addMinutes(5), [
        'application' => $second->id, 'document' => $document->id,
    ]);

    $this->actingAs($this->admin)->get($url)->assertNotFound();
});

it('AC-APP-14 turns an approved application into a tenant, once', function () {
    $application = Fx::submitted();
    $this->actingAs($this->admin)->post("/admin/applications/{$application->id}/approve");

    $this->actingAs($this->admin)
        ->get("/admin/tenants/create?application={$application->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Tenants/Form')
            ->where('fromApplication.first_name', 'Denise')
            ->where('fromApplication.last_name', 'Carter')
            ->where('fromApplication.email', 'denise@example.test'));

    $payload = [
        'first_name' => 'Denise', 'last_name' => 'Carter', 'email' => 'denise@example.test',
        'phone' => '(404) 555-0100', 'status' => 'active', 'rental_application_id' => $application->id,
    ];

    $this->actingAs($this->admin)->post('/admin/tenants', $payload)->assertSessionHasNoErrors();

    $tenant = Tenant::where('email', 'denise@example.test')->first();
    expect($application->refresh()->tenant_id)->toBe($tenant->id);

    // A second press must not link the same applicant to a second record.
    $this->actingAs($this->admin)
        ->post('/admin/tenants', ['email' => 'other@example.test'] + $payload)
        ->assertSessionHasErrors('rental_application_id');
});

it('deletes an application permanently only when its reference is typed', function () {
    $application = Fx::submitted();
    $this->actingAs($this->admin)->post("/admin/applications/{$application->id}/decline", ['reason' => 'Withdrew by phone.']);
    $paths = $application->documents()->pluck('stored_path');

    $this->actingAs($this->admin)
        ->delete("/admin/applications/{$application->id}", ['confirm_reference' => 'APP-9999', 'reason' => 'Asked us to'])
        ->assertSessionHasErrors('confirm_reference');

    expect(RentalApplication::whereKey($application->id)->exists())->toBeTrue();

    $this->actingAs($this->admin)
        ->delete("/admin/applications/{$application->id}", [
            'confirm_reference' => strtolower($application->reference), 'reason' => 'Applicant asked us to.',
        ])
        ->assertRedirect('/admin/applications');

    expect(RentalApplication::whereKey($application->id)->exists())->toBeFalse()
        ->and(DB::table('rental_application_documents')->count())->toBe(0);

    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }

    $audit = DB::table('audit_logs')->where('action', 'application.deleted')->value('changes');
    expect($audit)->toContain($application->reference)
        ->and($audit)->not->toContain('Denise');
});

it('offers deletion at every status, so a test or duplicate need not be declined first', function () {
    // Client, 30 Nov: the option was hidden until a decision was recorded.
    $application = Fx::submitted();

    $this->actingAs($this->admin)->get("/admin/applications/{$application->id}")->assertOk();

    expect(file_get_contents(resource_path('js/Pages/Admin/Applications/Show.jsx')))
        ->not->toContain("['declined', 'withdrawn'].includes(a.status)");

    $this->actingAs($this->admin)
        ->delete("/admin/applications/{$application->id}", [
            'confirm_reference' => $application->reference, 'reason' => 'Duplicate submission.',
        ])
        ->assertRedirect('/admin/applications');

    expect(RentalApplication::whereKey($application->id)->exists())->toBeFalse();
});

it('keeps everybody but an admin out', function (string $role) {
    $application = Fx::submitted();
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/admin/applications')->assertForbidden();
    $this->actingAs($user)->postJson("/admin/applications/{$application->id}/reveal-ssn")->assertForbidden();
})->with(['tenant', 'owner']);
