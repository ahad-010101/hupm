<?php

namespace App\Http\Requests\Public;

/** Step 6 — referral, certification and the typed signature.  [WP-58] */
class SubmitApplicationRequest extends ApplicationStepRequest
{
    public const REFERRAL_SOURCES = [
        'website' => 'This website or a web search',
        'friend_family' => 'A friend or family member',
        'current_resident' => 'Somebody who already lives in one of our homes',
        'housing_authority' => 'A housing authority or caseworker',
        'sign' => 'A sign at the property',
        'social_media' => 'Social media',
        'other' => 'Somewhere else',
    ];

    protected $redirectRoute = 'public.apply.review';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'referral_source' => ['required', 'in:'.implode(',', array_keys(self::REFERRAL_SOURCES))],
            'referral_name' => ['nullable', 'string', 'max:150'],
            'certify_accurate' => ['accepted'],
            'consent_contact' => ['accepted'],
            'consent_esign' => ['accepted'],
            'typed_signature' => ['required', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'referral_source.required' => 'Tell us how you heard about us.',
            'typed_signature.required' => 'Type your full legal name to sign.',
        ] + parent::messages();
    }
}
