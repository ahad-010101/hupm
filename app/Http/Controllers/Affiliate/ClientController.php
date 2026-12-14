<?php

namespace App\Http\Controllers\Affiliate;

use App\Domain\Affiliates\ReferralService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Affiliate\ClientRequest;
use App\Models\AffiliateReferral;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * An affiliate's clients.  [WP-61, AC-AFF-10, AC-AFF-11]
 *
 * Everything is reached through the signed-in affiliate's own referrals, so
 * another affiliate's client does not exist from here: a 404, never a 403
 * (I-9).
 */
class ClientController extends Controller
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function index(Request $request): Response
    {
        $affiliate = $request->user()->affiliate;

        return Inertia::render('Affiliate/Clients', [
            'affiliate' => $affiliate->only(['name', 'company']),
            'clients' => $affiliate->referrals()
                ->with(['application:id,status', 'commission:id,affiliate_referral_id,status'])
                ->latest()
                ->latest('id')
                ->get()
                ->map(fn (AffiliateReferral $r) => [
                    'id' => $r->id,
                    // What they typed, for a client they added; the applicant's
                    // name only, for one the link brought in.
                    'name' => $r->name,
                    'email' => $r->source === AffiliateReferral::SOURCE_MANUAL ? $r->email : null,
                    'phone' => $r->source === AffiliateReferral::SOURCE_MANUAL ? $r->phone : null,
                    'source' => $r->source,
                    'stage' => $this->referrals->stage($r),
                    'added_on' => $r->created_at?->toIso8601String(),
                    'editable' => $r->isEditableByAffiliate(),
                ]),
        ]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        try {
            $this->referrals->addClient($request->user()->affiliate, $request->details());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['email' => $e->getMessage()]);
        }

        return redirect()->route('affiliate.clients.index')->with('status', 'Client added.');
    }

    public function update(ClientRequest $request, int $client): RedirectResponse
    {
        try {
            $this->referrals->updateClient($this->own($request, $client), $request->details());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['client' => $e->getMessage()]);
        }

        return redirect()->route('affiliate.clients.index')->with('status', 'Changes saved.');
    }

    public function destroy(Request $request, int $client): RedirectResponse
    {
        try {
            $this->referrals->removeClient($this->own($request, $client));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['client' => $e->getMessage()]);
        }

        return redirect()->route('affiliate.clients.index')->with('status', 'Client removed.');
    }

    private function own(Request $request, int $id): AffiliateReferral
    {
        return $request->user()->affiliate->referrals()->findOrFail($id);
    }
}
