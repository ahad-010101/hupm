{{-- [WP-60] To somebody whose affiliate sign-up was not approved. Neutral. --}}
@extends('mail.layout')
@section('reason')
    This message was sent to you because you signed up as an affiliate with {{ $company['name'] }}.
@endsection
@section('title', 'Your affiliate sign-up')

@section('content')
    <p style="margin:0 0 12px;">Hello {{ $name }},</p>
    <p style="margin:0 0 12px;">
        Thank you for your interest in referring renters to {{ $company['name'] }}. We are not able to
        approve your affiliate sign-up at the moment.
    </p>
    @if (! empty($reason))
        <p style="margin:0 0 12px;">{{ $reason }}</p>
    @endif
    <p style="margin:0 0 12px;">
        @if ($company['phone'])
            If you have questions, please call the office on {{ $company['phone'] }}.
        @else
            If you have questions, please contact the office.
        @endif
    </p>
@endsection
