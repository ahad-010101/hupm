<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use App\Support\Money;

/** Approve a pending affiliate at a fixed commission.  [WP-60, WP-63, AC-AFF-06] */
class ApproveAffiliateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['commission_amount' => ['required', ...AffiliateRequest::amountRules()]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...AffiliateRequest::amountMessages('commission_amount'),
            'commission_amount.required' => 'Enter what a referral pays this affiliate before approving, for example 250.00.',
        ];
    }

    public function commission(): Money
    {
        return $this->money('commission_amount');
    }
}
