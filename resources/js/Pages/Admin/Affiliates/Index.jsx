import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import Alert from '@/Components/Alert';
import ConfirmDialog from '@/Components/ConfirmDialog';

/**
 * Affiliates.  [WP-59, D-36]
 *
 * Outside parties with their own login. What they can do once signed in is
 * still being decided; for now they see their own details and nothing else.
 */
export default function Index({ affiliates, flash = {}, errors = {} }) {
    const [confirming, setConfirming] = useState(null);
    const [processing, setProcessing] = useState(false);

    const link =
        'underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600';

    const columns = [
        { key: 'name', header: 'Affiliate' },
        { key: 'company', header: 'Company', render: (a) => a.company || '—' },
        { key: 'email', header: 'Email', render: (a) => a.email || '—' },
        {
            key: 'active',
            header: 'Status',
            // Never colour alone (UI §9): the state is in the words.
            render: (a) =>
                a.active ? (
                    <StatusBadge status="active" label="Active" tone="settled" />
                ) : (
                    <StatusBadge status="inactive" label="Inactive" tone="neutral" />
                ),
        },
        {
            key: 'account_status',
            header: 'Login',
            render: (a) =>
                a.account_status === 'active' ? (
                    <StatusBadge status="active" label="Can sign in" tone="settled" />
                ) : a.account_status === 'invited' ? (
                    <StatusBadge status="invited" label="Invited" tone="pending" />
                ) : a.account_status === 'suspended' ? (
                    <StatusBadge status="suspended" label="Suspended" tone="neutral" />
                ) : (
                    <span className="text-sm text-gray-600">No account</span>
                ),
        },
        {
            key: 'actions',
            header: 'Actions',
            align: 'right',
            render: (a) => (
                <span className="flex flex-col items-end gap-1">
                    <span className="flex justify-end gap-3">
                        <Link href={`/admin/affiliates/${a.id}/edit`} className={link}>
                            Edit
                        </Link>
                        {(a.account_status === null || a.account_status === 'invited') && (
                            <button
                                type="button"
                                disabled={!a.email}
                                aria-label={
                                    a.email ? undefined : `Invite ${a.name} — unavailable. Add an email address first.`
                                }
                                onClick={() =>
                                    router.post(`/admin/affiliates/${a.id}/invite`, {}, { preserveScroll: true })
                                }
                                className={a.email ? link : 'cursor-not-allowed text-gray-500'}
                            >
                                {a.account_status === 'invited' ? 'Resend link' : 'Invite'}
                            </button>
                        )}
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
                    {a.account_status === null && !a.email && (
                        <span className="text-sm text-gray-600">Add an email address to invite them.</span>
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
            {errors.invite && (
                <Alert tone="error" className="mb-4" title="No invitation was sent">
                    {errors.invite}
                </Alert>
            )}

            <p className="mb-4 max-w-prose text-base text-gray-700">
                Affiliates sign in to their own area. For now it shows only their own details; the
                tools they will use are still being decided.
            </p>

            <div className="mb-4 flex justify-end">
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
                        title="No affiliates yet."
                        description="Add one, then invite them by email so they can sign in."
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
