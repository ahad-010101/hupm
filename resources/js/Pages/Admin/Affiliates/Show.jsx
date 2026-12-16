import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';
import Alert from '@/Components/Alert';
import FormField from '@/Components/FormField';
import ConfirmDialog from '@/Components/ConfirmDialog';
import Money from '@/Components/Money';
import { AFFILIATE_STATUS, ACCOUNT_STATUS, CLIENT_STAGE, CLIENT_SOURCE } from './statuses';
import AffiliateEarnings from './Earnings';

/**
 * One affiliate.  [WP-60, WP-63, D-37, D-38]
 *
 * Review of a public sign-up (approve at a fixed commission, or reject), the
 * login, and suspension. Clients, commissions and withdrawals join this page
 * in WP-61/62.
 */

const button =
    'inline-flex min-h-touch items-center justify-center rounded-md px-4 text-base font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-60';
const primary = `${button} bg-brand-600 text-white hover:bg-brand-700`;
const secondary = `${button} border border-gray-300 bg-white text-gray-800 hover:bg-gray-50`;

export function formatDate(iso) {
    return iso
        ? new Intl.DateTimeFormat('en-US', {
              timeZone: 'America/New_York',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }).format(new Date(iso))
        : '—';
}

function Section({ title, children }) {
    return (
        <section className="mb-6 rounded-lg border border-gray-200 bg-white p-4 sm:p-6">
            <h2 className="mb-3 text-lg font-semibold text-gray-900">{title}</h2>
            {children}
        </section>
    );
}

function Review({ affiliate, defaultCommission }) {
    // Pre-filled with the standard fee from Settings; the office may change it.
    const approval = useForm({ commission_amount: defaultCommission ?? '' });
    const rejection = useForm({ reason: '' });
    const [rejecting, setRejecting] = useState(false);

    return (
        <Section title="Review this sign-up">
            {affiliate.signup_note && (
                <div className="mb-4">
                    <p className="text-sm font-medium text-gray-600">How they would refer renters</p>
                    <p className="mt-1 whitespace-pre-line text-base text-gray-900">{affiliate.signup_note}</p>
                </div>
            )}

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    approval.post(`/admin/affiliates/${affiliate.id}/approve`, { preserveScroll: true });
                }}
                noValidate
                className="max-w-md"
            >
                <FormField
                    label="Commission per referral ($)"
                    inputMode="decimal"
                    hint="A fixed amount, paid for each renter they refer who signs a lease. The standard fee is filled in; change it for this affiliate if you agreed another."
                    value={approval.data.commission_amount}
                    onChange={(e) => approval.setData('commission_amount', e.target.value)}
                    error={approval.errors.commission_amount}
                    maxLength={9}
                    required
                />
                <div className="flex flex-col gap-3 sm:flex-row">
                    <button type="submit" disabled={approval.processing} className={primary}>
                        {approval.processing ? 'Approving…' : 'Approve and send sign-in link'}
                    </button>
                    <button type="button" onClick={() => setRejecting(true)} className={secondary}>
                        Do not approve
                    </button>
                </div>
            </form>

            <ConfirmDialog
                open={rejecting}
                title={`Not approve ${affiliate.name}?`}
                confirmLabel="Do not approve"
                tone="danger"
                processing={rejection.processing}
                onCancel={() => setRejecting(false)}
                onConfirm={() =>
                    rejection.post(`/admin/affiliates/${affiliate.id}/reject`, {
                        preserveScroll: true,
                        onFinish: () => setRejecting(false),
                    })
                }
            >
                <p className="mb-3">They will get a short, polite email saying their sign-up was not approved.</p>
                <FormField
                    label="Reason to include (optional)"
                    hint="Shown to them in the email. Leave blank to send no reason."
                    error={rejection.errors.reason}
                >
                    <textarea
                        rows={3}
                        maxLength={500}
                        value={rejection.data.reason}
                        onChange={(e) => rejection.setData('reason', e.target.value)}
                        className="block w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                </FormField>
            </ConfirmDialog>
        </Section>
    );
}

