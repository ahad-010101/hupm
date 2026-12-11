import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';

/**
 * Text message sign-ups.  [D-35]
 *
 * Everybody who agreed to texts on the public /sms page, newest first. The
 * office copies new numbers into the messaging provider from here, and opens a
 * row's wording when a carrier asks for proof of opt-in.
 *
 * Read-only: there is no route that would accept a change.
 */
/** Where a consent was given. Unknown values fall through as-is. */
const SOURCES = { web_form: 'Sign-up page', contact_form: 'Contact form' };

export default function Index({ consents, filters = {}, timezone = 'America/New_York' }) {
    const [search, setSearch] = useState(filters.search ?? '');

    const submit = (e) => {
        e.preventDefault();
        router.get('/admin/sms-consents', search.trim() ? { search: search.trim() } : {}, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    const when = (iso) =>
        new Intl.DateTimeFormat('en-GB', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            timeZone: timezone,
        }).format(new Date(iso));

    const columns = [
        {
            key: 'at',
            header: 'Signed up',
            render: (row) => <span className="whitespace-nowrap">{row.at ? when(row.at) : '—'}</span>,
        },
        { key: 'name', header: 'Name' },
        {
            key: 'phone',
            header: 'Mobile',
            render: (row) => <span className="whitespace-nowrap font-medium">{row.phone}</span>,
        },
        {
            key: 'proof',
            header: 'What they agreed to',
            render: (row) => (
                <details>
                    <summary className="cursor-pointer text-brand-700 underline">
                        {SOURCES[row.source] ?? row.source}, wording of {row.consent_version}
                    </summary>
                    <p className="mt-2 max-w-prose text-sm text-gray-700">{row.consent_text}</p>
                    {row.ip_address && (
                        <p className="mt-1 text-sm text-gray-600">From address {row.ip_address}</p>
                    )}
                </details>
            ),
        },
    ];

    return (
        <AdminLayout header={<h1 className="text-2xl font-semibold">Text sign-ups</h1>}>
            <Head title="Text sign-ups" />

            <p className="max-w-prose text-base text-gray-700">
                People who agreed to receive text messages on the website&rsquo;s{' '}
                <a href="/sms" target="_blank" rel="noopener" className="font-semibold underline">
                    text message sign-up page
                </a>{' '}
                or ticked the text message box on the contact form. Add new numbers to your messaging service. Anybody who replies STOP is opted out
                there; this list is the record of what they agreed to, and is never edited.
            </p>

            <form onSubmit={submit} className="mt-4 flex flex-wrap items-end gap-2" role="search">
                <div>
                    <label htmlFor="search" className="mb-1 block text-base font-medium">
                        Name or number
                    </label>
                    <input
                        id="search"
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="block min-h-touch w-64 rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                </div>
                <button
                    type="submit"
                    className="inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                >
                    Search
                </button>
            </form>

            <p className="mt-4 text-sm text-gray-600">
                {consents.total.toLocaleString()} {consents.total === 1 ? 'sign-up' : 'sign-ups'}
                {filters.search ? ' matching' : ''} · times shown in {timezone.replace('_', ' ')}
            </p>

            <DataTable
                caption="Text message sign-ups"
                columns={columns}
                rows={consents.data}
                className="mt-2"
                empty={
                    <EmptyState
                        title={filters.search ? 'Nobody matches that search.' : 'No sign-ups yet.'}
                        description={
                            filters.search
                                ? 'Try part of the name, or the last four digits of the number.'
                                : 'Sign-ups from the website appear here as soon as they are made.'
                        }
                    />
                }
            />

            {consents.last_page > 1 && (
                <nav aria-label="Pagination" className="mt-4 flex flex-wrap gap-1">
                    {consents.links.map((link, i) => (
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
