<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;

/**
 * Starting a review, approving, or revealing an SSN.  [WP-58]
 *
 * No fields, but still a FormRequest: one per write action is the rule, and it
 * is what puts the capability check in front of the service rather than
 * leaving it to the route group alone.
 */
class ApplicationActionRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
