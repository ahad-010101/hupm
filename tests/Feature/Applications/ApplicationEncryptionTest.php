<?php

use App\Jobs\PruneApplications;
use App\Models\RentalApplication;
use App\Support\Settings;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApplicationFixtures as Fx;

/*
|--------------------------------------------------------------------------
| Applicant data at rest  [WP-58, D-30]
|--------------------------------------------------------------------------
|
| The database is not encrypted on shared hosting (R-12), so the application
| does it. These read the raw rows and the raw files — what a database dump, a
| backup or somebody browsing the hosting panel would see — and check that none
| of it is readable. Plus retention: what the nightly job keeps and deletes.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Fx::open();
    Storage::fake('local');
    Mail::fake();
});

it('D-30 stores the SSN and every answer as ciphertext', function () {
    $application = Fx::submitted();
    $raw = (array) DB::table('rental_applications')->where('id', $application->id)->first();

    foreach (['123-45-6789', '123456789', Fx::DOB, 'Sample Road', 'Acme', '2450.00', 'Ms Landlord', 'Example Housing Authority'] as $secret) {
        expect(json_encode($raw))->not->toContain($secret);
    }
});

it('D-30 stores every uploaded file encrypted on disk', function () {
    $application = Fx::submitted();

    foreach ($application->documents as $document) {
        $bytes = Storage::disk('local')->get($document->stored_path);

        expect($bytes)->not->toStartWith('%PDF')
            ->and($bytes)->not->toContain("\x89PNG")
            ->and($document->stored_path)->toEndWith('.bin')
            // The applicant's own filename never becomes part of a path.
            ->and($document->stored_path)->not->toContain('licence');
    }
});

it('D-30 hides the SSN and answers when a model is serialised', function () {
    $array = Fx::submitted()->toArray();

    expect($array)->not->toHaveKey('ssn')
        ->and($array)->not->toHaveKey('answers')
        ->and($array)->not->toHaveKey('resume_token_hash');
});

it('D-30 never writes the SSN or date of birth into an audit row', function () {
    Fx::submitted();

    $audit = DB::table('audit_logs')->pluck('changes')->implode(' ');

    expect($audit)->not->toContain('6789')
        ->and($audit)->not->toContain(Fx::DOB);
});

it('I-8 keeps decided applications while the retention period is blank, and says so', function () {
    $application = Fx::submitted();
    $application->forceFill(['status' => 'declined', 'decided_at' => now()->subYears(3)])->save();

    (new PruneApplications)->handle(
        app(\App\Domain\Applications\ApplicationService::class),
        app(Settings::class),
        app(\App\Support\AuditLogger::class),
    );

    expect(RentalApplication::whereKey($application->id)->exists())->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'applications.prune.skipped')->count())->toBe(1);
});

it('deletes decided applications once a retention period is set, never approved ones', function () {
    app(Settings::class)->set('applications.retention_days', '365');

    $old = Fx::submitted();
    $old->forceFill(['status' => 'declined', 'decided_at' => now()->subDays(400)])->save();
    $recent = Fx::submitted();
    $recent->forceFill(['status' => 'withdrawn', 'decided_at' => now()->subDays(10)])->save();
    $approved = Fx::submitted();
    $approved->forceFill(['status' => 'approved', 'decided_at' => now()->subDays(900)])->save();
    $path = $old->documents()->first()->stored_path;

    dispatch_sync(new PruneApplications);

    expect(RentalApplication::whereKey($old->id)->exists())->toBeFalse()
        ->and(RentalApplication::whereKey($recent->id)->exists())->toBeTrue()
        ->and(RentalApplication::whereKey($approved->id)->exists())->toBeTrue();
    Storage::disk('local')->assertMissing($path);
});

it('clears abandoned drafts after thirty days whatever the retention setting', function () {
    [$stale] = Fx::draftThrough(1);
    [$fresh] = Fx::draftThrough(1);
    DB::table('rental_applications')->where('id', $stale->id)->update(['updated_at' => now()->subDays(31)]);

    dispatch_sync(new PruneApplications);

    expect(RentalApplication::whereKey($stale->id)->exists())->toBeFalse()
        ->and(RentalApplication::whereKey($fresh->id)->exists())->toBeTrue();
});
