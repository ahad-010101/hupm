<?php

namespace Tests\Support;

use App\Domain\Applications\ApplicationService;
use App\Models\RentalApplication;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;

/**
 * Real files and ready-made applications for the WP-58 tests.
 *
 * **Real files on disk, never `UploadedFile::fake()`.** The fake guesses its
 * MIME type from the extension, so a test of "extension and content must agree"
 * can never fail with it (tests/Feature/Security/FileUploadTest.php explains
 * the trap). Path separators are normalised because finfo on Windows returns
 * null for a mixed `C:\dir/file`, which would reject the file for the wrong
 * reason and let a test pass while proving nothing.
 */
class ApplicationFixtures
{
    public const SSN = '123-45-6789';

    public const DOB = '1985-04-12';

    public static function open(): void
    {
        app(Settings::class)->set('applications.enabled', true);
    }

    public static function file(string $name, string $mime, string $content): UploadedFile
    {
        $dir = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/');
        $path = $dir.'/hupm-app-'.uniqid().'-'.$name;
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    /** A genuine PNG, built by GD, so it sniffs as image/png. */
    public static function png(string $name = 'id.png'): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 110));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return self::file($name, 'image/png', $bytes);
    }

    /** A minimal PDF. finfo recognises the %PDF- header. */
    public static function pdf(string $name = 'paystub.pdf'): UploadedFile
    {
        return self::file($name, 'application/pdf', "%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\ntrailer<<>>\n%%EOF\n");
    }

    /**
     * PHP wearing a .jpg extension and a claimed image/jpeg header.
     *
     * Deliberately harmless PHP. A real webshell body (`system($_GET[...])`)
     * gets the temp file locked by antivirus on Windows, and finfo then fails
     * to open it — the test would fail for the wrong reason. This still sniffs
     * as text/x-php, which is the disagreement under test.
     */
    public static function shell(string $name = 'id.jpg'): UploadedFile
    {
        return self::file($name, 'image/jpeg', "<?php\necho 'not an image';\n");
    }

    /** Valid step-one input. */
    public static function personalInput(array $overrides = []): array
    {
        return $overrides + [
            'property_choice' => 'other',
            'property_other' => '12 Example Street',
            'desired_move_in' => now()->addMonth()->toDateString(),
            'first_name' => 'Denise',
            'middle_name' => '',
            'last_name' => 'Carter',
            'date_of_birth' => self::DOB,
            'phone' => '(404) 555-0100',
            'email' => 'denise@example.test',
            'street' => '45 Sample Road',
            'unit' => '',
            'city' => 'Decatur',
            'state' => 'GA',
            'postal_code' => '30032',
            'adult_occupants' => '',
            'minor_count' => '2',
            'pets' => '',
            'ssn' => self::SSN,
        ];
    }

    /**
     * A draft carried through the first $steps steps, with its token.
     *
     * Built through the service rather than HTTP, so the tests that are about
     * something else do not re-test the form on the way.
     *
     * @return array{0: RentalApplication, 1: string}
     */
    public static function draftThrough(int $steps, bool $withIncome = true): array
    {
        $service = app(ApplicationService::class);
        [$application, $token] = $service->startDraft();

        if ($steps >= 1) {
            $service->saveStep($application, 'personal', [
                'property_choice' => 'Other: 12 Example Street',
                'desired_move_in' => now()->addMonth()->toDateString(),
                'applicant_name' => 'Denise Carter',
                'email' => 'denise@example.test',
                'phone' => '(404) 555-0100',
            ], [
                'first_name' => 'Denise', 'last_name' => 'Carter', 'date_of_birth' => self::DOB,
                'street' => '45 Sample Road', 'city' => 'Decatur', 'state' => 'GA', 'postal_code' => '30032',
                'minor_count' => 2,
            ], self::SSN);
        }

        if ($steps >= 2) {
            $service->saveStep($application->refresh(), 'employment', [], [
                'employment_status' => 'full_time', 'employer' => 'Acme', 'monthly_income' => '2450.00',
            ]);
        }

        if ($steps >= 3) {
            $service->saveStep($application->refresh(), 'rental-history', [], [
                'current_arrangement' => 'renting', 'current_landlord_name' => 'Ms Landlord',
                'current_landlord_phone' => '404-555-0199', 'reason_for_moving' => 'Closer to work',
            ]);
        }

        if ($steps >= 4) {
            $service->saveStep($application->refresh(), 'section-8', ['section8_status' => 'yes'], [
                'section8_status' => 'yes', 'housing_authority' => 'Example Housing Authority', 'voucher_bedrooms' => 3,
            ]);
        }

        if ($steps >= 5) {
            $service->saveDocuments($application->refresh(), array_filter([
                'photo_id' => self::png('licence.png'),
                'ssn_card' => self::png('card.png'),
                'income' => $withIncome ? [self::pdf()] : null,
            ]));
        }

        return [$application->refresh(), $token];
    }

    /** A fully submitted application. */
    public static function submitted(): RentalApplication
    {
        [$application] = self::draftThrough(5);

        return app(ApplicationService::class)->submit(
            $application,
            'Denise Carter',
            ['source' => 'friend_family', 'name' => 'Rosa'],
            '203.0.113.7',
            'PHPUnit',
        )->refresh();
    }
}
