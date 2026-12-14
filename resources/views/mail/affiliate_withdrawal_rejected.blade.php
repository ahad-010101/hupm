{{-- [WP-62] To an affiliate: a withdrawal was not paid. The amount is free again. --}}
@extends('mail.layout')
@section('reason')
    This message was sent to you because you are an affiliate with {{ $company['name'] }}.
@endsection
@section('title', 'About your withdrawal request')

@section('content')
    <p style="margin:0 0 12px;">Hello {{ $name }},</p>
    <p style="margin:0 0 12px;">
        We have not paid your withdrawal request for {{ $amount }}. The amount is back in your available
        commission, and you can request it again.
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
