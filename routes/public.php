<?php

use App\Http\Controllers\Public\AffiliateProgramController;
use App\Http\Controllers\Public\ApplicationController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\HealthController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\SmsOptInController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public routes — Blade, no Inertia  [DEVIATION D-05, WP-18]
|--------------------------------------------------------------------------
|
| Registered against the 'public' middleware group in bootstrap/app.php, which
| omits HandleInertiaRequests. Nothing in this file may return Inertia::render().
|
| BR-22 / AC-PUB-01: no response from this file may contain a tenant name,
| balance, lease detail or maintenance data. Note what that rules out — none of
| these routes reads the tenant tables at all, which is what makes the guarantee
| structural rather than a filter somebody has to remember.
|
*/

Route::get('/', PageController::class)->defaults('slug', 'home')->name('public.home');

Route::get('/about', PageController::class)->defaults('slug', 'about')->name('public.about');

// New with WP-36. Resident-facing: what we handle for the people living in
// our homes, not a pitch to landlords.
Route::get('/services', PageController::class)->defaults('slug', 'services')->name('public.services');

/*
 | Available properties (BR-22). A `listings` section the office maintains —
 | never a query over vacant units, which would publish occupancy.
 */
Route::get('/properties', PageController::class)->defaults('slug', 'properties')->name('public.properties');

Route::get('/resources', PageController::class)->defaults('slug', 'resources')->name('public.resources');

Route::get('/georgia-rental-info', PageController::class)->defaults('slug', 'georgia')->name('public.georgia');

/*
 | The reason the public site is Blade at all: this page must render with no
 | JavaScript, on a poor connection, at the worst possible moment (D-05).
 */
Route::view('/emergency-maintenance', 'public.emergency')->name('public.emergency');

Route::get('/contact', [ContactController::class, 'show'])->name('public.contact');
Route::post('/contact', [ContactController::class, 'store'])
    // AC-PUB-02. Three an hour per address, and the refusal points at the
    // telephone rather than leaving somebody with no way to reach the office.
    ->middleware('throttle:contact')
    ->name('public.contact.send');

/*
 | Text message sign-up (D-35). The web-form opt-in carriers ask to see when
 | they review the client's SMS registration. Records consent; sends nothing.
 */
// [WP-60, D-37] Affiliate sign-up. A pending record only; the office approves.
Route::get('/affiliate-program', [AffiliateProgramController::class, 'show'])->name('public.affiliate-program');
Route::post('/affiliate-program', [AffiliateProgramController::class, 'store'])
    ->middleware('throttle:affiliate-signup')
    ->name('public.affiliate-program.store');

Route::get('/sms', [SmsOptInController::class, 'show'])->name('public.sms');
Route::post('/sms', [SmsOptInController::class, 'store'])
    ->middleware('throttle:sms-opt-in')
    ->name('public.sms.store');

/*
 | Online rental application (WP-58, reverses NG-7).
 |
 | Six steps, each its own GET and POST, so the form works with no JavaScript
 | (D-05) and a dropped connection costs one step rather than the whole thing.
 | A named route per step rather than one `{step}` parameter: every FormRequest
 | redirects to an exact named route on failure, never back() — which follows
 | the Referer header and lands a phone with it stripped on the home page.
 |
 | Reads no tenant table. An application becomes a tenant only on the admin
 | side, by a person (AC-PUB-01 stays structural).
 */
Route::controller(ApplicationController::class)
    ->prefix('apply')
    ->name('public.apply.')
    ->group(function () {
        Route::get('/', 'start')->name('start');
        Route::post('/', 'begin')->middleware('throttle:applications')->name('begin');

        Route::get('/personal', 'personal')->name('personal');
        Route::post('/personal', 'savePersonal')->middleware('throttle:applications')->name('personal.save');

        Route::get('/employment', 'employment')->name('employment');
        Route::post('/employment', 'saveEmployment')->middleware('throttle:applications')->name('employment.save');

        Route::get('/rental-history', 'rentalHistory')->name('rental-history');
        Route::post('/rental-history', 'saveRentalHistory')->middleware('throttle:applications')->name('rental-history.save');

        Route::get('/section-8', 'sectionEight')->name('section-8');
        Route::post('/section-8', 'saveSectionEight')->middleware('throttle:applications')->name('section-8.save');

        // [AC-APP-15] Every upload in one place, after Section 8 so the voucher
        // upload is offered only to somebody who holds one.
        Route::get('/documents', 'documents')->name('documents');
        Route::post('/documents', 'saveDocuments')->middleware('throttle:applications')->name('documents.save');

        Route::get('/review', 'review')->name('review');
        Route::post('/review', 'submit')
            ->middleware(['throttle:applications', 'throttle:application-submissions'])
            ->name('submit');

        Route::post('/documents/{document}/remove', 'removeDocument')
            ->whereNumber('document')->middleware('throttle:applications')->name('documents.remove');

        Route::get('/submitted', 'submitted')->name('submitted');
    });

// /privacypolicy is the address the client publishes (2 Dec 2026). /privacy
// was the original and stays as a permanent redirect, so links already sent
// out or printed keep working.
Route::get('/privacypolicy', PageController::class)->defaults('slug', 'privacy')->name('public.privacy');
Route::permanentRedirect('/privacy', '/privacypolicy');

// /help shows the same policy (client, 2 Dec 2026): it carries the HELP and
// STOP messaging terms. Served from the same content row rather than a copy,
// so one edit in the website editor updates both addresses.
Route::get('/help', PageController::class)->defaults('slug', 'privacy')->name('public.help');

Route::get('/terms', PageController::class)->defaults('slug', 'terms')->name('public.terms');

/*
 | Health (API-PUB-07, D-06). Not a page — JSON, for an uptime monitor.
 |
 | Throttled because it is unauthenticated and touches the database on every
 | call; sixty a minute is far more than any monitor needs and far less than a
 | cheap way to make the database do work.
 */
Route::get('/health', HealthController::class)
    ->middleware('throttle:60,1')
    ->name('public.health');
