<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

/** Credit an application to an affiliate, or to none.  [WP-61, AC-AFF-09] */
class AssignReferralRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-portfolio');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'affiliate_id' => ['nullable', 'integer', Rule::exists('affiliates', 'id')->where('status', 'approved')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['affiliate_id.exists' => 'Choose an approved affiliate, or none.'];
    }
}
