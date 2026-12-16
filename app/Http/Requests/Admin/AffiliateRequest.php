<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use App\Models\Affiliate;
use App\Support\Money;

/**
 * Affiliate create and update.  [WP-59, WP-60]
 *
 * An affiliate the admin adds is approved from the start, so it needs the
 * fixed amount a referral pays them (D-38). On edit the amount is required
 * once the affiliate is past review; a pending sign-up gets its amount when it
 * is approved.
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
        $affiliate = $this->route('affiliate');
        $needsAmount = ! $affiliate instanceof Affiliate
            || in_array($affiliate->status, [Affiliate::STATUS_APPROVED, Affiliate::STATUS_SUSPENDED], true);

        return [
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'commission_amount' => [$needsAmount ? 'required' : 'nullable', ...self::amountRules()],
        ];
    }

    /**
     * A commission amount: dollars and cents, more than zero, at most
     * $10,000.00 (AffiliateService::MAX_COMMISSION). Shared by every form that
     * sets one.
     *
     * @return list<string>
     */
    public static function amountRules(): array
    {
        return ['numeric', 'gt:0', 'max:10000', 'decimal:0,2'];
    }

    /**
     * Messages for amountRules(), under the given field name.
     *
     * @return array<string, string>
     */
    public static function amountMessages(string $field): array
    {
        return [
            "{$field}.required" => 'Enter what a referral pays this affiliate, for example 250.00.',
            "{$field}.numeric" => 'Enter the commission as an amount in dollars, for example 250.00.',
            "{$field}.gt" => 'Enter a commission greater than $0.00.',
            "{$field}.max" => 'A commission cannot be more than $10,000.00.',
            "{$field}.decimal" => 'Enter the commission in dollars and cents, for example 250.00.',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the affiliate\'s name.',
            'email.email' => 'Enter an email address the invitation can be sent to.',
            ...self::amountMessages('commission_amount'),
        ];
    }

    /** @return array<string, mixed> */
    public function attributesForModel(): array
    {
        return $this->safe()->only(['name', 'company', 'email', 'phone', 'notes']);
    }

    public function commission(): ?Money
    {
        $amount = $this->validated('commission_amount');

        return $amount === null || $amount === '' ? null : Money::fromString((string) $amount);
    }
}
