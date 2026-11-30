<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;

/**
 * Deleting an application permanently.  [WP-58]
 *
 * The only way anything about an applicant is ever removed, since the client
 * chose to keep applications indefinitely. Irreversible — the files are
 * deleted from disk, not soft-deleted — so the admin types the reference
 * number to confirm, the way a destructive action anywhere should be confirmed:
 * by something you cannot do by reflex.
 */
class DeleteApplicationRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'confirm_reference' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'confirm_reference.required' => 'Type the reference number to confirm.',
            'reason.required' => 'Say why this application is being deleted. Only the reason and reference are kept.',
        ];
    }
}
