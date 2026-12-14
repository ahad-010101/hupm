/**
 * Affiliate and login states, in words.  [WP-60]
 *
 * Never colour alone (UI §9): every badge carries its label.
 */
export const AFFILIATE_STATUS = {
    pending: { label: 'Waiting for approval', tone: 'due' },
    approved: { label: 'Approved', tone: 'settled' },
    suspended: { label: 'Suspended', tone: 'neutral' },
    rejected: { label: 'Not approved', tone: 'neutral' },
};

export const ACCOUNT_STATUS = {
    active: { label: 'Can sign in', tone: 'settled' },
    invited: { label: 'Invited', tone: 'pending' },
    suspended: { label: 'Suspended', tone: 'neutral' },
};
