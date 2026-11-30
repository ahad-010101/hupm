<?php

namespace App\Http\Requests\Public;

/**
 * Step 4 — Section 8 voucher details and any other supporting documents.  [WP-58]
 *
 * The fields that only matter with a voucher are always on the page — there is
 * no JavaScript to show and hide them (D-05) — and are required server-side only
 * when the answer makes them relevant.
 */
class ApplySectionEightRequest extends ApplicationStepRequest
{
    public const STATUSES = [
        'yes' => 'Yes, I have a voucher',
        'pending' => 'I have applied, or my voucher is pending',
        'no' => 'No',
    ];

    protected $redirectRoute = 'public.apply.section-8';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section8_status' => ['required', 'in:yes,no,pending'],
            'housing_authority' => ['nullable', 'required_unless:section8_status,no', 'string', 'max:150'],
            'caseworker_name' => ['nullable', 'string', 'max:150'],
            'caseworker_phone' => ['nullable', 'string', 'max:40'],
            'caseworker_email' => ['nullable', 'email:rfc', 'max:190'],
            'voucher_bedrooms' => ['nullable', 'required_if:section8_status,yes', 'integer', 'min:0', 'max:8'],
            'voucher_expires' => ['nullable', 'date'],
            'tenant_portion' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999'],

            'voucher' => $this->fileRule(),
            'other' => ['nullable', 'array', 'max:3'],
            'other.*' => $this->fileRule(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'housing_authority.required_unless' => 'Tell us which housing authority issued or is processing your voucher.',
            'voucher_bedrooms.required_if' => 'Enter the bedroom size on your voucher.',
            'other.max' => 'Upload up to 3 other documents here.',
        ] + parent::messages();
    }
}
