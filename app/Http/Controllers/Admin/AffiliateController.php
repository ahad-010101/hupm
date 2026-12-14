<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Auth\InvitationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AffiliateRequest;
use App\Models\Affiliate;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Affiliates.  [WP-59, D-36]
 *
 * The same shape as housing authorities: a record, and a separate decision to
 * give it a login. What an affiliate can do once signed in is still open; for
 * now it reaches its own record and nothing else.
 */
class AffiliateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Affiliates/Index', [
            'affiliates' => Affiliate::query()
                ->with('user:id,affiliate_id,status')
                ->orderBy('name')
                ->get()
                ->map(fn (Affiliate $a) => [
                    ...$a->only(['id', 'name', 'company', 'email', 'phone', 'active']),
                    // Null means no account has been created at all.
                    'account_status' => $a->user?->status,
                    'is_deletable' => $a->user === null,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Affiliates/Form', ['affiliate' => null]);
    }

    public function store(AffiliateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $affiliate = Affiliate::create($request->attributesForModel());

        $audit->record('affiliate.created', $affiliate, $request->attributesForModel());

        return redirect()
            ->route('admin.affiliates.index')
            ->with('status', "{$affiliate->name} was added.");
    }

    public function edit(Affiliate $affiliate): Response
    {
        return Inertia::render('Admin/Affiliates/Form', [
            'affiliate' => $affiliate->only(['id', 'name', 'company', 'email', 'phone', 'notes', 'active']),
        ]);
    }

    public function update(AffiliateRequest $request, Affiliate $affiliate, AuditLogger $audit): RedirectResponse
    {
        $affiliate->fill($request->attributesForModel());
        $audit->recordChange('affiliate.updated', $affiliate);
        $affiliate->save();

        return redirect()
            ->route('admin.affiliates.index')
            ->with('status', 'Changes saved.');
    }

    public function destroy(Affiliate $affiliate, AuditLogger $audit): RedirectResponse
    {
        if (! $affiliate->isDeletable()) {
            return redirect()->route('admin.affiliates.index')->withErrors([
                'affiliate' => "{$affiliate->name} has a login, so the record cannot be removed. "
                    .'Mark them inactive instead, or suspend the account first.',
            ]);
        }

        $audit->record('affiliate.deleted', $affiliate, $affiliate->only(['name']));
        $affiliate->delete();

        return redirect()
            ->route('admin.affiliates.index')
            ->with('status', 'Affiliate removed.');
    }

    /**
     * Give an affiliate a login.  [WP-59]
     *
     * The same flow as every other invited account: a link, a password they
     * choose, nothing set by us.
     */
    public function invite(Affiliate $affiliate, InvitationService $invitations): RedirectResponse
    {
        if (! $affiliate->email) {
            return redirect()->route('admin.affiliates.index')->withErrors([
                'invite' => "{$affiliate->name} has no email address, so an account cannot be created. "
                    .'Add one first.',
            ]);
        }

        $existing = User::where('affiliate_id', $affiliate->id)->first();

        if ($existing?->status === User::STATUS_ACTIVE) {
            return redirect()->route('admin.affiliates.index')->withErrors([
                'invite' => "{$affiliate->name} already has an account. "
                    .'Use password reset if they cannot sign in.',
            ]);
        }

        if ($existing) {
            // Resend rather than create a second account.
            $invitations->sendSetPasswordLink($existing);
        } else {
            $invitations->inviteAffiliate($affiliate->id, $affiliate->name, $affiliate->email);
        }

        return redirect()->route('admin.affiliates.index')
            ->with('status', "Sent {$affiliate->name} a link to set their password.");
    }
}
