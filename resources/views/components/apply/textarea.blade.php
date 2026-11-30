{{-- A labelled textarea on the rental application.  [WP-58] --}}
@props([
    'name',
    'label',
    'value' => '',
    'required' => false,
    'hint' => null,
    'rows' => 3,
    'maxlength' => null,
])

@php
    $id = 'f-'.$name;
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

    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}"
              @if ($required) required @endif
              @if ($maxlength) maxlength="{{ $maxlength }}" @endif
              @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
              @if ($error) aria-invalid="true" @endif
              class="block w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600 {{ $error ? 'border-overdue-fg' : '' }}">{{ $value }}</textarea>

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-base font-medium text-overdue-fg">{{ $error }}</p>
    @endif
</div>
