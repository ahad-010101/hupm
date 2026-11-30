{{-- One labelled input on the rental application.  [WP-58]

     The label is a real <label for>, the hint is wired by aria-describedby, and
     an error is announced by aria-invalid plus words — never colour alone
     (UI §9). Everything the form needs works with JavaScript off (D-05).

     `required`, `pattern`, `min` and `max` are real constraint attributes: the
     browser stops the post and points at the field before anything is sent,
     which is what keeps an applicant's answers in place (AC-APP-16). `title`
     is what the browser shows beside a `pattern` it rejects, so it says what
     to type. The server still checks everything. --}}
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => '',
    'required' => false,
    'hint' => null,
    'autocomplete' => null,
    'inputmode' => null,
    'maxlength' => null,
    'prefix' => null,
    'pattern' => null,
    'title' => null,
    'min' => null,
    'max' => null,
])

@php
    $id = 'f-'.str_replace(['[', ']', '.'], ['-', '', '-'], $name);
    $error = $errors->first($name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp

<div {{ $attributes->merge(['class' => 'mt-4']) }}>
    <label for="{{ $id }}" class="mb-1 block text-base font-medium">
        {{ $label }}
        @if ($required)
            <span aria-hidden="true" class="text-overdue-fg">*</span>
            <span class="sr-only">(required)</span>
        @endif
    </label>

    @if ($hint)
        <p id="{{ $id }}-hint" class="mb-1 text-sm text-gray-600">{{ $hint }}</p>
    @endif

    <div class="flex items-stretch">
        @if ($prefix)
            <span class="inline-flex items-center rounded-l-md border border-r-0 border-gray-300 bg-gray-50 px-3 text-base text-gray-700">{{ $prefix }}</span>
        @endif
        <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}"
               @if ($required) required @endif
               @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
               @if ($inputmode) inputmode="{{ $inputmode }}" @endif
               @if ($maxlength) maxlength="{{ $maxlength }}" @endif
               @if ($pattern) pattern="{{ $pattern }}" @endif
               @if ($title) title="{{ $title }}" @endif
               @if ($min !== null) min="{{ $min }}" @endif
               @if ($max !== null) max="{{ $max }}" @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               @if ($error) aria-invalid="true" @endif
               class="block min-h-touch w-full border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600 {{ $prefix ? 'rounded-r-md' : 'rounded-md' }} {{ $error ? 'border-overdue-fg' : '' }}">
    </div>

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-base font-medium text-overdue-fg">{{ $error }}</p>
    @endif
</div>
