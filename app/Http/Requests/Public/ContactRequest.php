<?php

namespace App\Http\Requests\Public;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Public\Concerns\TrapsBots;
use Illuminate\Validation\Validator;

/**
 * The public contact form.  [FR-PUB-01, AC-PUB-02, UI §1]
 *
 * Anyone may submit this, so everything below assumes the sender is hostile
 * until the message looks like a person wrote it. The two bot traps are in
 * {@see TrapsBots}, shared with the text message sign-up (D-35).
 */
class ContactRequest extends BaseFormRequest
{
    use TrapsBots;

    /**
     * Where a rejected submission goes.
     *
     * Named rather than the default back(), which follows the Referer header —
     * a browser or privacy extension that strips it would send somebody to the
     * home page with their errors in a session they never see.
     */
    protected $redirectRoute = 'public.contact';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
            ...$this->trapRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->checkTiming($validator, 'message');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            // Every message says what to do next (UI §8).
            'website.prohibited' => $this->trapMessage(),
            'message.min' => 'Please say a little more, so we know how to help.',
            'email.email' => 'Enter an email address we can reply to.',
        ];
    }
}
