<?php

namespace App\Http\Requests\Public;

/** Step 3 — where the applicant lives now and lived before.  [WP-58] */
class ApplyRentalHistoryRequest extends ApplicationStepRequest
{
    public const ARRANGEMENTS = [
        'renting' => 'I rent my current home',
        'own' => 'I own my current home',
        'family' => 'I live with family or friends',
        'other' => 'Something else',
    ];

    protected $redirectRoute = 'public.apply.rental-history';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $renting = 'required_if:current_arrangement,renting';

        return [
            'current_arrangement' => ['required', 'in:'.implode(',', array_keys(self::ARRANGEMENTS))],
            'current_landlord_name' => ['nullable', $renting, 'string', 'max:150'],
            'current_landlord_phone' => ['nullable', $renting, 'string', 'max:40'],
            'current_since' => ['nullable', $renting, 'date', 'before_or_equal:today'],
            'current_rent' => ['nullable', $renting, 'decimal:0,2', 'min:0', 'max:9999999'],
            'reason_for_moving' => ['required', 'string', 'max:500'],

            'previous_landlord_name' => ['nullable', 'string', 'max:150'],
            'previous_landlord_phone' => ['nullable', 'required_with:previous_landlord_name', 'string', 'max:40'],
            'previous_address' => ['nullable', 'required_with:previous_landlord_name', 'string', 'max:250'],
            'previous_from' => ['nullable', 'date', 'before_or_equal:today'],
            'previous_to' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:previous_from'],
            'previous_rent' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999'],
            'previous_reason_for_leaving' => ['nullable', 'string', 'max:500'],

            'payment_history' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'previous_landlord_phone.required_with' => 'Add a telephone number for your previous landlord.',
            'previous_address.required_with' => 'Add the address you rented from them.',
            'previous_to.after_or_equal' => 'The date you left has to be after the date you moved in.',
        ] + parent::messages();
    }
}
