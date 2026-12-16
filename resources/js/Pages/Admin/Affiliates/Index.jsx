import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import Alert from '@/Components/Alert';
import ConfirmDialog from '@/Components/ConfirmDialog';
import Money from '@/Components/Money';
import { AFFILIATE_STATUS, ACCOUNT_STATUS } from './statuses';

/**
 * Affiliates.  [WP-59, WP-60, D-37]
 *
 * People who refer renters. They sign up on the public site and wait here
 * for approval, or the office adds them directly.
 */

const TABS = [
    { key: null, label: 'All' },
    { key: 'pending', label: 'Waiting for approval' },
    { key: 'approved', label: 'Approved' },
    { key: 'suspended', label: 'Suspended' },
    { key: 'rejected', label: 'Not approved' },
];

const link =
    'underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600';

export default function Index({ affiliates, filter = null, counts = {}, flash = {}, errors = {} }) {
    const [confirming, setConfirming] = useState(null);
    const [processing, setProcessing] = useState(false);
    const total = Object.values(counts).reduce((sum, n) => sum + n, 0);

    const columns = [
        {
            key: 'name',
            header: 'Affiliate',
            render: (a) => (
                <Link href={`/admin/affiliates/${a.id}`} className={`font-medium ${link}`}>
                    {a.name}
                </Link>
            ),
        },
        { key: 'company', header: 'Company', render: (a) => a.company || '—' },
        {
            key: 'status',
            header: 'Status',
            render: (a) => {
                const s = AFFILIATE_STATUS[a.status] ?? { label: a.status, tone: 'neutral' };
                return <StatusBadge status={a.status} label={s.label} tone={s.tone} />;
            },
        },
        {
            key: 'commission_amount',
            header: 'Per referral',
            align: 'right',
            render: (a) => (a.commission_amount === null ? '—' : <Money value={a.commission_amount} />),
        },
        {
            key: 'account_status',
            header: 'Login',
            render: (a) => {
                const s = ACCOUNT_STATUS[a.account_status];
                return s ? (
                    <StatusBadge status={a.account_status} label={s.label} tone={s.tone} />
                ) : (
                    <span className="text-sm text-gray-600">No account</span>
                );
            },
        },
        {
            key: 'actions',
            header: 'Actions',
            align: 'right',
            render: (a) => (
                <span className="flex justify-end gap-3">
                    <Link href={`/admin/affiliates/${a.id}`} className={link}>
                        {a.status === 'pending' ? 'Review' : 'Open'}
                    </Link>
                    {a.is_deletable && (
                        <button
                            type="button"
                            onClick={() => setConfirming(a)}
                            className="underline text-overdue-fg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-overdue-fg"
                        >
                            Remove
                        </button>
                    )}
                </span>
            ),
        },
    ];

    return (
        <AdminLayout header="Affiliates">
            <Head title="Affiliates" />

            {flash.status && <Alert tone="success" className="mb-4">{flash.status}</Alert>}
            {errors.affiliate && (
                <Alert tone="error" className="mb-4" title="That could not be removed">
                    {errors.affiliate}
                </Alert>
            )}

            {counts.pending > 0 && filter !== 'pending' && (
                <Alert tone="warning" className="mb-4" title="Sign-ups waiting for approval">
                    {counts.pending === 1 ? 'One person has' : `${counts.pending} people have`} signed up on the
                    website and {counts.pending === 1 ? 'is' : 'are'} waiting for a decision.{' '}
                    <Link href="/admin/affiliates?status=pending" className={link}>
                        Review sign-ups
                    </Link>
                </Alert>
            )}

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <nav aria-label="Filter affiliates" className="flex flex-wrap gap-2">
                    {TABS.map((tab) => {
                        const n = tab.key === null ? total : counts[tab.key] ?? 0;
                        const current = filter === tab.key;
                        return (
                            <Link
                                key={tab.label}
                                href={tab.key === null ? '/admin/affiliates' : `/admin/affiliates?status=${tab.key}`}
                                aria-current={current ? 'page' : undefined}
                                className={`inline-flex min-h-touch items-center rounded-md border px-3 text-sm ${
                                    current
                                        ? 'border-brand-600 bg-brand-50 font-semibold text-brand-700'
                                        : 'border-gray-300 text-gray-700 hover:bg-gray-50'
                                }`}
                            >
                                {tab.label} ({n})
                            </Link>
                        );
                    })}
                </nav>
                <Link
                    href="/admin/affiliates/create"
                    className="inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                >
                    Add affiliate
                </Link>
            </div>

            <DataTable
                columns={columns}
                rows={affiliates}
                caption="Affiliates"
                empty={
                    <EmptyState
                        title={filter ? 'Nobody here.' : 'No affiliates yet.'}
                        description={
                            filter
                                ? 'No affiliates have this status.'
                                : 'People can sign up on the website under "Become an affiliate", or you can add one here.'
                        }
                    />
                }
            />

            <ConfirmDialog
                open={confirming !== null}
                title={`Remove ${confirming?.name}?`}
                confirmLabel="Remove"
                tone="danger"
                processing={processing}
                onCancel={() => setConfirming(null)}
                onConfirm={() => {
                    setProcessing(true);
                    router.delete(`/admin/affiliates/${confirming.id}`, {
                        onFinish: () => {
                            setProcessing(false);
                            setConfirming(null);
                        },
                    });
                }}
            >
                This cannot be undone.
            </ConfirmDialog>
        </AdminLayout>
    );
}
