<?php

namespace App\Http\Requests\Public;

/**
 * Step 5 — every document, in one place.  [WP-58, AC-APP-15]
 *
 * Only the shape is checked here: each field is absent, one file, or a list.
 * Whether a file is acceptable — type, size, content agreeing with extension —
 * is decided per file by ApplicationService::saveDocuments() through the
 * UploadGate. A `mimes` rule here would reject the whole post for one bad file
 * and throw away every good one chosen with it, since a browser never refills
 * a file input.
 */
class ApplyDocumentsRequest extends ApplicationStepRequest
{
    /** The upload fields, and whether each takes several files. */
    public const FIELDS = [
        'photo_id' => false,
        'ssn_card' => false,
        'income' => true,
        'voucher' => false,
        'other' => true,
    ];

    protected $redirectRoute = 'public.apply.documents';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];

        foreach (self::FIELDS as $field => $multiple) {
            if ($multiple) {
                $rules[$field] = ['nullable', 'array', 'max:10'];
                $rules[$field.'.*'] = ['nullable'];
            } else {
                $rules[$field] = ['nullable'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            '*.max' => 'That is more files than this section takes. Combine pages into one PDF where you can.',
        ] + parent::messages();
    }

    /**
     * The uploads, kind => file or list of files, nothing else.
     *
     * @return array<string, mixed>
     */
    public function uploads(): array
    {
        $uploads = [];

        foreach (array_keys(self::FIELDS) as $field) {
            $file = $this->file($field);

            if ($file !== null && $file !== []) {
                $uploads[$field] = $file;
            }
        }

        return $uploads;
    }
}
