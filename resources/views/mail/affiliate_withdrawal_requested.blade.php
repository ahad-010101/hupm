{{-- [WP-62] To the office. --}}
@extends('mail.layout')
@section('reason')
    This message was sent to the {{ $company['name'] }} office.
@endsection
@section('title', 'Affiliate withdrawal request')

@section('content')
    <p style="margin:0 0 12px;">{{ $name }} has asked to withdraw {{ $amount }} of their approved commission.</p>
    <p style="margin:0 0 12px;">
        <a href="{{ $url }}" style="display:inline-block; background:#0d7d72; color:#ffffff; text-decoration:none; padding:12px 20px; border-radius:6px; font-weight:600;">Open withdrawal requests</a>
    </p>
    <p style="margin:16px 0 0; font-size:14px; color:#6b7280;">
        Pay them outside HUPM, then mark the request paid with the check number or confirmation code.
    </p>
@endsection
