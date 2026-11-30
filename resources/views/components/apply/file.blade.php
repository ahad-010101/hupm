{{-- A document upload on the rental application.  [WP-58]

     `accept` lists JPEG explicitly rather than image/*: when HEIC is not on the
     list, an iPhone converts the photo to JPEG as it uploads, which is what lets
     the server reject HEIC without stranding iPhone users.

     Files already uploaded are listed with a Remove button. Those buttons point
     at small forms rendered after the main form (the HTML `form` attribute), so
     no form is nested in another and nothing needs JavaScript. --}}
@props([
    'name',
    'label',
    'kind',
    'documents' => [],
    'multiple' => false,
    'required' => false,
    'hint' => null,
])

@php
    $id = 'f-'.$name;
    $error = $errors->first($name) ?: $errors->first($name.'.*');
    $existing = $documents[$kind] ?? [];
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp

<div {{ $attributes->merge(['class' => 'mt-5 rounded-lg border border-gray-200 bg-gray-50 p-4']) }}>
    <label for="{{ $id }}" class="block text-base font-medium">
        {{ $label }}
        @if ($required && ! $existing)
            <span aria-hidden="true" class="text-overdue-fg">*</span>
            <span class="sr-only">(required)</span>
        @endif
    </label>

    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-sm text-gray-600">{{ $hint }}</p>
    @endif

    @if ($existing)
        <ul class="mt-3 space-y-2" aria-label="{{ $label }} already uploaded">
            @foreach ($existing as $doc)
                <li class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-gray-200 bg-white px-3 py-2">
                    <span class="text-base">
                        <span aria-hidden="true">✓</span>
                        <span class="sr-only">Uploaded:</span>
                        {{ $doc['name'] }}
                    </span>
                    <button type="submit" form="remove-doc-{{ $doc['id'] }}"
                            class="min-h-touch rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Remove<span class="sr-only"> {{ $doc['name'] }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 text-sm text-gray-600">
            {{ $multiple ? 'You can add more below.' : 'Choose a new file below only if you want to add another.' }}
        </p>
    @endif

    <input type="file" id="{{ $id }}" name="{{ $multiple ? $name.'[]' : $name }}"
           accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png"
           @if ($multiple) multiple @endif
           {{-- Required only while nothing of this kind is saved, so the browser
                asks for it before posting (AC-APP-16) yet never blocks somebody
                who uploaded it on an earlier visit. --}}
           @if ($required && ! $existing) required @endif
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           @if ($error) aria-invalid="true" @endif
           class="mt-3 block w-full text-base file:mr-3 file:min-h-touch file:rounded-md file:border-0 file:bg-brand-600 file:px-4 file:text-base file:font-semibold file:text-white hover:file:bg-brand-700">

    <p class="mt-2 text-sm text-gray-600">PDF, JPG or PNG, up to 10 MB{{ $multiple ? ' each' : '' }}.</p>

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-base font-medium text-overdue-fg">{{ $error }}</p>
    @endif
</div>
