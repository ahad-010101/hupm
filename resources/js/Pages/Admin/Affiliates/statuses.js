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

/** [WP-61] A client's stage, as the office sees it. Text as well as colour. */
export const CLIENT_STAGE = {
    referred: { label: 'Referred', tone: 'neutral' },
    applied: { label: 'Applied', tone: 'pending' },
    approved: { label: 'Approved', tone: 'settled' },
    leased: { label: 'Leased', tone: 'settled' },
    closed: { label: 'Not going ahead', tone: 'neutral' },
};

export const CLIENT_SOURCE = {
    manual: 'Added by the affiliate',
    link: 'Referral link',
    admin: 'Set by the office',
};
