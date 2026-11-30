<?php

namespace App\Domain\Applications;

use App\Http\Requests\Public\ApplyEmploymentRequest;
use App\Http\Requests\Public\ApplyRentalHistoryRequest;
use App\Http\Requests\Public\ApplySectionEightRequest;
use App\Http\Requests\Public\SubmitApplicationRequest;
use App\Models\RentalApplication;
use App\Models\RentalApplicationDocument;
use App\Support\ApplicationCertification;
use App\Support\BusinessCalendar;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * The whole application as one download, for the office.  [WP-58, AC-APP-17]
 *
 * A ZIP holding `{REF}-application.pdf` — every answer, the certification and
 * the signature, laid out like the admin page — and each uploaded document,
 * decrypted, named `{REF}-{kind}-{n}.{ext}`.
 *
 * **The Social Security number is masked in the PDF.** A downloaded file sits
 * in a Downloads folder, an email, a printer queue — everywhere the encryption
 * does not reach. The full number stays behind the audited Reveal button. The
 * scanned SSN card is in the ZIP because the office asked for the complete
 * file; that is the client's decision, and every download is audited.
 *
 * The ZIP is assembled in `storage/app/private/tmp` — outside the web root and
 * never the shared system temp directory — and the caller streams it and
 * deletes it. Nothing about the applicant is in the file name on disk.
 */
class ApplicationPacket
{
    public function __construct(
        private readonly ApplicationFileStore $files,
        private readonly ApplicationCertification $certification,
        private readonly BusinessCalendar $calendar,
        private readonly Settings $settings,
    ) {}

    /** What the browser is told to save it as. */
    public function filename(RentalApplication $application): string
    {
        return $application->reference.'-application.zip';
    }

    /**
     * Build the ZIP and return its path. The caller deletes it.
     *
     * @throws RuntimeException when the archive cannot be written
     */
    public function build(RentalApplication $application): string
    {
        $dir = storage_path('app/private/tmp');

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('The temporary folder for application downloads could not be created.');
        }

        $path = $dir.'/'.Str::uuid().'.zip';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('The application download could not be started.');
        }

        try {
            $reference = (string) $application->reference;

            $zip->addFromString("{$reference}-application.pdf", $this->pdf($application));

            foreach ($this->namedDocuments($application) as $name => $document) {
                $zip->addFromString($name, $this->files->read($document));
            }

            if (! $zip->close()) {
                throw new RuntimeException('The application download could not be finished.');
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($path);

            throw $e;
        }

        return $path;
    }

    /** The application form as PDF bytes. */
    public function pdf(RentalApplication $application): string
    {
        return Pdf::loadView('pdf.application', $this->viewData($application))->output();
    }

    /**
     * Everything the PDF shows. Public so a test can render the view and read
     * its text — a compressed PDF stream cannot be searched for what is not in it.
     *
     * @return array<string, mixed>
     */
    public function viewData(RentalApplication $application): array
    {
        $application->loadMissing(['documents', 'reviewer:id,name']);
        $answers = $application->answerSet();
        $version = $application->certification_version;

        return [
            'application' => $application,
            'personal' => $answers['personal'] ?? [],
            'employment' => $answers['employment'] ?? [],
            'rental' => $answers['rental-history'] ?? [],
            'section8' => $answers['section-8'] ?? [],
            'referralName' => $answers['review']['referral_name'] ?? null,
            'referralSource' => SubmitApplicationRequest::REFERRAL_SOURCES[$application->referral_source]
                ?? $application->referral_source,
            'labels' => [
                'employment' => ApplyEmploymentRequest::STATUSES,
                'arrangement' => ApplyRentalHistoryRequest::ARRANGEMENTS,
                'section8' => ApplySectionEightRequest::STATUSES,
            ],
            'ssnMasked' => $application->maskedSsn(),
            'certificationText' => $version ? $this->certification->text($version) : null,
            'certificationIntact' => $version !== null
                && $this->certification->verify($version, (string) $application->certification_sha256),
            'documentNames' => array_map(
                fn (RentalApplicationDocument $d) => $d->kindLabel().' — '.$d->original_name,
                $this->namedDocuments($application),
            ),
            'timezone' => $this->calendar->timezone(),
            'generatedAt' => $this->calendar->now(),
            'company' => $this->settings->string('company.name', config('app.name')),
        ];
    }

    /**
     * Each document under the name it gets inside the ZIP.
     *
     * Built from the reference and kind, never the applicant's own file name,
     * which may well be "Jane Doe SSN.jpg".
     *
     * @return array<string, RentalApplicationDocument>
     */
    private function namedDocuments(RentalApplication $application): array
    {
        $named = [];
        $counts = [];

        foreach ($application->documents->sortBy('id') as $document) {
            $counts[$document->kind] = ($counts[$document->kind] ?? 0) + 1;

            $extension = match ($document->mime_type) {
                'application/pdf' => 'pdf',
                'image/png' => 'png',
                default => 'jpg',
            };

            $named[sprintf('%s-%s-%d.%s', $application->reference, $document->kind, $counts[$document->kind], $extension)] = $document;
        }

        return $named;
    }
}
