import { Link, usePage } from '@inertiajs/react';
import UserMenu from '@/Components/UserMenu';

/**
 * The affiliate's shell.  [WP-59]
 *
 * Copied from VendorLayout: a header with their name and the account menu, and
 * nothing to navigate to yet. Sections arrive with the features (D-36).
 */
export default function AffiliateLayout({ affiliate = null, header, children }) {
    const { props } = usePage();
    const flash = props.flash ?? {};

    return (
        <div className="min-h-screen bg-gray-50">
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
                    <div className="mb-4 rounded-md border border-settled-border bg-settled-bg p-3 text-base text-settled-fg">
                        {flash.status}
                    </div>
                )}

                {children}
            </main>
        </div>
    );
}
