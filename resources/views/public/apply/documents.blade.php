{{-- Step 5 — every document, in one place.  [WP-58, AC-APP-15]

     Each file is judged on its own when this posts: the ones that pass are
     saved and come back ticked, and only the refused ones are named in the
     errors. A browser never refills a file input, so a whole-form rejection
     would cost the applicant every file they had chosen.

     The voucher upload appears only for somebody who said on step 4 that they
     hold a voucher or are waiting on one. --}}
@extends('public.apply.frame')

@section('step')
    @if ($tooLarge)
        <div role="alert" class="mt-6 rounded-lg border border-overdue-border bg-overdue-bg p-4">
            <p class="font-semibold text-overdue-fg">Those files were too large to send together</p>
            <p class="mt-1 text-gray-800">
                Nothing from that upload arrived. Please choose a few files at a time — files marked with a tick
                are already saved.
            </p>
        </div>
    @endif

    <p class="mt-6 text-lg text-gray-700">
        Upload everything here. Photos from a phone are fine. Each file can be a PDF, JPG or PNG, up to 10 MB.
    </p>

    <form method="POST" action="{{ route('public.apply.documents.save') }}" enctype="multipart/form-data" class="mt-2">
        @csrf

        <x-apply.file name="photo_id" kind="photo_id" label="Photo ID" :documents="$documents" required
                      hint="A driver's licence, state ID or passport. A clear photo of the front is fine." />

        <x-apply.file name="ssn_card" kind="ssn_card" label="Social Security card" :documents="$documents" required
                      hint="A clear photo of your Social Security card." />

        <x-apply.file name="income" kind="income" label="Proof of income" :documents="$documents" multiple required
                      hint="Your two most recent pay stubs, a benefits award letter, or a letter from your employer. You can choose several files at once, up to 6." />

        @if ($hasVoucher)
            <x-apply.file name="voucher" kind="voucher" label="Voucher document" :documents="$documents"
                          hint="Optional. A photo or scan of your voucher or your housing authority letter." />
        @endif

        <x-apply.file name="other" kind="other" label="Other supporting documents" :documents="$documents" multiple
                      hint="Optional. Anything else that supports your application, such as a reference letter. Up to 3 files." />

        <p class="mt-4 text-base text-gray-700">
            On a slow phone signal you can upload a few files at a time. Files already saved are kept, and you can
            come back to this step from the review page to add more.
        </p>

        @include('public.apply.actions', ['back' => 'public.apply.section-8'])
    </form>
@endsection
