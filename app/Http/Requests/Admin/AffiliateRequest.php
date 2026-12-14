<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;

/**
 * Affiliate create and update.  [WP-59]
 */
class AffiliateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the affiliate\'s name.',
            'email.email' => 'Enter an email address the invitation can be sent to.',
        ];
    }

    /** @return array<string, mixed> */
    public function attributesForModel(): array
    {
        return [
            ...$this->safe()->only(['name', 'company', 'email', 'phone', 'notes']),
            'active' => $this->boolean('active'),
        ];
    }
}
