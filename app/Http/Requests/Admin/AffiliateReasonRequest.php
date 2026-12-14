<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;

/** Voiding a commission or turning down a withdrawal, with an optional reason.  [WP-62] */
class AffiliateReasonRequest extends BaseFormRequest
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

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.max' => 'Keep the reason to 500 characters.'];
    }

    public function reason(): string
    {
        return (string) ($this->validated('reason') ?? '');
    }
}
