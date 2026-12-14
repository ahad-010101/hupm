<?php

namespace App\Http\Controllers\Public;

use App\Domain\Affiliates\ReferralService;
use App\Domain\Applications\ApplicationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\ApplyDocumentsRequest;
use App\Http\Requests\Public\ApplyEmploymentRequest;
use App\Http\Requests\Public\ApplyPersonalRequest;
use App\Http\Requests\Public\ApplyRentalHistoryRequest;
use App\Http\Requests\Public\ApplySectionEightRequest;
use App\Http\Requests\Public\StartApplicationRequest;
use App\Http\Requests\Public\SubmitApplicationRequest;
use App\Models\RentalApplication;
use App\Support\ApplicationCertification;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use InvalidArgumentException;

/**
 * The online rental application.  [WP-58, reverses NG-7, D-05]
 *
 * Blade and server-side posts, like the contact form. Six steps, each saved
 * as it is completed, so a phone on a weak signal loses one step at worst and
 * somebody can stop to find a pay stub and come back within a week.
 *
 * **Reads no tenant table** (AC-PUB-01, enforced by PublicPagesTest). The
 * home applied for is an address the applicant types, never a choice drawn
 * from vacant units (BR-22). An application turns into a tenant only on the
 * admin side.
 *
 * Validation lives in one FormRequest per step and the rules about what may be
 * saved in ApplicationService; this class maps fields and moves the applicant
 * between pages (I-11).
 */
class ApplicationController extends Controller
{
    public function __construct(
        private readonly ApplicationService $applications,
        private readonly ReferralService $referrals,
    ) {}

    public function start(Request $request): View
    {
        $draft = $this->draft($request);

        // [WP-61] A referral link: /apply?ref=CODE. A valid code is remembered
        // in the browser so the application is credited when it is submitted,
        // perhaps days later. An unknown code is ignored without comment.
        $code = $request->query('ref');
        $referrer = is_string($code) ? $this->referrals->affiliateForCode($code) : null;

        if ($referrer) {
            Cookie::queue(ReferralService::COOKIE, $referrer->referral_code, $this->referrals->cookieMinutes(),
                httpOnly: true, sameSite: 'lax');
        } else {
            $referrer = $this->referrals->affiliateForCode($request->cookie(ReferralService::COOKIE));
        }

        return view('public.apply.start', [
            'referrer' => $referrer ? ($referrer->company ?: $referrer->name) : null,
            'open' => $this->applications->isOpen(),
            'startedAt' => time(),
            'draft' => $draft,
            'continueRoute' => $draft ? 'public.apply.'.$this->applications->nextStep($draft) : null,
        ]);
    }

    public function begin(StartApplicationRequest $request): RedirectResponse
    {
        if (! $this->applications->isOpen()) {
            return redirect()->route('public.apply.start');
        }

        [, $token] = $this->applications->startDraft();

        return redirect()->route('public.apply.personal')
            ->withCookie(Cookie::make(
                ApplicationService::COOKIE,
                $token,
                ApplicationService::COOKIE_MINUTES,
                httpOnly: true,
                sameSite: 'lax',
            ));
    }

    public function personal(Request $request): View|RedirectResponse
    {
        return $this->step($request, 'personal', fn (RentalApplication $a) => [
            'storedProperty' => $a->property_choice,
            'hasSsn' => $a->ssn_last4 !== null,
            'maskedSsn' => $a->maskedSsn(),
        ]);
    }

    public function savePersonal(ApplyPersonalRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $name = trim(implode(' ', array_filter([$data['first_name'], $data['middle_name'] ?? null, $data['last_name']])));

        return $this->save($request, 'personal', 'employment',
            plain: [
                // Stored in property_choice: the column predates the single
                // address field and renaming it buys nothing (no data moves).
                'property_choice' => trim($data['property_address']),
                'desired_move_in' => $data['desired_move_in'],
                'applicant_name' => $name,
                'email' => strtolower(trim($data['email'])),
                'phone' => $data['phone'],
            ],
            answers: [
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'date_of_birth' => $data['date_of_birth'],
                'street' => $data['street'],
                'unit' => $data['unit'] ?? null,
                'city' => $data['city'],
                'state' => $data['state'],
                'postal_code' => $data['postal_code'],
                'adult_occupants' => $data['adult_occupants'] ?? null,
                'minor_count' => (int) $data['minor_count'],
                'pets' => $data['pets'] ?? null,
            ],
            ssn: $data['ssn'] ?? null,
        );
    }

    public function employment(Request $request): View|RedirectResponse
    {
        return $this->step($request, 'employment', fn () => [
            'statuses' => ApplyEmploymentRequest::STATUSES,
        ]);
    }