export default function Show({
    affiliate,
    clients = [],
    summary = null,
    paidByYear = [],
    commissions = [],
    withdrawals = [],
    defaultCommission = null,
    flash = {},
    errors = {},
}) {
    const [confirm, setConfirm] = useState(null);
    const [processing, setProcessing] = useState(false);
    const status = AFFILIATE_STATUS[affiliate.status] ?? { label: affiliate.status, tone: 'neutral' };
    const account = ACCOUNT_STATUS[affiliate.account_status];

    const post = (action) => {
        setProcessing(true);
        router.post(`/admin/affiliates/${affiliate.id}/${action}`, {}, {
            preserveScroll: true,
            onFinish: () => {
                setProcessing(false);
                setConfirm(null);
            },
        });
    };

    return (
        <AdminLayout header={affiliate.name}>
            <Head title={`${affiliate.name} — Affiliate`} />

            <p className="mb-4">
                <Link href="/admin/affiliates" className="underline">
                    ← All affiliates
                </Link>
            </p>

            {flash.status && <Alert tone="success" className="mb-4">{flash.status}</Alert>}
            {['review', 'invite'].map(
                (key) =>
                    errors[key] && (
                        <Alert key={key} tone="error" className="mb-4" title="Nothing was changed">
                            {errors[key]}
                        </Alert>
                    ),
            )}

            <div className="mb-6 flex flex-wrap items-center gap-3">
                <StatusBadge status={affiliate.status} label={status.label} tone={status.tone} />
                {affiliate.commission_amount !== null && (
                    <span className="text-base text-gray-700">
                        Commission:{' '}
                        <strong>
                            <Money value={affiliate.commission_amount} />
                        </strong>{' '}
                        per referral
                    </span>
                )}
                <Link href={`/admin/affiliates/${affiliate.id}/edit`} className={`${secondary} ml-auto`}>
                    Edit details
                </Link>
            </div>

            {affiliate.status === 'pending' && <Review affiliate={affiliate} defaultCommission={defaultCommission} />}

            <Section title="Details">
                <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    {[
                        ['Company', affiliate.company],
                        ['Email', affiliate.email],
                        ['Telephone', affiliate.phone],
                        ['Signed up', `${formatDate(affiliate.created_at)} (${affiliate.source === 'self' ? 'on the website' : 'added by the office'})`],
                        ['Reviewed', affiliate.reviewed_at ? `${formatDate(affiliate.reviewed_at)}${affiliate.reviewed_by ? ` by ${affiliate.reviewed_by}` : ''}` : null],
                        ['Reason given', affiliate.status === 'rejected' ? affiliate.rejection_reason : null],
                    ]
                        .filter(([, value]) => value)
                        .map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-sm font-medium text-gray-600">{label}</dt>
                                <dd className="mt-0.5 break-words text-base text-gray-900">{value}</dd>
                            </div>
                        ))}
                </dl>
                {affiliate.notes && (
                    <div className="mt-4">
                        <p className="text-sm font-medium text-gray-600">Office notes (only the office sees these)</p>
                        <p className="mt-1 whitespace-pre-line text-base text-gray-900">{affiliate.notes}</p>
                    </div>
                )}
            </Section>

            {affiliate.referral_link && (
                <Section title="Referral link">
                    <p className="mb-2 text-base text-gray-700">
                        Applications started from this link are credited to {affiliate.name}.
                    </p>
                    <p className="break-all rounded-md bg-gray-50 p-3 font-mono text-sm text-gray-900">
                        {affiliate.referral_link}
                    </p>
                </Section>
            )}


            <Section title={`Clients (${clients.length})`}>
                {clients.length === 0 ? (
                    <p className="text-base text-gray-700">
                        None yet. Clients appear here when {affiliate.name} adds them or someone applies through their link.
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-left text-base">
                            <thead>
                                <tr className="border-b border-gray-200 text-sm text-gray-600">
                                    <th scope="col" className="py-2 pr-4 font-medium">Client</th>
                                    <th scope="col" className="py-2 pr-4 font-medium">How</th>
                                    <th scope="col" className="py-2 pr-4 font-medium">Stage</th>
                                    <th scope="col" className="py-2 pr-4 font-medium">Application</th>
                                    <th scope="col" className="py-2 font-medium">Added</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {clients.map((c) => {
                                    const stage = CLIENT_STAGE[c.stage] ?? { label: c.stage, tone: 'neutral' };
                                    return (
                                        <tr key={c.id}>
                                            <td className="py-2 pr-4">
                                                <span className="font-medium text-gray-900">{c.name}</span>
                                                {(c.email || c.phone) && (
                                                    <span className="block text-sm text-gray-600">
                                                        {[c.email, c.phone].filter(Boolean).join(' · ')}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-2 pr-4 text-sm text-gray-700">{CLIENT_SOURCE[c.source] ?? c.source}</td>
                                            <td className="py-2 pr-4">
                                                <StatusBadge status={c.stage} label={stage.label} tone={stage.tone} />
                                            </td>
                                            <td className="py-2 pr-4">
                                                {c.application ? (
                                                    <Link href={`/admin/applications/${c.application.id}`} className="underline">
                                                        {c.application.reference}
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="py-2 text-sm text-gray-700">{formatDate(c.added_on)}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>

            {summary && (commissions.length > 0 || withdrawals.length > 0) && (
                <AffiliateEarnings
                    summary={summary}
                    paidByYear={paidByYear}
                    commissions={commissions}
                    withdrawals={withdrawals}
                    error={errors.commission}
                />
            )}

            {['approved', 'suspended'].includes(affiliate.status) && (
                <Section title="Sign-in">
                    <p className="mb-3 text-base text-gray-700">
                        {account ? (
                            <StatusBadge status={affiliate.account_status} label={account.label} tone={account.tone} />
                        ) : (
                            'No account has been created yet.'
                        )}
                    </p>
                    <div className="flex flex-col gap-3 sm:flex-row">
                        {affiliate.status === 'approved' && affiliate.account_status !== 'active' && (
                            <button
                                type="button"
                                disabled={!affiliate.email || processing}
                                onClick={() => post('invite')}
                                className={secondary}
                            >
                                {affiliate.account_status === 'invited' ? 'Resend sign-in link' : 'Send sign-in link'}
                            </button>
                        )}
                        {affiliate.status === 'approved' && (
                            <button type="button" onClick={() => setConfirm('suspend')} className={secondary}>
                                Suspend
                            </button>
                        )}
                        {affiliate.status === 'suspended' && (
                            <button type="button" onClick={() => setConfirm('reinstate')} className={primary}>
                                Reinstate
                            </button>
                        )}
                    </div>
                    {affiliate.status === 'approved' && !affiliate.email && (
                        <p className="mt-2 text-sm text-gray-600">Add an email address to send a sign-in link.</p>
                    )}
                </Section>
            )}

            <ConfirmDialog
                open={confirm !== null}
                title={confirm === 'suspend' ? `Suspend ${affiliate.name}?` : `Reinstate ${affiliate.name}?`}
                confirmLabel={confirm === 'suspend' ? 'Suspend' : 'Reinstate'}
                tone={confirm === 'suspend' ? 'danger' : undefined}
                processing={processing}
                onCancel={() => setConfirm(null)}
                onConfirm={() => post(confirm)}
            >
                {confirm === 'suspend'
                    ? 'They will be signed out and cannot sign in until reinstated. Their clients and earnings are kept.'
                    : 'They will be able to sign in again.'}
            </ConfirmDialog>
        </AdminLayout>
    );
}
