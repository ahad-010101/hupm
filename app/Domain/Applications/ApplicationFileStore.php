<?php

namespace App\Domain\Applications;

use App\Domain\Documents\UploadGate;
use App\Models\RentalApplication;
use App\Models\RentalApplicationDocument;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Where an applicant's uploads live.  [WP-58, D-30]
 *
 * Not the DocumentVault, which belongs to tenants (`documents.tenant_id` is NOT
 * NULL) and stores plaintext. These are photo IDs and Social Security cards from
 * people who are not tenants and mostly never will be.
 *
 * Each file passes the same UploadGate as the vault — extension and sniffed MIME
 * must agree, images rebuilt from pixels so EXIF and anything hidden in it is
 * gone — and is then **encrypted before it is written**. What sits on disk under
 * `storage/app/private/applications/` is ciphertext: a copy of the directory, a
 * backup, or a hosting-panel file browser yields nothing readable without
 * APP_KEY. The SHA-256 recorded is of the plaintext, so a file can be proven
 * unchanged once decrypted for viewing.
 */
class ApplicationFileStore
{
    /** Larger than any phone photo or a few scanned pages; smaller than the vault's 25 MB. */
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** No DOCX: nobody photographs an ID into a Word file, and it is one more parser to trust. */
    public const ACCEPTED = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    /** Enough for several pay stubs and a couple of extras, not enough to be a file host. */
    public const MAX_FILES_PER_APPLICATION = 15;

    private const DISK = 'local';

    public function __construct(
        private readonly UploadGate $gate,
        private readonly Encrypter $encrypter,
    ) {}

    /** Validate, encrypt and store one upload. Caller owns the transaction. */
    public function store(RentalApplication $application, string $kind, UploadedFile $file): RentalApplicationDocument
    {
        $this->gate->assertAcceptable(
            $file,
            self::ACCEPTED,
            self::MAX_BYTES,
            'Upload a PDF, JPG or PNG file. On an iPhone, a photo saved as HEIC can be '
                .'sent as a JPG by choosing "Most Compatible" under Settings → Camera → Formats.',
        );

        $mime = (string) $file->getMimeType();
        $plain = $this->gate->reencodeImage($file, $mime)
            ?? (string) file_get_contents($file->getRealPath());

        // The path carries nothing about the person or the file: a UUID, and a
        // .bin that is honest about the contents being ciphertext.
        $path = "applications/{$application->id}/".Str::uuid().'.bin';

        Storage::disk(self::DISK)->put($path, $this->encrypter->encryptString($plain));

        $document = new RentalApplicationDocument;
        $document->forceFill([
            'rental_application_id' => $application->id,
            'kind' => $kind,
            'original_name' => substr($file->getClientOriginalName(), 0, 255),
            'stored_path' => $path,
            'mime_type' => $mime,
            'size_bytes' => strlen($plain),
            'sha256' => hash('sha256', $plain),
        ])->save();

        return $document;
    }

    /**
     * The plaintext bytes, verified.
     *
     * A hash mismatch throws rather than serving the file: what was uploaded and
     * what is about to be shown to a reviewer would no longer be the same thing.
     */
    public function read(RentalApplicationDocument $document): string
    {
        $cipher = Storage::disk(self::DISK)->get($document->stored_path);

        if ($cipher === null) {
            throw new RuntimeException("Application file {$document->id} is missing from storage.");
        }

        $plain = $this->encrypter->decryptString($cipher);

        if (! hash_equals($document->sha256, hash('sha256', $plain))) {
            throw new RuntimeException("Application file {$document->id} does not match its recorded hash.");
        }

        return $plain;
    }

    /** Remove every stored file for an application. Rows go with the application (cascade). */
    public function purge(RentalApplication $application): void
    {
        Storage::disk(self::DISK)->deleteDirectory("applications/{$application->id}");
    }

    public function delete(RentalApplicationDocument $document): void
    {
        Storage::disk(self::DISK)->delete($document->stored_path);
        $document->delete();
    }
}
