<?php

namespace App\Domain\Notifications;

use App\Models\User;

/**
 * The twelve transactional triggers named in FR-NTF-01.
 *
 * An enum rather than loose strings so a typo in a template key is a fatal
 * error at the call site, not an email that silently never arrives — and so
 * `notification_logs.template` is queryable against a closed set when someone
 * asks "did we email them about the late fee?".
 *
 * Subjects live here rather than in the Blade files because they are part of
 * the tone rules (UI §8) and benefit from being readable in one list:
 *   - never "failed" to a tenant about a pending ACH payment — "processing"
 *   - delinquency wording is neutral and actionable, never accusatory
 *   - the Housing Authority portion is never named or implied (I-4)
 */
enum NotificationTemplate: string
{
    case WelcomeSetPassword = 'welcome_set_password';
    case PasswordReset = 'password_reset';
    case RentDue = 'rent_due';
    case PaymentReceipt = 'payment_receipt';
    case PaymentReturned = 'payment_returned';
    case LateFeePosted = 'late_fee_posted';
    case ManagementReview = 'management_review';
    case MaintenanceStatusChange = 'maintenance_status_change';
    case NoticeIssued = 'notice_issued';
    case SignatureRequest = 'signature_request';
    case SignatureCompleted = 'signature_completed';
    case WeatherAlert = 'weather_alert';

    // [WP-58] The thirteenth, and the only one addressed to somebody who is not
    // a resident. It says what was received and what happens next — never how
    // the application was judged, which a person tells them.
    case ApplicationReceived = 'application_received';

    // [WP-60, WP-62] To affiliates, who are not residents either.
    case AffiliateRejected = 'affiliate_rejected';

    // [WP-62] To an affiliate about a withdrawal they asked for.
    case AffiliateWithdrawalPaid = 'affiliate_withdrawal_paid';
    case AffiliateWithdrawalRejected = 'affiliate_withdrawal_rejected';

    /** @param array<string, mixed> $data */
    public function subject(array $data = []): string
    {
        return match ($this) {
            // [WP-59] One invitation path serves every invited role, so the
            // subject names the account the reader is actually getting. No
            // role means a resident, the original and most common case.
            self::WelcomeSetPassword => match ($data['role'] ?? User::ROLE_TENANT) {
                User::ROLE_TENANT => 'Set up your resident account',
                User::ROLE_VENDOR => 'Set up your contractor account',
                User::ROLE_HOUSING_AUTHORITY => 'Set up your agency account',
                User::ROLE_AFFILIATE => 'Set up your affiliate account',
                default => 'Set up your account',
            },
            self::PasswordReset => 'Reset your password',
            // Keys are camelCase throughout, matching the Blade variables —
            // one naming convention for the whole payload.
            self::RentDue => 'Rent due '.($data['dueDate'] ?? 'soon'),
            self::PaymentReceipt => 'We received your payment',
            // Not "Payment failed". An ACH return is a bank event, and the
            // tenant needs to know what to do, not to feel accused.
            self::PaymentReturned => 'Your payment was returned by the bank',
            self::LateFeePosted => 'A late fee has been added to your account',
            self::ManagementReview => 'Please contact us about your account',
            self::MaintenanceStatusChange => 'Update on your maintenance request',
            self::NoticeIssued => $data['subject'] ?? 'A notice from your property manager',
            self::SignatureRequest => 'A document needs your signature',
            self::SignatureCompleted => 'Your signed document',
            self::WeatherAlert => 'Weather alert for your area',
            self::AffiliateRejected => 'Your affiliate sign-up',
            self::AffiliateWithdrawalPaid => 'Your withdrawal has been paid',
            self::AffiliateWithdrawalRejected => 'About your withdrawal request',
            self::ApplicationReceived => 'We received your rental application'
                .(isset($data['reference']) ? ' ('.$data['reference'].')' : ''),
        };
    }

    public function view(): string
    {
        return 'mail.'.$this->value;
    }
}
