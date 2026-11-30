<?php

namespace App\Http\Requests\Public;

use Illuminate\Validation\Validator;

/** Step 1 — personal information, the home asked about, ID and SSN.  [WP-58] */
class ApplyPersonalRequest extends ApplicationStepRequest
{
    protected $redirectRoute = 'public.apply.personal';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'property_choice' => ['required', 'string', 'max:200'],
            'property_other' => ['nullable', 'required_if:property_choice,other', 'string', 'max:200'],
            'desired_move_in' => ['required', 'date', 'after_or_equal:today'],

            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['required', 'email:rfc', 'max:190'],

            'street' => ['required', 'string', 'max:200'],
            'unit' => ['nullable', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:40'],
            'postal_code' => ['required', 'regex:/^\d{5}(-\d{4})?$/'],

            'adult_occupants' => ['nullable', 'string', 'max:1000'],
            'minor_count' => ['required', 'integer', 'min:0', 'max:20'],
            'pets' => ['nullable', 'string', 'max:500'],

            // Required only the first time; see withValidator.
            'ssn' => ['nullable', 'regex:/^\d{3}-?\d{2}-?\d{4}$/'],

            'photo_id' => $this->fileRule(),
            'ssn_card' => $this->fileRule(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $draft = $this->draft();
            $ssn = preg_replace('/\D/', '', (string) $this->input('ssn'));

            if ($ssn === '' && ($draft === null || $draft->ssn_last4 === null)) {
                $validator->errors()->add('ssn', 'Please enter your Social Security number.');
            }

            // The obviously invalid ones: a number never issued is a typo, and
            // catching it here saves a phone call later.
            if ($ssn !== '' && (str_starts_with($ssn, '000') || str_starts_with($ssn, '666')
                || substr($ssn, 3, 2) === '00' || substr($ssn, 5) === '0000')) {
                $validator->errors()->add('ssn', 'That Social Security number does not look right. Please check it.');
            }

            $this->requireUpload($validator, 'photo_id', 'photo_id', 'Please upload a photo of your ID.');
            $this->requireUpload($validator, 'ssn_card', 'ssn_card', 'Please upload a photo of your Social Security card.');
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'desired_move_in.after_or_equal' => 'Choose a move-in date from today onwards.',
            'date_of_birth.before' => 'Enter your date of birth.',
            'postal_code.regex' => 'Enter a 5-digit ZIP code.',
            'ssn.regex' => 'Enter your Social Security number as 9 digits, such as 123-45-6789.',
            'property_other.required_if' => 'Tell us which home you are asking about.',
        ] + parent::messages();
    }
}
