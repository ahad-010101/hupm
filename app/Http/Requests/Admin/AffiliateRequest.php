<?php

namespace App\Http\Requests\Admin;

use App\Domain\Affiliates\CommissionRate;
use App\Http\Requests\BaseFormRequest;
use App\Models\Affiliate;

/**
 * Affiliate create and update.  [WP-59, WP-60]
 *
 * An affiliate the admin adds is approved from the start, so it needs a rate.
 * On edit the rate is required once the affiliate is past review; a pending
 * sign-up gets its rate when it is approved.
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
        $needsRate = ! $affiliate instanceof Affiliate
            || in_array($affiliate->status, [Affiliate::STATUS_APPROVED, Affiliate::STATUS_SUSPENDED], true);

        return [
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'commission_rate' => [$needsRate ? 'required' : 'nullable', ...self::rateRules()],
        ];
    }

    /** @return array<int, mixed> */
    public static function rateRules(): array
    {
        return ['regex:/^\d{1,3}(\.\d{1,2})?$/', function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) === 1
                && CommissionRate::fromPercentOrNull($value) === null) {
                $fail('A commission rate cannot be more than 100%.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the affiliate\'s name.',
            'email.email' => 'Enter an email address the invitation can be sent to.',
            'commission_rate.required' => 'Enter the commission rate, as a percentage of the first month\'s rent.',
            'commission_rate.regex' => 'Enter the commission rate as a number, for example 50 or 12.5.',
        ];
    }

    /** @return array<string, mixed> */
    public function attributesForModel(): array
    {
        return $this->safe()->only(['name', 'company', 'email', 'phone', 'notes']);
    }

    public function rateBps(): ?int
    {
        $rate = $this->validated('commission_rate');

        return $rate === null || $rate === '' ? null : CommissionRate::fromPercent((string) $rate);
    }
}
