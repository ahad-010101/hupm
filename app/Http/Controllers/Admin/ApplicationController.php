<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Applications\ApplicationFileStore;
use App\Domain\Applications\ApplicationPacket;
use App\Domain\Applications\ApplicationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApplicationActionRequest;
use App\Http\Requests\Admin\ApplicationReasonRequest;
use App\Http\Requests\Admin\DeleteApplicationRequest;
use App\Http\Requests\Public\ApplyEmploymentRequest;
use App\Http\Requests\Public\ApplyRentalHistoryRequest;
use App\Http\Requests\Public\ApplySectionEightRequest;
use App\Http\Requests\Public\SubmitApplicationRequest;
use App\Models\Affiliate;
use App\Models\RentalApplication;
use App\Models\RentalApplicationDocument;
use App\Support\ApplicationCertification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Rental applications, for the office.  [WP-58, reverses NG-7]
 *
 * **What is in the props, and what is not.** The decrypted answers are — the
 * reviewer has to read them, and this is the admin console. The SSN is not: it
 * reaches the page only through `revealSsn()`, as a JSON response read once and
 * kept in component state, and every reveal is audited (D-30). Documents are
 * links signed for five minutes, decrypted only while they stream. The whole
 * application downloads as one ZIP through a link signed the same way, with
 * the SSN masked in its PDF (AC-APP-17).
 *
 * Drafts never appear here. Somebody halfway through the form has not applied,
 * and the office has no business reading what they have typed so far.
 */
class ApplicationController extends Controller
{
    private const TABS = ['submitted', 'under_review', 'approved', 'declined', 'withdrawn'];

    public function __construct(private readonly ApplicationService $applications) {}

    public function index(Request $request): Response
    {
        $status = $request->string('status')->value();
        $status = in_array($status, [...self::TABS, 'all'], true) ? $status : 'submitted';

        $applications = RentalApplication::query()
            ->where('status', '!=', RentalApplication::STATUS_DRAFT)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->string('search')->trim()->value(), function ($q, $search) {
                $q->where(fn ($w) => $w->where('applicant_name', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"));
            })
            ->orderByDesc('submitted_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (RentalApplication $a) => [
                'id' => $a->id,
                'reference' => $a->reference,
                'name' => $a->applicant_name,
                'property' => $a->property_choice,
                'submitted_on' => $a->submitted_at?->toDateString(),
                'section8' => $a->section8_status,
                'status' => $a->status,
            ]);

        $counts = RentalApplication::query()
            ->where('status', '!=', RentalApplication::STATUS_DRAFT)
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        return Inertia::render('Admin/Applications/Index', [
            'applications' => $applications,
            'filters' => ['status' => $status, 'search' => $request->string('search')->value()],
            'counts' => $counts,
        ]);
    }

    public function show(RentalApplication $application, ApplicationCertification $certification): Response
    {
        $this->assertNotDraft($application);

        $application->load(['documents', 'reviewer:id,name', 'tenant:id,first_name,last_name', 'affiliateReferral.affiliate:id,name,company']);

        $answers = $application->answerSet();

        return Inertia::render('Admin/Applications/Show', [
            'application' => [
                'id' => $application->id,
                'reference' => $application->reference,
                'status' => $application->status,
                'name' => $application->applicant_name,
                'email' => $application->email,
                'phone' => $application->phone,
                'property' => $application->property_choice,
                'desired_move_in' => $application->desired_move_in?->toDateString(),
                'section8_status' => $application->section8_status,
                'referral_source' => SubmitApplicationRequest::REFERRAL_SOURCES[$application->referral_source] ?? $application->referral_source,
                'referral_name' => $answers['review']['referral_name'] ?? null,
                'ssn_masked' => $application->maskedSsn(),
                'has_ssn' => $application->ssn_last4 !== null,
                'submitted_at' => $application->submitted_at?->toIso8601String(),
                'typed_signature' => $application->typed_signature,
                'signed_ip' => $application->signed_ip,
                'certification_version' => $application->certification_version,
                // Proves the wording on screen at signing is the wording in
                // version control today. False means somebody edited history.
                'certification_intact' => $application->certification_version !== null
                    && $certification->verify($application->certification_version, (string) $application->certification_sha256),
                'reviewer' => $application->reviewer?->name,
                'reviewed_at' => $application->reviewed_at?->toIso8601String(),
                'decided_at' => $application->decided_at?->toIso8601String(),
                'decision_reason' => $application->decision_reason,
                'tenant' => $application->tenant ? [
                    'id' => $application->tenant->id,
                    'name' => $application->tenant->fullName(),
                ] : null,
            ],
            // [WP-61] Who is credited with this referral, and who could be.
            'referral' => $application->affiliateReferral ? [
                'affiliate_id' => $application->affiliateReferral->affiliate_id,
                'name' => $application->affiliateReferral->affiliate?->name,
                'source' => $application->affiliateReferral->source,
            ] : null,
            'affiliateOptions' => Affiliate::query()
                ->where('status', Affiliate::STATUS_APPROVED)
                ->orderBy('name')
                ->get(['id', 'name', 'company']),
            'answers' => [
                'personal' => $answers['personal'] ?? [],
                'employment' => $answers['employment'] ?? [],
                'rental_history' => $answers['rental-history'] ?? [],
                'section_8' => $answers['section-8'] ?? [],
            ],
            'labels' => [
                'employment' => ApplyEmploymentRequest::STATUSES,
                'arrangement' => ApplyRentalHistoryRequest::ARRANGEMENTS,
                'section8' => ApplySectionEightRequest::STATUSES,
            ],
            'downloadUrl' => URL::temporarySignedRoute(
                'admin.applications.download',
                now()->addMinutes(5),
                ['application' => $application->id],
            ),
            'documents' => $application->documents->map(fn (RentalApplicationDocument $d) => [
                'id' => $d->id,
                'kind' => $d->kindLabel(),
                'name' => $d->original_name,
                'size' => $d->size_bytes,
                'url' => URL::temporarySignedRoute(
                    'admin.applications.documents.show',
                    now()->addMinutes(5),
                    ['application' => $application->id, 'document' => $d->id],
                ),
            ])->values(),
        ]);
    }

