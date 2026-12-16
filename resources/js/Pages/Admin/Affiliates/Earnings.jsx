import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import Money from '@/Components/Money';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { COMMISSION_STATUS, WITHDRAWAL_STATUS } from './statuses';

/**
 * An affiliate's commissions and withdrawals, for the office.  [WP-62, WP-63]
 *
 * A pending commission's amount can be changed before it is approved
 * (AC-AFF-17); after that it is fixed, and a correction is a void.
 *
 * A section of Admin/Affiliates/Show, kept in its own file. Not a page: the
 * Inertia resolver only loads .jsx files that are rendered by name, and this
 * one never is.
 */

const shortDate = (iso) =>
    iso
        ? new Intl.DateTimeFormat('en-US', {
              timeZone: 'America/New_York',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }).format(new Date(iso.length === 10 ? `${iso}T12:00:00Z` : iso))
        : '—';

function Figure({ label, value }) {
    return (
        <div className="rounded-md bg-gray-50 p-3">
            <dt className="text-sm text-gray-600">{label}</dt>
            <dd className="text-lg font-semibold text-gray-900">
                <Money value={value} />
            </dd>
        </div>
    );
}

export default function AffiliateEarnings({ summary, paidByYear = [], commissions = [], withdrawals = [], error }) {
    const [voiding, setVoiding] = useState(null);
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [adjusting, setAdjusting] = useState(null);
    const [amount, setAmount] = useState('');
    const [amountError, setAmountError] = useState(null);

    const startAdjusting = (c) => {
        setAmount(c.amount);
        setAmountError(null);
        setAdjusting(c);
    };

    const approve = (id) =>
        router.post(`/admin/affiliate-commissions/${id}/approve`, {}, { preserveScroll: true });

    return (
        <section className="mb-6 rounded-lg border border-gray-200 bg-white p-4 sm:p-6" aria-label="Earnings">
            <h2 className="mb-3 text-lg font-semibold text-gray-900">Earnings</h2>

            {error && (
                <div role="alert" className="mb-3 rounded-md border border-overdue-border bg-overdue-bg p-3 text-base text-overdue-fg">
                    {error}
                </div>
            )}

            <dl className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <Figure label="Waiting for approval" value={summary.pending} />
                <Figure label="Available to withdraw" value={summary.available} />
                <Figure label="Requested" value={summary.requested} />
                <Figure label="Paid" value={summary.paid} />
            </dl>

            {paidByYear.length > 0 && (
                <p className="mb-4 text-sm text-gray-700">
                    Paid by calendar year:{' '}
                    {paidByYear.map((y, i) => (
                        <span key={y.year}>
                            {i > 0 && ' · '}
                            {y.year} <Money value={y.amount} />
                        </span>
                    ))}
                    . HUPM does not collect tax forms; keep these for your own year-end reporting.
                </p>
            )}

            <h3 className="mb-2 text-base font-semibold text-gray-900">Commissions</h3>
            {commissions.length === 0 ? (
                <p className="mb-4 text-base text-gray-700">
                    None yet. One is recorded automatically when a client they referred has an active lease.
                </p>
            ) : (
                <div className="mb-4 overflow-x-auto">
                    <table className="min-w-full text-left text-base">
                        <thead>
                            <tr className="border-b border-gray-200 text-sm text-gray-600">
                                <th scope="col" className="py-2 pr-4 font-medium">Client</th>
                                <th scope="col" className="py-2 pr-4 font-medium">Lease from</th>
                                <th scope="col" className="py-2 pr-4 font-medium">Commission</th>
                                <th scope="col" className="py-2 pr-4 font-medium">Status</th>
                                <th scope="col" className="py-2 font-medium"><span className="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {commissions.map((c) => {
                                const s = COMMISSION_STATUS[c.status] ?? { label: c.status, tone: 'neutral' };
                                return (
                                    <tr key={c.id}>
                                        <td className="py-2 pr-4">{c.client}</td>
                                        <td className="py-2 pr-4 text-sm">{shortDate(c.lease_start)}</td>
                                        <td className="py-2 pr-4">
                                            <span className="font-semibold"><Money value={c.amount} /></span>
                                        </td>
                                        <td className="py-2 pr-4">
                                            <StatusBadge status={c.status} label={s.label} tone={s.tone} />
                                            {c.void_reason && <span className="block text-sm text-gray-600">{c.void_reason}</span>}
                                        </td>
                                        <td className="whitespace-nowrap py-2 text-right">
                                            {c.status === 'pending' && (
                                                <>
                                                    <button type="button" onClick={() => approve(c.id)} className="mr-4 min-h-touch underline">
                                                        Approve
                                                    </button>
                                                    <button type="button" onClick={() => startAdjusting(c)} className="mr-4 min-h-touch underline">
                                                        Change amount
                                                    </button>
                                                </>
                                            )}
                                            {c.status !== 'void' && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setReason('');
                                                        setVoiding(c);
                                                    }}
                                                    className="min-h-touch text-overdue-fg underline"
                                                >
                                                    Void
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}

            <h3 className="mb-2 text-base font-semibold text-gray-900">Withdrawals</h3>
            {withdrawals.length === 0 ? (
                <p className="text-base text-gray-700">None yet.</p>
            ) : (
                <ul className="divide-y divide-gray-100">
                    {withdrawals.map((w) => {
                        const s = WITHDRAWAL_STATUS[w.status] ?? { label: w.status, tone: 'neutral' };
                        return (
                            <li key={w.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>
                                    <span className="font-semibold"><Money value={w.amount} /></span>
                                    <span className="ml-2 text-sm text-gray-600">requested {shortDate(w.requested_at)}</span>
                                    {w.status === 'paid' && (
                                        <span className="block text-sm text-gray-600">
                                            Paid {shortDate(w.decided_at)} by {w.method}
                                            {w.reference && ` · ${w.reference}`}
                                        </span>
                                    )}
                                    {w.reason && <span className="block text-sm text-gray-600">{w.reason}</span>}
                                </span>
                                <StatusBadge status={w.status} label={s.label} tone={s.tone} />
                            </li>
                        );
                    })}
                </ul>
            )}
            {withdrawals.some((w) => w.status === 'requested') && (
                <p className="mt-2 text-sm text-gray-700">
                    Pay or turn down open requests from{' '}
                    <Link href="/admin/affiliate-withdrawals" className="underline">
                        Affiliate payouts
                    </Link>
                    .
                </p>
            )}

            <ConfirmDialog
                open={voiding !== null}
                title="Void this commission?"
                confirmLabel="Void commission"
                tone="danger"
                processing={processing}
                onCancel={() => setVoiding(null)}
                onConfirm={() => {
                    setProcessing(true);
                    router.post(
                        `/admin/affiliate-commissions/${voiding.id}/void`,
                        { reason },
                        {
                            preserveScroll: true,
                            onFinish: () => {
                                setProcessing(false);
                                setVoiding(null);
                            },
                        },
                    );
                }}
            >
                <p className="mb-3">
                    Voiding is final. This client will not earn a commission again, even on a later lease.
                </p>
                <label htmlFor="void-reason" className="block text-sm font-medium text-gray-800">
                    Reason (optional, shown to the office only)
                </label>
                <textarea
                    id="void-reason"
                    rows={2}
                    maxLength={500}
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    className="mt-1 block w-full rounded-md border-gray-300 text-base"
                />
            </ConfirmDialog>

            <ConfirmDialog
                open={adjusting !== null}
                title={adjusting ? `Change the commission for ${adjusting.client}?` : ''}
                confirmLabel="Save amount"
                processing={processing}
                onCancel={() => setAdjusting(null)}
                onConfirm={() => {
                    setProcessing(true);
                    router.patch(
                        `/admin/affiliate-commissions/${adjusting.id}`,
                        { amount },
                        {
                            preserveScroll: true,
                            onSuccess: () => setAdjusting(null),
                            onError: (errs) => setAmountError(errs.amount ?? errs.commission ?? 'That amount could not be saved.'),
                            onFinish: () => setProcessing(false),
                        },
                    );
                }}
            >
                <p className="mb-3">
                    Only this commission changes. What a referral pays this affiliate from now on is set with Edit
                    details.
                </p>
                <label htmlFor="adjust-amount" className="block text-sm font-medium text-gray-800">
                    Amount ($)
                </label>
                <input
                    id="adjust-amount"
                    type="text"
                    inputMode="decimal"
                    value={amount}
                    onChange={(e) => setAmount(e.target.value)}
                    maxLength={9}
                    aria-invalid={amountError ? 'true' : undefined}
                    aria-describedby={amountError ? 'adjust-amount-error' : undefined}
                    className="mt-1 block w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600"
                />
                {amountError && (
                    <p id="adjust-amount-error" role="alert" className="mt-1 text-sm text-overdue-fg">
                        {amountError}
                    </p>
                )}
            </ConfirmDialog>
        </section>
    );
}
