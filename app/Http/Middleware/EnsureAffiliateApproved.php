<?php

namespace App\Http\Middleware;

use App\Models\Affiliate;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The affiliate area is for approved affiliates with an active login.  [WP-60, AC-AFF-07]
 *
 * Runs after `role:affiliate`. Sign-in already refuses a suspended account,
 * but a session opened before a suspension would otherwise carry on; this
 * closes it on the next request.
 */
class EnsureAffiliateApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->status !== User::STATUS_ACTIVE || $user->affiliate?->status !== Affiliate::STATUS_APPROVED) {
            abort(403, 'Your affiliate account is not active. Please contact the office.');
        }

        return $next($request);
    }
}
