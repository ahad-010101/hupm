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
