{{-- A labelled radio group on the rental application.  [WP-58]
     A fieldset and legend, so a screen reader announces the question with each
     answer rather than reading "Yes. No." with no context. --}}
@props([
    'name',
    'legend',
    'options' => [],
    'value' => '',
    'required' => false,
    'hint' => null,
])

@php
    $id = 'f-'.$name;
    $error = $errors->first($name);
@endphp

<fieldset {{ $attributes->merge(['class' => 'mt-4']) }}
          @if ($hint) aria-describedby="{{ $id }}-hint" @endif>
    <legend class="mb-1 text-base font-medium">
        {{ $legend }}
        @if ($required)
            <span aria-hidden="true" class="text-overdue-fg">*</span>
            <span class="sr-only">(required)</span>
        @endif
    </legend>

    @if ($hint)
        <p id="{{ $id }}-hint" class="mb-2 text-sm text-gray-600">{{ $hint }}</p>
    @endif

    <div class="space-y-2">
        @foreach ($options as $optionValue => $optionLabel)
            <label class="flex min-h-touch cursor-pointer items-center gap-3 rounded-md border border-gray-300 bg-white px-3 py-2 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                <input type="radio" name="{{ $name }}" value="{{ $optionValue }}"
                       @checked((string) $value === (string) $optionValue)
                       @if ($required) required @endif
                       class="h-5 w-5 border-gray-300 text-brand-600 focus:ring-brand-600">
                <span class="text-base">{{ $optionLabel }}</span>
            </label>
        @endforeach
    </div>

    @if ($error)
        <p class="mt-1 text-base font-medium text-overdue-fg">{{ $error }}</p>
    @endif
</fieldset>
