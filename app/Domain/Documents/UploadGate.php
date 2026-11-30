<?php

namespace App\Domain\Documents;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * What every uploaded file has to get past.  [TDD §6.2, WP-58]
 *
 * Extracted from DocumentVault so the resident vault and the public rental
 * application apply exactly the same rules, rather than two copies that drift —
 * and the application is the one taking files from strangers, so it is the
 * last place a weaker copy should live.
 *
 *   - **Size first**, so nothing larger than the limit is read into memory.
 *   - **Extension and sniffed MIME must agree.** Either alone is trivially
 *     defeated: the browser-supplied MIME is a header, the extension a suffix.
 *     `getMimeType()` sniffs the content.
 *   - **Images are rebuilt from pixels.** A JPEG can carry PHP in an EXIF
 *     comment and the GPS coordinates of somebody's home in its header; a
 *     photo of a driving licence carries both more often than not.
 */
class UploadGate
{
    /**
     * @param  array<string, list<string>>  $accepted  extension => acceptable MIME types
     *
     * @throws InvalidArgumentException with a message that says what to do next
     */
    public function assertAcceptable(UploadedFile $file, array $accepted, int $maxBytes, string $typesMessage): void
    {
        if ($file->getSize() > $maxBytes) {
            $tenths = intdiv((int) $file->getSize() * 10, 1048576);

            throw new InvalidArgumentException(sprintf(
                '%s is %d.%d MB. Documents have to be under %d MB.',
                $file->getClientOriginalName(),
                intdiv($tenths, 10),
                $tenths % 10,
                intdiv($maxBytes, 1048576),
            ));
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType();

        // Both, and they have to agree. A .pdf that reports image/jpeg is
        // either a mistake or an attempt, and neither gets stored.
        if (! array_key_exists($extension, $accepted)) {
            throw new InvalidArgumentException($typesMessage);
        }

        if (! in_array($mime, $accepted[$extension], true)) {
            throw new InvalidArgumentException(sprintf(
                '%s does not look like a %s file inside. Please check it and try again.',
                $file->getClientOriginalName(),
                strtoupper($extension),
            ));
        }
    }

    /**
     * Rebuild a JPEG or PNG from its pixels; null for anything else.
     *
     * The output has no EXIF, so no GPS coordinates and no comment field to
     * hide a payload in. A file claiming to be an image that GD cannot read is
     * rejected rather than stored — it is not an image.
     */
    public function reencodeImage(UploadedFile $file, string $mime): ?string
    {
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($image === false) {
            throw new InvalidArgumentException(
                'That image could not be read. Please re-save it and try again.'
            );
        }

        // PNG keeps its alpha channel; a scanned signature on transparency
        // would otherwise come back with a black background.
        if ($mime === 'image/png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();
        $mime === 'image/png' ? imagepng($image, null, 6) : imagejpeg($image, null, 90);
        $bytes = (string) ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }
}
