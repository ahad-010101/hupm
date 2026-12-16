{{-- [WP-60] To the office. A pointer to the sign-up, never its contact details. --}}
@extends('mail.layout')
@section('reason')
    This message was sent to the {{ $company['name'] }} office.
@endsection
@section('title', 'New affiliate sign-up')

@section('content')
    <p style="margin:0 0 12px;">
        {{ $affiliateCompany === '' ? $name : $name.' ('.$affiliateCompany.')' }} signed up as an affiliate on {{ $receivedAt }}
        and is waiting for approval.
    </p>
    <p style="margin:0 0 12px;">
        <a href="{{ $url }}" style="display:inline-block; background:#0d7d72; color:#ffffff; text-decoration:none; padding:12px 20px; border-radius:6px; font-weight:600;">Review the sign-up</a>
    </p>
    <p style="margin:16px 0 0; font-size:14px; color:#6b7280;">
        Approving sets what a referral pays them and emails them a link to set their password.
    </p>
@endsection
