<?php

namespace App\Http\Requests\Public;

use App\Domain\Notifications\SmsConsentService;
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
            // Required only when the sender ticks the text message box: a
            // consent with no number to text is not a consent to anything.
            'phone' => ['nullable', 'required_if:sms_consent,1', 'string', 'max:40'],
            // [D-35] Optional and never pre-ticked (carrier rule).
            'sms_consent' => ['nullable', 'in:1'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
            ...$this->trapRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->wantsTexts() && ! $validator->errors()->has('phone')
                && SmsConsentService::normalisePhone((string) $this->input('phone')) === null) {
                $validator->errors()->add(
                    'phone',
                    'To receive texts, enter a US mobile number with its area code, for example (404) 555-0123.',
                );
            }
        });

        $this->checkTiming($validator, 'message');
    }

    /** Whether the sender ticked the text message box. */
    public function wantsTexts(): bool
    {
        return $this->input('sms_consent') === '1';
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            // Every message says what to do next (UI §8).
            'website.prohibited' => $this->trapMessage(),
            'message.min' => 'Please say a little more, so we know how to help.',
            'email.email' => 'Enter an email address we can reply to.',
            'phone.required_if' => 'Enter your mobile number, so we can send the texts you agreed to. '
                .'Or untick the text message box.',
        ];
    }
}
