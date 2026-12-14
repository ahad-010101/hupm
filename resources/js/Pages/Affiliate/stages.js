/**
 * A client's progress, in words.  [WP-61, AC-AFF-10]
 *
 * The only thing an affiliate learns about an application. Never colour
 * alone (UI §9).
 */
export const STAGES = {
    referred: { label: 'Referred', tone: 'neutral', help: 'Has not applied yet.' },
    applied: { label: 'Applied', tone: 'pending', help: 'The office is reviewing their application.' },
    approved: { label: 'Approved', tone: 'settled', help: 'Approved, and waiting to sign a lease.' },
    leased: { label: 'Leased', tone: 'settled', help: 'Signed a lease. Your commission has been recorded.' },
    closed: { label: 'Not going ahead', tone: 'neutral', help: 'Their application is not going ahead.' },
};

/** [WP-62] A commission's status, in words. */
export const COMMISSION_STATUS = {
    pending: { label: 'Waiting for approval', tone: 'pending' },
    approved: { label: 'Approved', tone: 'settled' },
    void: { label: 'Cancelled', tone: 'neutral' },
};

/** [WP-62] A withdrawal's status, in words. */
export const WITHDRAWAL_STATUS = {
    requested: { label: 'Requested', tone: 'pending' },
    paid: { label: 'Paid', tone: 'settled' },
    rejected: { label: 'Not paid', tone: 'neutral' },
    cancelled: { label: 'Cancelled', tone: 'neutral' },
};

export function formatLongDate(iso) {
    return iso
        ? new Intl.DateTimeFormat('en-US', {
              timeZone: 'America/New_York',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          }).format(new Date(iso.length === 10 ? `${iso}T12:00:00Z` : iso))
        : '';
}