    public function saveEmployment(ApplyEmploymentRequest $request): RedirectResponse
    {
        $data = $request->validated();

        return $this->save($request, 'employment', 'rental-history',
            plain: [],
            answers: [
                'employment_status' => $data['employment_status'],
                'employer' => $data['employer'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'employed_since' => $data['employed_since'] ?? null,
                'employer_contact_name' => $data['employer_contact_name'] ?? null,
                'employer_phone' => $data['employer_phone'] ?? null,
                'monthly_income' => $this->money($data['monthly_income']),
                'other_income' => $data['other_income'] ?? null,
                'other_income_amount' => $this->money($data['other_income_amount'] ?? null),
            ],
        );
    }

    public function rentalHistory(Request $request): View|RedirectResponse
    {
        return $this->step($request, 'rental-history', fn () => [
            'arrangements' => ApplyRentalHistoryRequest::ARRANGEMENTS,
        ]);
    }

    public function saveRentalHistory(ApplyRentalHistoryRequest $request): RedirectResponse
    {
        $data = $request->validated();

        return $this->save($request, 'rental-history', 'section-8',
            plain: [],
            answers: [
                'current_arrangement' => $data['current_arrangement'],
                'current_landlord_name' => $data['current_landlord_name'] ?? null,
                'current_landlord_phone' => $data['current_landlord_phone'] ?? null,
                'current_since' => $data['current_since'] ?? null,
                'current_rent' => $this->money($data['current_rent'] ?? null),
                'reason_for_moving' => $data['reason_for_moving'],
                'previous_landlord_name' => $data['previous_landlord_name'] ?? null,
                'previous_landlord_phone' => $data['previous_landlord_phone'] ?? null,
                'previous_address' => $data['previous_address'] ?? null,
                'previous_from' => $data['previous_from'] ?? null,
                'previous_to' => $data['previous_to'] ?? null,
                'previous_rent' => $this->money($data['previous_rent'] ?? null),
                'previous_reason_for_leaving' => $data['previous_reason_for_leaving'] ?? null,
                'payment_history' => $data['payment_history'] ?? null,
            ],
        );
    }

    public function sectionEight(Request $request): View|RedirectResponse
    {
        return $this->step($request, 'section-8', fn () => [
            'statuses' => ApplySectionEightRequest::STATUSES,
        ]);
    }

    public function saveSectionEight(ApplySectionEightRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $none = $data['section8_status'] === 'no';

        return $this->save($request, 'section-8', 'documents',
            plain: ['section8_status' => $data['section8_status']],
            // A "no" clears whatever was typed before changing the answer, so
            // the review screen never shows voucher details for somebody who
            // has said they hold none.
            answers: $none ? ['section8_status' => 'no'] : [
                'section8_status' => $data['section8_status'],
                'housing_authority' => $data['housing_authority'] ?? null,
                'caseworker_name' => $data['caseworker_name'] ?? null,
                'caseworker_phone' => $data['caseworker_phone'] ?? null,
                'caseworker_email' => $data['caseworker_email'] ?? null,
                'voucher_bedrooms' => isset($data['voucher_bedrooms']) ? (int) $data['voucher_bedrooms'] : null,
                'voucher_expires' => $data['voucher_expires'] ?? null,
                'tenant_portion' => $this->money($data['tenant_portion'] ?? null),
            ],
        );
    }

    public function documents(Request $request): View|RedirectResponse
    {
        return $this->step($request, 'documents', fn (RentalApplication $a) => [
            'hasVoucher' => $this->hasVoucher($a),
            // Set by the 413 handler in bootstrap/app.php, which runs before
            // the session exists and so cannot flash.
            'tooLarge' => $request->boolean('too_large'),
        ]);
    }

    /**
     * Store every acceptable file; name the ones that were not (AC-APP-15).
     *
     * Not the save() path: there, a refusal rejects the step. Here, what passed
     * is already stored by the time the errors come back, so the page reloads
     * with those files ticked and only the refused ones to choose again.
     */
    public function saveDocuments(ApplyDocumentsRequest $request): RedirectResponse
    {
        if (! $this->applications->isOpen()) {
            return redirect()->route('public.apply.start');
        }

        $draft = $this->draft($request);

        if (! $draft) {
            return $this->lost();
        }

        $uploads = $request->uploads();

        // Somebody who said they hold no voucher has no voucher field on the
        // page; a crafted post does not get to add one.
        if (! $this->hasVoucher($draft)) {
            unset($uploads['voucher']);
        }

        try {
            $errors = $this->applications->saveDocuments($draft, $uploads);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('public.apply.'.$this->applications->nextStep($draft))
                ->withErrors(['upload' => $e->getMessage()]);
        }

        if ($errors !== []) {
            return redirect()->route('public.apply.documents')->withErrors($errors);
        }

        return redirect()->route('public.apply.review');
    }

    public function review(Request $request, ApplicationCertification $certification): View|RedirectResponse
    {
        return $this->step($request, 'review', fn (RentalApplication $a) => [
            'application' => $a,
            'answers' => $a->answerSet(),
            'certification' => $certification->text(),
            'referralSources' => SubmitApplicationRequest::REFERRAL_SOURCES,
            'statusLabels' => [
                'employment' => ApplyEmploymentRequest::STATUSES,
                'arrangement' => ApplyRentalHistoryRequest::ARRANGEMENTS,
                'section8' => ApplySectionEightRequest::STATUSES,
            ],
        ]);
    }

    public function submit(SubmitApplicationRequest $request): RedirectResponse
    {
        if (! $this->applications->isOpen()) {
            return redirect()->route('public.apply.start');
        }

        $draft = $this->draft($request);

        if (! $draft) {
            return $this->lost();
        }

        $data = $request->validated();

        try {
            $application = $this->applications->submit(
                $draft,
                $data['typed_signature'],
                ['source' => $data['referral_source'], 'name' => $data['referral_name'] ?? null],
                (string) $request->ip(),
                (string) $request->userAgent(),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('public.apply.review')
                ->withInput($request->only(['referral_source', 'referral_name']))
                ->withErrors(['typed_signature' => $e->getMessage()]);
        }

        // [WP-61] Credit the affiliate who referred them, if anyone did.
        $this->referrals->attribute($application, $request->cookie(ReferralService::COOKIE));

        return redirect()->route('public.apply.submitted')
            ->with('application_reference', $application->reference)
            ->withCookie(Cookie::forget(ApplicationService::COOKIE));
    }

    public function removeDocument(Request $request, int $document): RedirectResponse
    {
        $draft = $this->draft($request);

        if (! $draft) {
            return $this->lost();
        }

        $this->applications->removeDocument($draft, $document);

        $back = $request->input('return_to');
        $route = array_key_exists((string) $back, RentalApplication::STEPS) ? 'public.apply.'.$back : 'public.apply.documents';

        return redirect()->route($route)->with('status', 'That file has been removed.');
    }

    public function submitted(Request $request): View|RedirectResponse
    {
        $reference = $request->session()->get('application_reference');

        if (! $reference) {
            return redirect()->route('public.apply.start');
        }

        return view('public.apply.submitted', ['reference' => $reference]);
    }

    /**
     * Render a step, or send the applicant somewhere that makes sense.
     *
     * @param  callable(RentalApplication): array<string, mixed>  $extra
     */
    private function step(Request $request, string $step, callable $extra): View|RedirectResponse
    {
        if (! $this->applications->isOpen()) {
            return redirect()->route('public.apply.start');
        }

        $draft = $this->draft($request);

        if (! $draft) {
            return $this->lost();
        }

        // No skipping ahead: a hand-typed URL to step 4 goes to the first step
        // that is not yet finished.
        if (! $this->applications->canOpen($draft, $step)) {
            return redirect()->route('public.apply.'.$this->applications->nextStep($draft));
        }

        $answers = $draft->answerSet();

        return view('public.apply.'.$step, [
            'step' => $step,
            'stepNumber' => RentalApplication::stepNumber($step),
            'steps' => RentalApplication::STEPS,
            'saved' => $answers[$step] ?? [],
            'draft' => $draft,
            'documents' => $this->applications->documentsByKind($draft),
            ...$extra($draft),
        ]);
    }

    /**
     * @param  array<string, mixed>  $plain
     * @param  array<string, mixed>  $answers
     */
    private function save(
        Request $request,
        string $step,
        string $next,
        array $plain,
        array $answers,
        ?string $ssn = null,
    ): RedirectResponse {
        if (! $this->applications->isOpen()) {
            return redirect()->route('public.apply.start');
        }

        $draft = $this->draft($request);

        if (! $draft) {
            return $this->lost();
        }

        try {
            $this->applications->saveStep($draft, $step, $plain, $answers, $ssn);
        } catch (InvalidArgumentException $e) {
            // An out-of-order step. Everything typed comes back (AC-APP-16;
            // the session is encrypted, D-32).
            return redirect()->route('public.apply.'.$step)
                ->withInput($request->input())
                ->withErrors(['upload' => $e->getMessage()]);
        }

        // "Back" is a plain link on each page, not a button here: a half-filled
        // page should not have to pass validation just to go backwards, and
        // every completed step is already saved.
        return redirect()->route('public.apply.'.$next);
    }

    /** Offer the voucher upload only to somebody who holds, or is waiting on, a voucher. */
    private function hasVoucher(RentalApplication $application): bool
    {
        return in_array($application->section8_status, ['yes', 'pending'], true);
    }

    private function draft(Request $request): ?RentalApplication
    {
        return $this->applications->findDraft($request->cookie(ApplicationService::COOKIE));
    }

    private function lost(): RedirectResponse
    {
        return redirect()->route('public.apply.start')
            ->withErrors(['apply' => 'We could not find an application in progress on this device. '
                .'Applications in progress are kept for a week. Please start again.']);
    }

    /** Money as a decimal string, never a float (I-10). Blank stays blank. */
    private function money(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Money::fromString((string) $value)->toDecimalString();
    }
}
