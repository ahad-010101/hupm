{{-- Sent by WP-04. The link is single-use and expires (AC-AUTH-05). --}}
{{-- [WP-59] Every invited role shares this email, so the heading and the first
     paragraph follow the role. No role means a resident, the original case. --}}
@php
    $role ??= \App\Models\User::ROLE_TENANT;

    $purpose = match ($role) {
        \App\Models\User::ROLE_TENANT => 'so you can view your balance, pay rent, submit maintenance requests and read your documents online.',
        \App\Models\User::ROLE_VENDOR => 'so you can see the maintenance jobs assigned to you and update them online.',
        \App\Models\User::ROLE_HOUSING_AUTHORITY => 'so you can see the rent your agency funds for its tenancies and make payments online.',
        \App\Models\User::ROLE_AFFILIATE => 'so you can sign in to your affiliate area on our website.',
        default => 'so you can sign in to our website.',
    };
@endphp
@extends('mail.layout')
@section('title', \App\Domain\Notifications\NotificationTemplate::WelcomeSetPassword->subject(['role' => $role]))

@if ($role !== \App\Models\User::ROLE_TENANT)
    @section('reason')
        This message was sent to you because an account was created for you with {{ $company['name'] }}.
    @endsection
@endif

@section('content')
    <p style="margin:0 0 12px;">Hello {{ $name }},</p>
    <p style="margin:0 0 12px;">
        An account has been created for you {{ $purpose }}
    </p>
    <p style="margin:0 0 12px;">
        <a href="{{ $url }}" style="display:inline-block; background:#0d7d72; color:#ffffff; text-decoration:none; padding:12px 20px; border-radius:6px; font-weight:600;">Set your password</a>
    </p>
    <p style="margin:0 0 12px;">
        This link expires on {{ $expiresOn }}. If it has expired, you can request a new one
        from the login page.
    </p>
    <p style="margin:0 0 12px;">
        If you were not expecting this, you can ignore this message and no account will be activated.
    </p>
@endsection
