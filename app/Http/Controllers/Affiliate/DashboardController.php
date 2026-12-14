<?php

namespace App\Http\Controllers\Affiliate;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The affiliate's own area.  [WP-59, D-36]
 *
 * Deliberately empty for now. What affiliates can see and do is still being
 * decided, so this page sends their own name and company and **nothing else**:
 * no tenant, lease, balance, ledger, payment or maintenance data. A later work
 * package grants each piece of access explicitly.
 *
 * The affiliate comes from the session, never the request. There is no route
 * parameter naming one, so there is none to get wrong.
 */
class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $affiliate = $request->user()->affiliate;

        // An affiliate login with no record behind it is a broken account,
        // not a reason to show somebody else's.
        abort_if($affiliate === null, 404);

        return Inertia::render('Affiliate/Dashboard', [
            'affiliate' => $affiliate->only(['name', 'company']),
        ]);
    }
}
