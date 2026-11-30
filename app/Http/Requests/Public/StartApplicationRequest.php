<?php

namespace App\Http\Requests\Public;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Validator;

/**
 * Starting an application.  [WP-58]
 *
 * The ContactRequest traps, for the same reason: no JavaScript means no hosted
 * captcha (D-05). A field nobody can see that a bot will fill, and a timestamp
 * that catches a form posted faster than anyone could read the page. Starting a
 * draft is the cheap thing to automate, so the traps sit here, before any row
 * or upload exists.
 */
class StartApplicationRequest extends BaseFormRequest
{
    private const MINIMUM_SECONDS = 3;

    private const MAXIMUM_SECONDS = 7200;

    protected $redirectRoute = 'public.apply.start';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'website' => ['prohibited'],
            'started_at' => ['required', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->has('started_at')) {
                return;
            }

            $started = (int) $this->input('started_at');
            $elapsed = time() - $started;

            if ($started <= 0 || $elapsed < self::MINIMUM_SECONDS) {
                $validator->errors()->add('apply', 'That was sent faster than the page can be read. Please try again.');

                return;
            }

            if ($elapsed > self::MAXIMUM_SECONDS) {
                $validator->errors()->add('apply', 'This page has been open a long while. Please choose Start again.');
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'website.prohibited' => 'Something went wrong starting your application. Please try again, or telephone the office.',
            'started_at.required' => 'Something went wrong starting your application. Please try again.',
        ];
    }
}
