import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import Alert from '@/Components/Alert';

/**
 * Rental applications.  [WP-58, reverses NG-7]
 *
 * Opens on "Submitted" — the ones nobody has looked at yet — because that is
 * the question the office brings to this screen. Drafts are never listed:
 * somebody halfway through the form has not applied.
 */

export const APPLICATION_STATUS = {
    submitted: { label: 'New', tone: 'due' },
    under_review: { label: 'Under review', tone: 'neutral' },
    approved: { label: 'Approved', tone: 'credit' },
    declined: { label: 'Declined', tone: 'overdue' },
    withdrawn: { label: 'Withdrawn', tone: 'neutral' },
};

const SECTION8 = { yes: 'Voucher', pending: 'Voucher pending', no: 'No' };

const TABS = [
    { value: 'submitted', label: 'New' },
    { value: 'under_review', label: 'Under review' },
    { value: 'approved', label: 'Approved' },
    { value: 'declined', label: 'Declined' },
    { value: 'withdrawn', label: 'Withdrawn' },
    { value: 'all', label: 'All' },
];

const longDate = (iso) =>
    iso
        ? new Date(`${iso}T12:00:00`).toLocaleDateString('en-US', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          })
        : '—';

export default function Index({ applications, filters = {}, counts = {}, flash = {} }) {
    const [search, setSearch] = useState(filters.search ?? '');

    const go = (params) =>
        router.get('/admin/applications', { ...filters, ...params }, { preserveScroll: true, preserveState: true });

    const columns = [
        {
            key: 'reference',
            header: 'Reference',
            render: (a) => (
                <Link
                    href={`/admin/applications/${a.id}`}
                    className="font-semibold underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                >
                    {a.reference}
                </Link>
            ),
        },
        { key: 'name', header: 'Applicant' },
        { key: 'property', header: 'Home', hideOnMobile: true, render: (a) => a.property ?? '—' },
        { key: 'submitted_on', header: 'Submitted', render: (a) => longDate(a.submitted_on) },
        { key: 'section8', header: 'Section 8', hideOnMobile: true, render: (a) => SECTION8[a.section8] ?? '—' },
        {
            key: 'status',
            header: 'Status',
            render: (a) => (
                <StatusBadge
                    status={a.status}
                    label={APPLICATION_STATUS[a.status]?.label ?? a.status}
                    tone={APPLICATION_STATUS[a.status]?.tone ?? 'neutral'}
                />
            ),
        },
    ];

    return (
        <AdminLayout header="Rental applications">
            <Head title="Rental applications" />

            {flash.status && (
                <Alert tone="success" className="mb-4">
                    {flash.status}
                </Alert>
            )}

            <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex flex-wrap gap-1" role="group" aria-label="Filter by status">
                    {TABS.map((tab) => {
                        const active = (filters.status ?? 'submitted') === tab.value;
                        const count = tab.value === 'all' ? null : counts[tab.value] ?? 0;

                        return (
                            <button
                                key={tab.value}
                                type="button"
                                onClick={() => go({ status: tab.value, page: undefined })}
                                aria-pressed={active}
                                className={`inline-flex min-h-touch items-center gap-1.5 rounded-md border px-3 text-base focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 ${
                                    active
                                        ? 'border-brand-600 bg-brand-50 font-semibold text-brand-700'
                                        : 'border-gray-300 bg-white text-gray-700'
                                }`}
                            >
                                {tab.label}
                                {count !== null && (
                                    <span className="rounded-full bg-gray-100 px-2 text-sm text-gray-700">{count}</span>
                                )}
                            </button>
                        );
                    })}
                </div>

                <form
                    role="search"
                    onSubmit={(e) => {
                        e.preventDefault();
                        go({ search, page: undefined });
                    }}
                    className="flex gap-2"
                >
                    <label htmlFor="app-search" className="sr-only">
                        Search by name, reference or email
                    </label>
                    <input
                        id="app-search"
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Name, reference or email"
                        className="min-h-touch w-full rounded-md border-gray-300 text-base lg:w-72"
                    />
                    <button
                        type="submit"
                        className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base font-medium hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                    >
                        Search
                    </button>
                </form>
            </div>

            <DataTable
                columns={columns}
                rows={applications.data}
                caption="Rental applications"
                empty={
                    <EmptyState
                        title="No applications here."
                        description="Applications submitted at /apply appear on the New tab."
                    />
                }
            />

            {applications.last_page > 1 && (
                <nav aria-label="Pagination" className="mt-4 flex flex-wrap gap-1">
                    {applications.links.map((link, i) => (
                        <Link
                            key={i}
                            href={link.url ?? '#'}
                            aria-current={link.active ? 'page' : undefined}
                            className={`inline-flex min-h-touch min-w-touch items-center justify-center rounded-md border px-3 text-base focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 ${
                                link.active
                                    ? 'border-brand-600 bg-brand-50 font-semibold text-brand-700'
                                    : 'border-gray-300 bg-white text-gray-700'
                            } ${!link.url ? 'pointer-events-none opacity-50' : ''}`}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ))}
                </nav>
            )}
        </AdminLayout>
    );
}
