{{-- [WP-58] To the office. A pointer to the application, never its contents. --}}
@extends('mail.layout')
@section('reason')
    This message was sent to the {{ $company['name'] }} office.
@endsection
@section('title', 'New rental application')

@section('content')
    <p style="margin:0 0 12px;">A rental application has been submitted on the public site.</p>

    <table role="presentation" style="width:100%; border-collapse:collapse; margin:0 0 16px;">
        <tr>
            <td style="padding:6px 12px 6px 0; color:#6b7280; vertical-align:top;">Reference</td>
            <td style="padding:6px 0;"><strong>{{ $reference }}</strong></td>
        </tr>
        <tr>
            <td style="padding:6px 12px 6px 0; color:#6b7280; vertical-align:top;">Applicant</td>
            <td style="padding:6px 0;">{{ $applicantName }}</td>
        </tr>
        @if ($property !== '')
            <tr>
                <td style="padding:6px 12px 6px 0; color:#6b7280; vertical-align:top;">Property</td>
                <td style="padding:6px 0;">{{ $property }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding:6px 12px 6px 0; color:#6b7280; vertical-align:top;">Received</td>
            <td style="padding:6px 0;">{{ $submittedAt }}</td>
        </tr>
    </table>

    <p style="margin:0 0 12px;">
        <a href="{{ $url }}" style="display:inline-block; background:#0d7d72; color:#ffffff; text-decoration:none; padding:12px 20px; border-radius:6px; font-weight:600;">Review the application</a>
    </p>
    <p style="margin:16px 0 0; font-size:14px; color:#6b7280;">
        The answers and uploaded documents are only in the admin console, behind sign-in.
    </p>
@endsection
