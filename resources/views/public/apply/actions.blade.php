{{-- The buttons at the foot of each step.  [WP-58]
     Back is a link, not a submit: going backwards should not require this page
     to pass validation, and every finished step is already saved. --}}
<div class="mt-8 flex flex-col-reverse gap-3 border-t border-gray-200 pt-6 sm:flex-row sm:items-center sm:justify-between">
    @if ($back ?? null)
        <a href="{{ route($back) }}"
           class="inline-flex min-h-touch items-center justify-center rounded-md border border-gray-300 bg-white px-5 text-base font-medium text-gray-800 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
            Back
        </a>
    @else
        <span></span>
    @endif

    <button type="submit"
            class="inline-flex min-h-touch items-center justify-center rounded-md bg-brand-600 px-6 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
        {{ $label ?? 'Save and continue' }}
    </button>
</div>
<p class="mt-3 text-sm text-gray-600">
    Your answers are saved each time you continue. You can close this page and come back on the
    same device within a week to finish.
</p>
