{{-- [WP-62] To an affiliate: the office has paid their withdrawal. --}}
@extends('mail.layout')
@section('reason')
    This message was sent to you because you are an affiliate with {{ $company['name'] }}.
@endsection
@section('title', 'Your withdrawal has been paid')

@section('content')
    <p style="margin:0 0 12px;">Hello {{ $name }},</p>
    <p style="margin:0 0 12px;">
        We paid your withdrawal of <strong>{{ $amount }}</strong> by {{ $method }} on {{ $date }}.
    </p>
    @if (! empty($payoutReference))
        <p style="margin:0 0 12px;">Reference: {{ $payoutReference }}</p>
    @endif
    <p style="margin:0 0 12px;">
        @if ($company['phone'])
            If it has not reached you within a few days, please call the office on {{ $company['phone'] }}.
        @else
            If it has not reached you within a few days, please contact the office.
        @endif
    </p>
@endsection