    public function review(ApplicationActionRequest $request, RentalApplication $application): RedirectResponse
    {
        return $this->act(fn () => $this->applications->beginReview($application, $request->user()),
            'Review started. It has left the dashboard\'s new-application list.');
    }

    public function approve(ApplicationActionRequest $request, RentalApplication $application): RedirectResponse
    {
        return $this->act(fn () => $this->applications->approve($application, $request->user()),
            'Approved. Create the tenant record when you are ready to set up the lease.');
    }

    public function decline(ApplicationReasonRequest $request, RentalApplication $application): RedirectResponse
    {
        return $this->act(fn () => $this->applications->decline($application, $request->user(), $request->validated('reason')),
            'Declined. The reason is kept with the application. Please let the applicant know.');
    }

    public function withdraw(ApplicationReasonRequest $request, RentalApplication $application): RedirectResponse
    {
        return $this->act(fn () => $this->applications->withdraw($application, $request->user(), $request->validated('reason')),
            'Marked as withdrawn.');
    }

    public function destroy(DeleteApplicationRequest $request, RentalApplication $application): RedirectResponse
    {
        $this->assertNotDraft($application);

        if (trim(strtoupper($request->validated('confirm_reference'))) !== strtoupper((string) $application->reference)) {
            throw ValidationException::withMessages([
                'confirm_reference' => 'That does not match '.$application->reference.'. Nothing was deleted.',
            ]);
        }

        $reference = $application->reference;
        $this->applications->destroy($application, $request->user(), $request->validated('reason'));

        return redirect()->route('admin.applications.index')
            ->with('status', "{$reference} and its documents have been deleted permanently.");
    }

    public function revealSsn(ApplicationActionRequest $request, RentalApplication $application): JsonResponse
    {
        $this->assertNotDraft($application);

        return response()->json(['ssn' => $this->applications->revealSsn($application, $request->user())])
            // Belt and braces: nothing between here and the browser keeps it.
            ->header('Cache-Control', 'no-store');
    }

    public function document(
        RentalApplication $application,
        RentalApplicationDocument $document,
        ApplicationFileStore $files,
    ): HttpResponse {
        $this->assertNotDraft($application);

        // I-9: a document addressed through the wrong application is a 404,
        // never a 403 that confirms it exists somewhere else.
        abort_unless($document->rental_application_id === $application->id, 404);

        $this->applications->recordDocumentViewed($application, $document->id);

        $bytes = $files->read($document);
        $extension = match ($document->mime_type) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };

        return response($bytes, 200, [
            'Content-Type' => $document->mime_type,
            // A name built from the reference and kind, never the applicant's
            // own filename, which may well be "Jane Doe SSN.jpg".
            'Content-Disposition' => sprintf(
                'attachment; filename="%s-%s-%d.%s"',
                $application->reference,
                $document->kind,
                $document->id,
                $extension,
            ),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * The whole application as a ZIP: a PDF of every answer, SSN masked, and
     * each document decrypted (AC-APP-17). Audited; assembled outside the web
     * root and deleted once sent.
     */
    public function download(RentalApplication $application, ApplicationPacket $packet): BinaryFileResponse
    {
        $this->assertNotDraft($application);

        $path = $packet->build($application);

        $this->applications->recordDownloaded($application);

        $response = response()->download($path, $packet->filename($application), [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend();

        // A file response marks itself `public` unless told otherwise; nothing
        // between here and the browser may keep a copy of this one.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function act(callable $action, string $status): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['application' => $e->getMessage()]);
        }

        return back()->with('status', $status);
    }

    /** A draft is not an application yet; to the office it does not exist. */
    private function assertNotDraft(RentalApplication $application): void
    {
        abort_if($application->status === RentalApplication::STATUS_DRAFT, 404);
    }
}
