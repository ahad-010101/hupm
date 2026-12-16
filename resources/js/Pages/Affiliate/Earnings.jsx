import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AffiliateLayout from '@/Layouts/AffiliateLayout';
import FormField from '@/Components/FormField';
import Money from '@/Components/Money';
import StatusBadge from '@/Components/StatusBadge';
import EmptyState from '@/Components/EmptyState';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { COMMISSION_STATUS, WITHDRAWAL_STATUS, formatLongDate } from './stages';

/**
 * Earnings.  [WP-62, D-37]
 *
 * Commissions are recorded when a referred client signs a lease and become
 * withdrawable once the office approves them. Asking to be paid is a request;
 * the office pays outside HUPM.
 */

// Whole cents as an integer, from a "1234.50" string, so comparisons never
// touch a float (I-10).
const cents = (s) => {
    const [whole, frac = ''] = String(s ?? '0').split('.');
    return Number(whole) * 100 + Number((frac + '00').slice(0, 2));
};

function Stat({ label, value, help }) {
    return (
        <div className="rounded-lg border border-gray-200 bg-white p-4">
            <dt className="text-sm text-gray-600">{label}</dt>
            <dd className="mt-1 text-2xl font-semibold text-gray-900">
                <Money value={value} />
            </dd>
            {help && <p className="mt-1 text-sm text-gray-600">{help}</p>}
        </div>
    );
}

export default function Earnings({ affiliate, summary, minimum, commissions, withdrawals }) {
    const { errors = {} } = usePage().props;
    const form = useForm({ amount: '' });
    const [cancelling, setCancelling] = useState(null);
    const [processing, setProcessing] = useState(false);

    const canWithdraw = cents(summary.available) >= cents(minimum) && cents(summary.available) > 0;

    return (
        <AffiliateLayout affiliate={affiliate} header="Earnings">
            <Head title="Earnings" />

            {errors.withdrawal && (
                <div role="alert" className="mb-4 rounded-md border border-overdue-border bg-overdue-bg p-3 text-base text-overdue-fg">
                    {errors.withdrawal}
                </div>
            )}

            <dl className="mb-5 grid gap-3 sm:grid-cols-3">
                <Stat label="Available to withdraw" value={summary.available} />
                <Stat label="Waiting for approval" value={summary.pending} help="Earned, not yet approved by the office." />
                <Stat label="Paid to you" value={summary.paid} />
            </dl>

            <section className="mb-5 rounded-lg border border-gray-200 bg-white p-4">
                <h2 className="text-lg font-semibold text-gray-900">Withdraw</h2>
                {canWithdraw ? (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/affiliate/earnings/withdrawals', { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                        noValidate
                        className="mt-2"
                    >
                        <p className="mb-3 text-base text-gray-700">
                            The office pays by check, Zelle or bank transfer and will contact you to arrange it.
                            We never ask for your bank details here.
                        </p>
                        <div className="flex flex-wrap items-end gap-3">
                            <FormField
                                label="Amount ($)"
                                inputMode="decimal"
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value)}
                                error={form.errors.amount}
                                hint={
                                    <>
                                        Between <Money value={minimum} /> and <Money value={summary.available} />.
                                    </>
                                }
                                className="mb-0 w-48"
                                required
                            />
                            <button
                                type="button"
                                onClick={() => form.setData('amount', summary.available)}
                                className="mb-4 min-h-touch text-base underline"
                            >
                                Withdraw all available
                            </button>
                        </div>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="mt-1 inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-60"
                        >
                            {form.processing ? 'Sending…' : 'Request withdrawal'}
                        </button>
                    </form>
                ) : (
                    <p className="mt-2 text-base text-gray-700">
                        You can ask to be paid once at least <Money value={minimum} /> of your commission has been
                        approved.
                    </p>
                )}
            </section>

            <section className="mb-5">
                <h2 className="mb-2 text-lg font-semibold text-gray-900">Commissions</h2>
                {commissions.length === 0 ? (
                    <EmptyState
                        title="No commissions yet."
                        description="A commission is recorded when somebody you referred signs a lease."
                    />
                ) : (
                    <ul className="space-y-3">
                        {commissions.map((c) => {
                            const s = COMMISSION_STATUS[c.status] ?? { label: c.status, tone: 'neutral' };
                            return (
                                <li key={c.id} className="rounded-lg border border-gray-200 bg-white p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="text-base font-semibold text-gray-900">{c.client}</p>
                                            {c.lease_start && (
                                                <p className="text-sm text-gray-600">
                                                    Lease from {formatLongDate(c.lease_start)}
                                                </p>
                                            )}
                                        </div>
                                        <div className="text-right">
                                            <p className="text-lg font-semibold">
                                                <Money value={c.amount} />
                                            </p>
                                            <StatusBadge status={c.status} label={s.label} tone={s.tone} />
                                        </div>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>

            <section>
                <h2 className="mb-2 text-lg font-semibold text-gray-900">Withdrawals</h2>
                {withdrawals.length === 0 ? (
                    <p className="text-base text-gray-700">No withdrawals yet.</p>
                ) : (
                    <ul className="space-y-3">
                        {withdrawals.map((w) => {
                            const s = WITHDRAWAL_STATUS[w.status] ?? { label: w.status, tone: 'neutral' };
                            return (
                                <li key={w.id} className="rounded-lg border border-gray-200 bg-white p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="text-lg font-semibold">
                                                <Money value={w.amount} />
                                            </p>
                                            <p className="text-sm text-gray-600">Requested {formatLongDate(w.requested_at)}</p>
                                            {w.status === 'paid' && (
                                                <p className="text-sm text-gray-600">
                                                    Paid {formatLongDate(w.decided_at)} by {w.method}
                                                    {w.reference && ` · ${w.reference}`}
                                                </p>
                                            )}
                                            {w.status === 'rejected' && w.reason && (
                                                <p className="text-sm text-gray-600">{w.reason}</p>
                                            )}
                                        </div>
                                        <StatusBadge status={w.status} label={s.label} tone={s.tone} />
                                    </div>
                                    {w.status === 'requested' && (
                                        <button
                                            type="button"
                                            onClick={() => setCancelling(w)}
                                            className="mt-2 min-h-touch text-base underline"
                                        >
                                            Cancel request
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>

            <ConfirmDialog
                open={cancelling !== null}
                title="Cancel this request?"
                confirmLabel="Cancel request"
                cancelLabel="Keep it"
                processing={processing}
                onCancel={() => setCancelling(null)}
                onConfirm={() => {
                    setProcessing(true);
                    router.post(`/affiliate/earnings/withdrawals/${cancelling.id}/cancel`, {}, {
                        preserveScroll: true,
                        onFinish: () => {
                            setProcessing(false);
                            setCancelling(null);
                        },
                    });
                }}
            >
                The amount goes back to your available commission.
            </ConfirmDialog>
        </AffiliateLayout>
    );
}
