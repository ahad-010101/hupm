<?php

namespace App\Http\Requests\Affiliate;

use App\Http\Requests\BaseFormRequest;

/** An affiliate adds or edits a client.  [WP-61] */
class ClientRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true; // role:affiliate and affiliate.approved guard the route.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:190'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter your client\'s name.',
            'email.required_without' => 'Enter an email address or a telephone number, so we can match their application to you.',
            'phone.required_without' => 'Enter a telephone number or an email address.',
            'email.email' => 'Enter a complete email address, for example name@example.com.',
        ];
    }

    /** @return array{name: string, email: ?string, phone: ?string} */
    public function details(): array
    {
        return $this->safe()->only(['name', 'email', 'phone']) + ['email' => null, 'phone' => null];
    }
}
