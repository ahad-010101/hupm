import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import AffiliateLayout from '@/Layouts/AffiliateLayout';
import Money from '@/Components/Money';
import { STAGES } from './stages';

/**
 * Affiliate overview.  [WP-59, WP-61, D-37]
 *
 * The referral link to share, and how their clients are getting on.
 */
export default function Dashboard({ affiliate, stages = {}, earnings = null }) {
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(affiliate.referral_link);
            setCopied(true);
            setTimeout(() => setCopied(false), 3000);
        } catch {
            setCopied(false);
        }
    };

    const total = Object.values(stages).reduce((sum, n) => sum + n, 0);

    return (
        <AffiliateLayout affiliate={affiliate} header={`Welcome, ${affiliate.name}`}>
            <Head title="Affiliate" />

            {affiliate.referral_link && (
                <section className="mb-5 rounded-lg border border-gray-200 bg-white p-4">
                    <h2 className="text-lg font-semibold text-gray-900">Your referral link</h2>
                    <p className="mt-1 text-base text-gray-700">
                        Share this link. Anyone who applies to rent through it is credited to you
                        {affiliate.commission_amount !== null && (
                            <>
                                , and you earn{' '}
                                <strong>
                                    <Money value={affiliate.commission_amount} />
                                </strong>{' '}
                                when they sign a lease
                            </>
                        )}
                        .
                    </p>
                    <p className="mt-3 break-all rounded-md bg-gray-50 p-3 font-mono text-sm text-gray-900">
                        {affiliate.referral_link}
                    </p>
                    <button
                        type="button"
                        onClick={copy}
                        className="mt-3 inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                    >
                        Copy link
                    </button>
                    <span role="status" className="ml-3 text-sm text-settled-fg">
                        {copied ? 'Copied.' : ''}
                    </span>
                </section>
            )}

            {earnings && (
                <section className="mb-5 rounded-lg border border-gray-200 bg-white p-4">
                    <div className="flex items-baseline justify-between gap-3">
                        <h2 className="text-lg font-semibold text-gray-900">Your earnings</h2>
                        <Link href="/affiliate/earnings" className="text-base underline">
                            See earnings
                        </Link>
                    </div>
                    <dl className="mt-3 grid grid-cols-3 gap-3">
                        {[
                            ['Available', earnings.available],
                            ['Waiting for approval', earnings.pending],
                            ['Paid to you', earnings.paid],
                        ].map(([label, value]) => (
                            <div key={label} className="rounded-md bg-gray-50 p-3">
                                <dt className="text-sm text-gray-600">{label}</dt>
                                <dd className="text-lg font-semibold text-gray-900">
                                    <Money value={value} />
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>
            )}

            <section className="rounded-lg border border-gray-200 bg-white p-4">
                <div className="flex items-baseline justify-between gap-3">
                    <h2 className="text-lg font-semibold text-gray-900">Your clients</h2>
                    <Link href="/affiliate/clients" className="text-base underline">
                        {total === 0 ? 'Add a client' : 'See all'}
                    </Link>
                </div>
                {total === 0 ? (
                    <p className="mt-2 text-base text-gray-700">
                        No clients yet. Share your link, or add the people you refer so we can match their
                        application to you.
                    </p>
                ) : (
                    <dl className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-5">
                        {Object.entries(STAGES).map(([key, stage]) => (
                            <div key={key} className="rounded-md bg-gray-50 p-3">
                                <dt className="text-sm text-gray-600">{stage.label}</dt>
                                <dd className="text-2xl font-semibold text-gray-900">{stages[key] ?? 0}</dd>
                            </div>
                        ))}
                    </dl>
                )}
            </section>
        </AffiliateLayout>
    );
}
