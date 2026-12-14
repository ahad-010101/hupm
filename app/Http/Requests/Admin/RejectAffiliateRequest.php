<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;

/** Reject a pending affiliate sign-up.  [WP-60, AC-AFF-06] */
class RejectAffiliateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:500']];
    }

    /** The sentence the person receives. Optional; the email reads correctly without one. */
    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
