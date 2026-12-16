<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use App\Support\Money;

/** Change what a pending commission pays.  [WP-63, AC-AFF-17] */
class AdjustCommissionRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['amount' => ['required', ...AffiliateRequest::amountRules()]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...AffiliateRequest::amountMessages('amount'),
            'amount.required' => 'Enter what this commission should pay, for example 250.00.',
        ];
    }

    public function amount(): Money
    {
        return $this->money('amount');
    }
}
