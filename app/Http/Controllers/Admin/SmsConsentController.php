<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Notifications\SmsConsentService;
use App\Http\Controllers\Controller;
use App\Models\SmsConsent;
use App\Support\BusinessCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Text message sign-ups from the public /sms page.  [D-35]
 *
 * Read-only, like the audit trail: consent records are evidence, so there is
 * no route to change or remove one. The office reads this to add new numbers
 * to the messaging provider, and to answer a carrier asking for proof of
 * opt-in.
 */
class SmsConsentController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly BusinessCalendar $calendar) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->value());
        $digits = preg_replace('/\D/', '', $search) ?? '';

        $consents = SmsConsent::query()
            ->when($search !== '', function (Builder $q) use ($search, $digits) {
                $q->where(function (Builder $q) use ($search, $digits) {
                    $q->where('name', 'like', '%'.$search.'%');
                    // Numbers are stored as +1XXXXXXXXXX, so match on digits
                    // whatever punctuation the office typed.
                    if (strlen($digits) >= 3) {
                        $q->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (SmsConsent $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => SmsConsentService::formatPhone($c->phone),
                'at' => $c->consented_at?->toIso8601String(),
                'source' => $c->source,
                'consent_version' => $c->consent_version,
                'consent_text' => $c->consent_text,
                'ip_address' => $c->ip_address,
            ]);

        return Inertia::render('Admin/SmsConsents/Index', [
            'consents' => $consents,
            'filters' => ['search' => $search],
            'timezone' => $this->calendar->timezone(),
        ]);
    }
}
