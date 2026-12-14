<?php

namespace App\Http\Requests\Admin;

use App\Domain\Affiliates\WithdrawalService;
use App\Http\Requests\BaseFormRequest;
use App\Models\AffiliateWithdrawal;
use Illuminate\Validation\Rule;

/** The office records how it paid a withdrawal.  [WP-62, AC-AFF-15, I-5] */
class MarkWithdrawalPaidRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payout_method' => ['required', Rule::in(array_keys(AffiliateWithdrawal::METHODS))],
            // A check number or a confirmation code, never an account number.
            'payout_reference' => ['nullable', 'string', 'max:60', 'not_regex:'.WithdrawalService::ACCOUNT_NUMBER_PATTERN],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'payout_method.required' => 'Choose how the payment was made.',
            'payout_method.in' => 'Choose how the payment was made.',
            'payout_reference.not_regex' => 'That looks like an account number. Enter a check number or a confirmation code instead.',
            'payout_reference.max' => 'Keep the reference to 60 characters.',
        ];
    }
}
