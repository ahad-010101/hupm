{{--
    The frame every application step sits in.  [WP-58, D-05]

    Progress is words as well as marks — "Step 2 of 5", and each step labelled
    done, current or not yet — so it survives greyscale, colour blindness and a
    screen reader (UI §9).

    The error summary sits at the top and repeats in words what each field says
    beside it, because on a phone the field with the problem may be a long way
    down the page.
--}}
@extends('public.layout')

@section('title', $steps[$step].' — Rental application — '.$company['name'])
@section('meta_description', 'Apply to rent a home from '.$company['name'].'.')

@section('content')
    <div class="mx-auto max-w-3xl">
        <p class="text-base font-semibold text-brand-700">Rental application</p>
        <h1 class="mt-1 text-3xl font-semibold">{{ $steps[$step] }}</h1>
        <p class="mt-1 text-lg text-gray-700">Step {{ $stepNumber }} of {{ count($steps) }}</p>

        <nav aria-label="Application progress" class="mt-4">
            <ol class="grid grid-cols-6 gap-1">
                @foreach ($steps as $key => $label)
                    @php
                        $n = $loop->iteration;
                        $state = $n < $stepNumber ? 'done' : ($n === $stepNumber ? 'current' : 'todo');
                        $reachable = $n <= $draft->completed_steps + 1;
                    @endphp
                    <li>
                        <div class="h-2 rounded-full {{ $state === 'todo' ? 'bg-gray-200' : 'bg-brand-600' }}" aria-hidden="true"></div>
                        @if ($reachable && $state !== 'current')
                            <a href="{{ route('public.apply.'.$key) }}"
                               class="mt-1 hidden text-sm underline sm:block focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                                {{ $label }}<span class="sr-only"> ({{ $state === 'done' ? 'done' : 'not started' }})</span>
                            </a>
                        @else
                            <span class="mt-1 hidden text-sm sm:block {{ $state === 'current' ? 'font-semibold' : 'text-gray-500' }}"
                                  @if ($state === 'current') aria-current="step" @endif>
                                {{ $label }}<span class="sr-only"> ({{ $state === 'current' ? 'this step' : 'not started' }})</span>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>

        @if (session('status'))
            <div role="status" class="mt-6 rounded-lg border-2 border-brand-600 bg-brand-50 p-4">
                <p class="text-gray-800">{{ session('status') }}</p>
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="mt-6 rounded-lg border border-overdue-border bg-overdue-bg p-4">
                <p class="font-semibold text-overdue-fg">Please check the items below</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-800">
                    @foreach (array_unique($errors->all()) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <p class="mt-2 text-gray-800">
                    @if ($step === 'documents')
                        Files marked with a tick are saved. Choose again only the files named above.
                    @else
                        Everything you typed is still here. Fix the items above and continue.
                    @endif
                </p>
            </div>
        @endif

        @yield('step')

        {{-- The Remove buttons beside each uploaded file submit these, through
             the HTML `form` attribute, so they never sit inside the step form. --}}
        @foreach ($documents as $docs)
            @foreach ($docs as $doc)
                <form id="remove-doc-{{ $doc['id'] }}" method="POST"
                      action="{{ route('public.apply.documents.remove', $doc['id']) }}" class="hidden">
                    @csrf
                    <input type="hidden" name="return_to" value="{{ $step }}">
                </form>
            @endforeach
        @endforeach
    </div>
@endsection
