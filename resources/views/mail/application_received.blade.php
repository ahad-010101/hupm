{{-- [WP-58] Sent to an applicant once they submit.

     Says what was received and what happens next. It does not restate anything
     they entered: an email is the least private place a Social Security number,
     an income or an address history could travel, and none of it needs to. --}}
@extends('mail.layout')
@section('reason')
    This message was sent to you because you applied for a home with {{ $company['name'] }}.
@endsection
@section('title', 'We received your rental application')

@section('content')
    <p style="margin:0 0 12px;">Hello {{ $name }},</p>
    <p style="margin:0 0 12px;">
        Thank you — we have received your rental application.
        Your reference is <strong>{{ $reference }}</strong>. Please quote it if you contact us.
    </p>
    <p style="margin:0 0 12px;">
        A member of the office will review it and contact you. We may call the employers,
        landlords and references you gave us to confirm what you wrote.
    </p>
    <p style="margin:0 0 12px;">
        Submitting an application does not guarantee approval or that a home is available.
    </p>
    @if (! empty($phone))
        <p style="margin:0 0 12px;">
            If anything has changed or you have a question, telephone us on <strong>{{ $phone }}</strong>.
        </p>
    @endif
@endsection
