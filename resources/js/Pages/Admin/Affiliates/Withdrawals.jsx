import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import Alert from '@/Components/Alert';
import Money from '@/Components/Money';
import StatusBadge from '@/Components/StatusBadge';
import EmptyState from '@/Components/EmptyState';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { WITHDRAWAL_STATUS } from './statuses';

/**
 * Affiliate payouts.  [WP-62, D-37, AC-AFF-15]
 *
 * Requests waiting to be paid, oldest first. The office pays outside HUPM,
 * then records how and a reference here. No bank details, ever (I-5).
 */

const shortDate = (iso) =>
    iso
        ? new Intl.DateTimeFormat('en-US', {
              timeZone: 'America/New_York',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }).format(new Date(iso))
        : '—';

function PayForm({ withdrawal, methods, onDone }) {
    const form = useForm({ payout_method: 'check', payout_reference: '' });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/admin/affiliate-withdrawals/${withdrawal.id}/pay`, { preserveScroll: true, onSuccess: onDone });
            }}
            className="mt-3 rounded-md border border-gray-300 bg-gray-50 p-3"
        >
            <p className="mb-2 text-base text-gray-800">
                Record how you paid <Money value={withdrawal.amount} />. {withdrawal.affiliate?.name} is emailed.
            </p>
            <div className="flex flex-wrap items-end gap-3">
                <div>
                    <label htmlFor={`method-${withdrawal.id}`} className="block text-sm text-gray-700">
                        Paid by
                    </label>
                    <select
                        id={`method-${withdrawal.id}`}
                        value={form.data.payout_method}
                        onChange={(e) => form.setData('payout_method', e.target.value)}
                        className="mt-1 min-h-touch rounded-md border-gray-300 text-base"
                    >
                        {Object.entries(methods).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grow">
                    <label htmlFor={`ref-${withdrawal.id}`} className="block text-sm text-gray-700">
                        Check number or confirmation code (optional)
                    </label>
                    <input
                        id={`ref-${withdrawal.id}`}
                        value={form.data.payout_reference}
                        onChange={(e) => form.setData('payout_reference', e.target.value)}
                        maxLength={60}
                        autoComplete="off"
                        aria-invalid={form.errors.payout_reference ? 'true' : undefined}
                        aria-describedby={`ref-help-${withdrawal.id}`}
                        className="mt-1 block min-h-touch w-full rounded-md border-gray-300 text-base"
                    />
                </div>
            </div>
            <p id={`ref-help-${withdrawal.id}`} className="mt-1 text-sm text-gray-600">
                Never an account or routing number.
            </p>
            {(form.errors.payout_reference || form.errors.payout_method) && (
                <p className="mt-1 text-base font-medium text-overdue-fg">
                    {form.errors.payout_reference || form.errors.payout_method}
                </p>
            )}
            <div className="mt-3 flex gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700 disabled:opacity-60"
                >
                    {form.processing ? 'Saving…' : 'Mark paid'}
                </button>
                <button
                    type="button"
                    onClick={onDone}
                    className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base"
                >
                    Cancel
                </button>
            </div>
        </form>
    );
}

export default function Withdrawals({ withdrawals, recent, methods, flash = {}, errors = {} }) {
    const [paying, setPaying] = useState(null);
    const [rejecting, setRejecting] = useState(null);
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);

    return (
        <AdminLayout header="Affiliate payouts">
            <Head title="Affiliate payouts" />

            {flash.status && (
                <Alert tone="success" className="mb-4">
                    {flash.status}
                </Alert>
            )}
            {errors.withdrawal && (
                <Alert tone="error" className="mb-4">
                    {errors.withdrawal}
                </Alert>
            )}

            <p className="mb-4 max-w-3xl text-base text-gray-700">
                Pay each request outside HUPM by check, Zelle or transfer, then mark it paid here. Turning one
                down returns the amount to the affiliate's available commission.
            </p>

            <h2 className="mb-2 text-lg font-semibold text-gray-900">Waiting to be paid ({withdrawals.length})</h2>
            {withdrawals.length === 0 ? (
                <EmptyState title="No requests waiting." description="Affiliates' withdrawal requests appear here." />
            ) : (
                <ul className="mb-8 space-y-3">
                    {withdrawals.map((w) => (
                        <li key={w.id} className="rounded-lg border border-gray-200 bg-white p-4">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="text-xl font-semibold">
                                        <Money value={w.amount} />
                                    </p>
                                    <p className="text-base">
                                        <Link href={`/admin/affiliates/${w.affiliate?.id}`} className="underline">
                                            {w.affiliate?.name}
                                        </Link>
                                        {w.affiliate?.company && ` · ${w.affiliate.company}`}
                                    </p>
                                    <p className="text-sm text-gray-600">
                                        {[w.affiliate?.email, w.affiliate?.phone].filter(Boolean).join(' · ')}
                                    </p>
                                    <p className="text-sm text-gray-600">Requested {shortDate(w.requested_at)}</p>
                                </div>
                                {paying !== w.id && (
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setPaying(w.id)}
                                            className="inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700"
                                        >
                                            Mark paid
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setReason('');
                                                setRejecting(w);
                                            }}
                                            className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base"
                                        >
                                            Turn down
                                        </button>
                                    </div>
                                )}
                            </div>
                            {paying === w.id && <PayForm withdrawal={w} methods={methods} onDone={() => setPaying(null)} />}
                        </li>
                    ))}
                </ul>
            )}

            {recent.length > 0 && (
                <>
                    <h2 className="mb-2 mt-8 text-lg font-semibold text-gray-900">Recently decided</h2>
                    <ul className="divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white">
                        {recent.map((w) => {
                            const s = WITHDRAWAL_STATUS[w.status] ?? { label: w.status, tone: 'neutral' };
                            return (
                                <li key={w.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                    <span>
                                        <span className="font-semibold">
                                            <Money value={w.amount} />
                                        </span>{' '}
                                        to {w.affiliate?.name}
                                        <span className="block text-sm text-gray-600">
                                            {shortDate(w.decided_at)}
                                            {w.method && ` · ${w.method}`}
                                            {w.reference && ` · ${w.reference}`}
                                        </span>
                                    </span>
                                    <StatusBadge status={w.status} label={s.label} tone={s.tone} />
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}

            <ConfirmDialog
                open={rejecting !== null}
                title="Turn down this request?"
                confirmLabel="Turn down"
                tone="danger"
                processing={processing}
                onCancel={() => setRejecting(null)}
                onConfirm={() => {
                    setProcessing(true);
                    router.post(
                        `/admin/affiliate-withdrawals/${rejecting.id}/reject`,
                        { reason },
                        {
                            preserveScroll: true,
                            onFinish: () => {
                                setProcessing(false);
                                setRejecting(null);
                            },
                        },
                    );
                }}
            >
                <p className="mb-3">
                    {rejecting?.affiliate?.name} is emailed, and the amount goes back to their available commission.
                </p>
                <label htmlFor="reject-reason" className="block text-sm font-medium text-gray-800">
                    Reason (optional, included in the email)
                </label>
                <textarea
                    id="reject-reason"
                    rows={2}
                    maxLength={500}
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    className="mt-1 block w-full rounded-md border-gray-300 text-base"
                />
            </ConfirmDialog>
        </AdminLayout>
    );
}
