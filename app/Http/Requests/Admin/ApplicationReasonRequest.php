<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;

/**
 * Declining or withdrawing an application.  [WP-58]
 *
 * A reason is mandatory, as it is for every decision in this system that ends
 * something (markDefaulted, ledger reversals, chargebacks). For a decline it is
 * also the record somebody reads if the decision is ever questioned — which is
 * why the screen asks for a reason tied to the written criteria, not a feeling.
 */
class ApplicationReasonRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'This needs a reason. It is kept with the application.',
            'reason.min' => 'Please say a little more. It is kept with the application.',
        ];
    }
}
