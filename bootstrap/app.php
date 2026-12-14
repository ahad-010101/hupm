<?php

use App\Exceptions\ImmutableRecordException;
use App\Http\Middleware\EnforceAbsoluteSessionLifetime;
use App\Http\Middleware\EnsureAffiliateApproved;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // [DEVIATION D-05] The eight public pages render in Blade, not Inertia.
        // They are registered against the 'public' middleware group below, which
        // deliberately omits HandleInertiaRequests.
        then: function (): void {
            Route::middleware('public')
                ->group(base_path('routes/public.php'));

            // Webhooks carry no cookie and cannot supply a CSRF token; their
            // authenticity is the request signature. They get no middleware at
            // all rather than CSRF exemptions bolted onto the `web` group,
            // which would weaken every other route to accommodate two.
            Route::group([], base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         | TDD 6.3 security headers, on every response.  [WP-34]
         |
         | Global, not per-group. There are four ways out of this application --
         | the `web` group, the `public` group (D-05), the two webhook routes
         | which have no group at all, and the error responses rendered below.
         | A header attached to a group is missing from at least two of them.
        */
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // Laravel's session.lifetime is an idle timeout that slides forward
            // on every request. FR-AUTH-04 also demands a hard 12-hour ceiling,
            // which nothing in the framework provides.
            EnforceAbsoluteSessionLifetime::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'affiliate.approved' => EnsureAffiliateApproved::class,
        ]);

        // [DEVIATION D-05] The public middleware group is the 'web' stack minus
        // Inertia. Session and CSRF are retained because the contact form posts
        // server-side (FR-PUB-01). Omitting HandleInertiaRequests is what makes
        // AC-PUB-01 structural: a public response has no shared Inertia props to
        // leak a tenant name, balance or lease detail, so the guarantee does not
        // depend on remembering to scrub them.
        $middleware->group('public', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            SubstituteBindings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // FS §18.3 error states.
        //
        // Error pages render in Blade for both pipelines. An Inertia error page
        // needs the JS bundle to have loaded, which is exactly what cannot be
        // relied on when something has already gone wrong — and the public site
        // has no bundle at all (D-05).

        // Ownership violations return 404, never 403. A 403 confirms the record
        // exists, which tells tenant A that tenant B is a customer here
        // (invariant I-9, BR-20). Policies throw ModelNotFound for this reason.
        $exceptions->dontReport(ImmutableRecordException::class);

        // Never flashed back into the session on a validation failure. It has
        // to be here: a FormRequest's own $dontFlash is not what the handler
        // reads when it builds the redirect.
        //
        // [WP-58, D-32] The rental application's SSN, date of birth and typed
        // signature used to be on this list, which meant an applicant who
        // mistyped a ZIP code got those fields back blank and read it as the
        // page wiping the section. Sessions are now encrypted
        // (SESSION_ENCRYPT=true), so flashing them writes ciphertext under
        // APP_KEY — the same protection as the `ssn` column — and nothing
        // typed is lost (AC-APP-16). Passwords stay here: nobody wants a
        // password refilled.
        $exceptions->dontFlash([
            'current_password', 'password', 'password_confirmation',
        ]);

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            // [WP-58, AC-APP-15] Too many documents in one post. PHP drops the
            // whole body above post_max_size, so this is caught by the global
            // ValidatePostSize middleware — before routing and before the
            // session starts, which is why it is matched by path and carries
            // its message in the query string rather than a flash. Files saved
            // on earlier posts are untouched; the page says to send fewer.
            if ($status === 413 && $request->is('apply/*')) {
                return redirect()->to(route('public.apply.documents').'?too_large=1');
            }

            if ($status === 419) {
                // [DEVIATION D-31] An applicant is not signed in and has no
                // account. Sending them to the tenant login would strand
                // somebody halfway through a form on a page that can do nothing
                // for them. Their saved steps live on the draft, reached by
                // their cookie, so the start page offers to carry on.
                if ($request->routeIs('public.apply.*')) {
                    return redirect()->route('public.apply.start')
                        ->with('status', 'Your session timed out. Everything up to your last '
                            .'completed step is saved — choose Continue to carry on.');
                }

                // Session expired. Say what happened and what to do — never a
                // bare "page expired".
                return redirect()->guest(route('login'))
                    ->with('status', 'Your session expired for security. Please sign in again to continue.');
            }

            if ($status === 500 && ! config('app.debug')) {
                // A reference the tenant can quote and an admin can grep for.
                // No stack trace reaches the browser.
                $reference = strtoupper(Str::random(8));

                Log::error('Unhandled exception', [
                    'reference' => $reference,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                    'url' => $request->fullUrl(),
                    'user_id' => $request->user()?->id,
                ]);

                return response()->view('errors.500', ['reference' => $reference], 500);
            }

            return $response;
        });
    })->create();
