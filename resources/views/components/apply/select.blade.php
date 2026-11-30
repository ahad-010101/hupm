{{-- A labelled select on the rental application.  [WP-58]

     $options is value => label. A blank first option forces a real choice
     rather than letting the first entry pass for an answer. --}}
@props([
    'name',
    'label',
    'options' => [],
    'value' => '',
    'required' => false,
    'hint' => null,
    'placeholder' => 'Choose one',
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

    <select id="{{ $id }}" name="{{ $name }}"
            @if ($required) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($error) aria-invalid="true" @endif
            class="block min-h-touch w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600 {{ $error ? 'border-overdue-fg' : '' }}">
        <option value="">{{ $placeholder }}</option>
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-base font-medium text-overdue-fg">{{ $error }}</p>
    @endif
</div>
