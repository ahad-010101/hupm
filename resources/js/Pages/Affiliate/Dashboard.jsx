import { Head } from '@inertiajs/react';
import AffiliateLayout from '@/Layouts/AffiliateLayout';
import EmptyState from '@/Components/EmptyState';

/**
 * Affiliate dashboard.  [WP-59, D-36]
 *
 * A welcome and an honest empty state: the tools affiliates will use are still
 * being decided, and this page says so rather than looking broken.
 */
export default function Dashboard({ affiliate }) {
    return (
        <AffiliateLayout affiliate={affiliate} header={`Welcome, ${affiliate.name}`}>
            <Head title="Affiliate" />

            {affiliate.company && <p className="mb-4 text-base text-gray-700">{affiliate.company}</p>}

            <EmptyState
                title="Your tools will appear here."
                description="We are setting up what you will be able to do from this page. In the meantime, please contact the office if you need anything."
            />
        </AffiliateLayout>
    );
}
