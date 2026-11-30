<?php

namespace App\Http\Requests\Public;

use Illuminate\Validation\Validator;

/** Step 2 — employment and income.  [WP-58] */
class ApplyEmploymentRequest extends ApplicationStepRequest
{
    public const STATUSES = [
        'full_time' => 'Employed full-time',
        'part_time' => 'Employed part-time',
        'self_employed' => 'Self-employed',
        'not_employed' => 'Not currently employed',
        'retired' => 'Retired',
        'student' => 'Student',
    ];

    /** Statuses that come with an employer to name. */
    private const WORKING = ['full_time', 'part_time', 'self_employed'];

    protected $redirectRoute = 'public.apply.employment';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $working = 'required_if:employment_status,'.implode(',', self::WORKING);

        return [
            'employment_status' => ['required', 'in:'.implode(',', array_keys(self::STATUSES))],
            'employer' => ['nullable', $working, 'string', 'max:150'],
            'job_title' => ['nullable', $working, 'string', 'max:150'],
            'employed_since' => ['nullable', $working, 'date', 'before_or_equal:today'],
            'employer_contact_name' => ['nullable', 'string', 'max:150'],
            'employer_phone' => ['nullable', $working, 'string', 'max:40'],

            'monthly_income' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'other_income' => ['nullable', 'string', 'max:500'],
            'other_income_amount' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999'],

            'income' => ['nullable', 'array', 'max:6'],
            'income.*' => $this->fileRule(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->requireUpload(
                $validator,
                'income',
                'income',
                'Please upload proof of income — recent pay stubs, a benefits letter, or a letter from your employer.',
            );
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'income.max' => 'Upload up to 6 files here. Combine pages into one PDF where you can.',
        ] + parent::messages();
    }
}
