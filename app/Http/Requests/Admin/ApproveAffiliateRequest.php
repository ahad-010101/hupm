<?php

namespace App\Http\Requests\Admin;

use App\Domain\Affiliates\CommissionRate;
use App\Http\Requests\BaseFormRequest;

/** Approve a pending affiliate at a commission rate.  [WP-60, AC-AFF-06] */
class ApproveAffiliateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['commission_rate' => ['required', ...AffiliateRequest::rateRules()]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'commission_rate.required' => 'Enter the commission rate before approving, as a percentage of the first month\'s rent.',
            'commission_rate.regex' => 'Enter the commission rate as a number, for example 50 or 12.5.',
        ];
    }

    public function rateBps(): int
    {
        return CommissionRate::fromPercent((string) $this->validated('commission_rate'));
    }
}
