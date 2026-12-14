<?php

namespace App\Http\Requests\Affiliate;

use App\Http\Requests\BaseFormRequest;
use App\Support\Money;

/** An affiliate asks to be paid.  [WP-62, AC-AFF-14] */
class WithdrawalRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true; // role:affiliate and affiliate.approved guard the route.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount you would like to withdraw.',
            'amount.numeric' => 'Enter the amount as a number, for example 150.00.',
            'amount.gt' => 'Enter an amount greater than zero.',
            'amount.decimal' => 'Enter the amount in dollars and cents, for example 150.00.',
        ];
    }

    public function amount(): Money
    {
        return $this->money('amount');
    }
}
