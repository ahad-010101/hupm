import { Link, usePage } from '@inertiajs/react';
import UserMenu from '@/Components/UserMenu';

/**
 * The affiliate's shell.  [WP-59, WP-61, WP-62]
 *
 * Phone-first like the vendor shell: a header with their name and the account
 * menu, and the sections in a bar along the bottom.
 */
const TABS = [
    { href: '/affiliate', label: 'Overview', glyph: '🏠', exact: true },
    { href: '/affiliate/clients', label: 'Clients', glyph: '👥' },
    { href: '/affiliate/earnings', label: 'Earnings', glyph: '💵' },
];

export default function AffiliateLayout({ affiliate = null, header, children }) {
    const { url, props } = usePage();
    const flash = props.flash ?? {};
    const path = url.split('?')[0];

    return (
        <div className="min-h-screen bg-gray-50 pb-20">
            <header className="border-b border-gray-200 bg-white">
                <div className="mx-auto flex max-w-3xl items-center justify-between gap-4 px-4 py-3">
                    <Link
                        href="/affiliate"
                        className="text-lg font-semibold text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                    >
                        {affiliate?.company || affiliate?.name || 'Affiliate'}
                    </Link>
                    <UserMenu />
                </div>
            </header>

            <main className="mx-auto max-w-3xl px-4 py-5">
                {header && <h1 className="mb-4 text-xl font-semibold text-gray-900">{header}</h1>}

                {flash.status && (
                    <div role="status" className="mb-4 rounded-md border border-settled-border bg-settled-bg p-3 text-base text-settled-fg">
                        {flash.status}
                    </div>
                )}

                {children}
            </main>

            <nav aria-label="Sections" className="fixed inset-x-0 bottom-0 border-t border-gray-200 bg-white">
                <ul className="mx-auto flex max-w-3xl">
                    {TABS.map((tab) => {
                        const current = tab.exact ? path === tab.href : path.startsWith(tab.href);
                        return (
                            <li key={tab.href} className="flex-1">
                                <Link
                                    href={tab.href}
                                    aria-current={current ? 'page' : undefined}
                                    className={`flex min-h-touch flex-col items-center justify-center py-2 text-sm ${
                                        current ? 'font-semibold text-brand-700' : 'text-gray-600'
                                    }`}
                                >
                                    <span aria-hidden="true">{tab.glyph}</span>
                                    {tab.label}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>
        </div>
    );
}
