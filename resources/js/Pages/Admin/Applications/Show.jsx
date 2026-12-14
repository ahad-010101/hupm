import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';
import Alert from '@/Components/Alert';
import Money from '@/Components/Money';
import { APPLICATION_STATUS } from './Index';

/**
 * One rental application.  [WP-58, D-30]
 *
 * The SSN is not in this page's props. "Reveal" asks the server for it, the
 * request is audited, and the number lives only in this component's state —
 * gone on navigation, never in a flash message and never in Inertia's page
 * history.
 *
 * "Download application" fetches a ZIP — a PDF of every answer with the SSN
 * masked, plus each document — through a link signed for five minutes, and is
 * audited (AC-APP-17). A plain <a>, not an Inertia visit: it is a file.
 *
 * Decline and withdraw use inline panels rather than a dialog: they ask for
 * typed input, and a modal that steals focus on every keystroke is a bug this
 * project has already had once.
 */

const longDate = (value) => {
    if (!value) return '—';
    const date = value.length === 10 ? new Date(`${value}T12:00:00`) : new Date(value);
    return date.toLocaleDateString('en-US', { day: 'numeric', month: 'long', year: 'numeric' });
};

const dateTime = (iso) =>
    iso
        ? new Date(iso).toLocaleString('en-US', {
              day: 'numeric',
              month: 'long',
              year: 'numeric',
              hour: 'numeric',
              minute: '2-digit',
          })
        : '—';

// The shared <Money> (string in, never a float — I-10), so income reads
// "$2,450.00" like every other figure in the console.
const money = (v) => (v === null || v === undefined || v === '' ? '—' : <Money value={String(v)} />);
const text = (v) => (v === null || v === undefined || v === '' ? '—' : v);

function Section({ title, rows }) {
    return (
        <section className="rounded-lg border border-gray-200 bg-white" aria-label={title}>
            <h2 className="border-b border-gray-200 px-4 py-3 text-lg font-semibold">{title}</h2>
            <dl className="divide-y divide-gray-100">
                {rows.map(([label, value]) => (
                    <div key={label} className="grid gap-1 px-4 py-2 sm:grid-cols-3">
                        <dt className="text-sm text-gray-600">{label}</dt>
                        <dd className="whitespace-pre-line text-base sm:col-span-2">{value}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

// [WP-61, AC-AFF-09] The office decides who referred an application. The
// link and the email match credit automatically; only this moves a credit.
function AffiliatePanel({ applicationId, referral, options }) {
    const current = referral?.affiliate_id ? String(referral.affiliate_id) : '';
    const form = useForm({ affiliate_id: current });
    const how = { link: 'their referral link', manual: 'a client they added', admin: 'the office' };

    return (
        <section className="rounded-lg border border-gray-200 bg-white p-4" aria-label="Affiliate referral">
            <h2 className="text-lg font-semibold">Affiliate referral</h2>
            <p className="mt-1 text-base text-gray-700">
                {referral
                    ? `Credited to ${referral.name}, through ${how[referral.source] ?? referral.source}.`
                    : 'Not credited to an affiliate.'}
            </p>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/admin/applications/${applicationId}/affiliate`, { preserveScroll: true });
                }}
                className="mt-3 flex flex-wrap items-end gap-3"
            >
                <div>
                    <label htmlFor="affiliate-credit" className="block text-sm text-gray-600">
                        Credit this application to
                    </label>
                    <select
                        id="affiliate-credit"
                        value={form.data.affiliate_id}
                        onChange={(e) => form.setData('affiliate_id', e.target.value)}
                        className="mt-1 min-h-touch rounded-md border-gray-300 text-base"
                    >
                        <option value="">No affiliate</option>
                        {options.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.company ? `${o.name} (${o.company})` : o.name}
                            </option>
                        ))}
                    </select>
                </div>
                <button
                    type="submit"
                    disabled={form.processing || form.data.affiliate_id === current}
                    className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base font-medium hover:bg-gray-50 disabled:opacity-50"
                >
                    {form.processing ? 'Saving…' : 'Save'}
                </button>
            </form>
            {form.errors.affiliate_id && (
                <p className="mt-2 text-base font-medium text-overdue-fg">{form.errors.affiliate_id}</p>
            )}
        </section>
    );
}

function ReasonPanel({ id, action, title, help, submitLabel, tone, onClose }) {
    const form = useForm({ reason: '' });

    return (
        <form
            id={id}
            onSubmit={(e) => {
                e.preventDefault();
                form.post(action, { preserveScroll: true, onSuccess: onClose });
            }}
            className="mt-3 rounded-lg border border-gray-300 bg-gray-50 p-4"
        >
            <label htmlFor={`${id}-reason`} className="block text-base font-semibold">
                {title}
            </label>
            <p className="mt-1 text-sm text-gray-600">{help}</p>
            <textarea
                id={`${id}-reason`}
                rows={3}
                maxLength={500}
                value={form.data.reason}
                onChange={(e) => form.setData('reason', e.target.value)}
                aria-invalid={form.errors.reason ? 'true' : undefined}
                className="mt-2 block w-full rounded-md border-gray-300 text-base"
            />
            {form.errors.reason && <p className="mt-1 text-base font-medium text-overdue-fg">{form.errors.reason}</p>}
            <div className="mt-3 flex flex-wrap gap-2">
                <button
                    type="submit"
                    disabled={form.processing || form.data.reason.trim().length < 3}
                    className={`inline-flex min-h-touch items-center rounded-md px-4 text-base font-semibold text-white disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 ${
                        tone === 'danger' ? 'bg-overdue-fg hover:opacity-90' : 'bg-brand-600 hover:bg-brand-700'
                    }`}
                >
                    {form.processing ? 'Saving…' : submitLabel}
                </button>
                <button
                    type="button"
                    onClick={onClose}
                    className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base"
                >
                    Cancel
                </button>
            </div>
        </form>
    );
}

export default function Show({
    application: a,
    answers,
    labels,
    documents,
    downloadUrl,
    referral = null,
    affiliateOptions = [],
    flash = {},
    errors = {},
}) {
    const [ssn, setSsn] = useState(null);
    const [ssnError, setSsnError] = useState(null);
    const [revealing, setRevealing] = useState(false);
    const [panel, setPanel] = useState(null);

    const plain = useForm({});
    const remove = useForm({ confirm_reference: '', reason: '' });

    const open = ['submitted', 'under_review'].includes(a.status);

    const reveal = async () => {
        setRevealing(true);
        setSsnError(null);
        try {
            const { data } = await window.axios.post(`/admin/applications/${a.id}/reveal-ssn`);
            setSsn(data.ssn);
        } catch {
            setSsnError('It could not be shown just now. Please try again.');
        } finally {
            setRevealing(false);
        }
    };

    const p = answers.personal;
    const e = answers.employment;
    const r = answers.rental_history;
    const s = answers.section_8;

    const address = [p.street, p.unit, p.city, [p.state, p.postal_code].filter(Boolean).join(' ')]
        .filter(Boolean)
        .join(', ');

    const status = APPLICATION_STATUS[a.status] ?? { label: a.status, tone: 'neutral' };

    return (
        <AdminLayout header={`Application ${a.reference}`}>
            <Head title={`Application ${a.reference}`} />

            <Link
                href="/admin/applications"
                className="mb-4 inline-block text-base underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
            >
                Back to applications
            </Link>

            {flash.status && (
                <Alert tone="success" className="mb-4">
                    {flash.status}
                </Alert>
            )}
            {errors.application && (
                <Alert tone="error" className="mb-4">
                    {errors.application}
                </Alert>
            )}

            <div className="mb-6 rounded-lg border border-gray-200 bg-white p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p className="text-2xl font-semibold">{a.name}</p>
                        <p className="mt-1 text-gray-700">
                            Applying for {a.property ?? '—'} · move-in {longDate(a.desired_move_in)}
                        </p>
                        <p className="mt-1 text-sm text-gray-600">Submitted {dateTime(a.submitted_at)}</p>
                    </div>
                    <StatusBadge status={a.status} label={status.label} tone={status.tone} />
                </div>

                {a.decision_reason && (
                    <p className="mt-3 rounded-md bg-gray-50 p-3 text-base">
                        <span className="font-semibold">Reason recorded:</span> {a.decision_reason}
                        {a.reviewer && (
                            <span className="text-gray-600">
                                {' '}
                                — {a.reviewer}, {dateTime(a.decided_at)}
                            </span>
                        )}
                    </p>
                )}

                {a.tenant && (
                    <p className="mt-3 text-base">
                        Became tenant record{' '}
                        <Link href={`/admin/tenants/${a.tenant.id}`} className="font-semibold underline">
                            {a.tenant.name}
                        </Link>
                        .
                    </p>
                )}

                {/* Actions */}
                <div className="mt-4 flex flex-wrap gap-2">
                    {a.status === 'submitted' && (
                        <button
                            type="button"
                            disabled={plain.processing}
                            onClick={() => plain.post(`/admin/applications/${a.id}/review`, { preserveScroll: true })}
                            className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base font-medium hover:bg-gray-50"
                        >
                            Start review
                        </button>
                    )}
                    {open && (
                        <>
                            <button
                                type="button"
                                disabled={plain.processing}
                                onClick={() => plain.post(`/admin/applications/${a.id}/approve`, { preserveScroll: true })}
                                className="inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700"
                            >
                                Approve
                            </button>
                            <button
                                type="button"
                                aria-expanded={panel === 'decline'}
                                aria-controls="decline-panel"
                                onClick={() => setPanel(panel === 'decline' ? null : 'decline')}
                                className="inline-flex min-h-touch items-center rounded-md border border-overdue-border bg-white px-4 text-base font-medium text-overdue-fg"
                            >
                                Decline
                            </button>
                            <button
                                type="button"
                                aria-expanded={panel === 'withdraw'}
                                aria-controls="withdraw-panel"
                                onClick={() => setPanel(panel === 'withdraw' ? null : 'withdraw')}
                                className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base font-medium"
                            >
                                Mark withdrawn
                            </button>
                        </>
                    )}
                    {a.status === 'approved' && !a.tenant && (
                        <Link
                            href={`/admin/tenants/create?application=${a.id}`}
                            className="inline-flex min-h-touch items-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700"
                        >
                            Create tenant record
                        </Link>
                    )}
                    <a
                        href={downloadUrl}
                        className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-4 text-base font-medium hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                    >
                        Download application (ZIP)
                    </a>
                    <a
                        href="#delete-application"
                        className="inline-flex min-h-touch items-center rounded-md border border-overdue-border bg-white px-4 text-base font-medium text-overdue-fg hover:bg-overdue-bg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                    >
                        Delete application…
                    </a>
                </div>
                <p className="mt-2 text-sm text-gray-600">
                    The download holds a PDF of every answer and all the uploaded documents. The Social Security number
                    shows as the last four digits only. Every download is recorded. The link works for five minutes —
                    reload the page for a fresh one.
                </p>

                {panel === 'decline' && (
                    <ReasonPanel
                        id="decline-panel"
                        action={`/admin/applications/${a.id}/decline`}
                        title="Why is this application being declined?"
                        help="Tie it to your written rental criteria. This is the record somebody reads if the decision is ever questioned. The applicant is not emailed — please tell them yourself."
                        submitLabel="Decline application"
                        tone="danger"
                        onClose={() => setPanel(null)}
                    />
                )}
                {panel === 'withdraw' && (
                    <ReasonPanel
                        id="withdraw-panel"
                        action={`/admin/applications/${a.id}/withdraw`}
                        title="Why is this application being withdrawn?"
                        help="For example: the applicant phoned to say they have found somewhere else."
                        submitLabel="Mark withdrawn"
                        onClose={() => setPanel(null)}
                    />
                )}
            </div>

            <div className="grid gap-6 lg:grid-cols-2">
                <Section
                    title="Personal information"
                    rows={[
                        ['Full legal name', a.name],
                        ['Date of birth', longDate(p.date_of_birth)],
                        ['Telephone', text(a.phone)],
                        ['Email', text(a.email)],
                        ['Current address', text(address)],
                        ['Other adults', text(p.adult_occupants)],
                        ['Children under 18', String(p.minor_count ?? 0)],
                        ['Pets', text(p.pets)],
                        [
                            'Social Security number',
                            <span key="ssn" className="flex flex-wrap items-center gap-3">
                                <span className="font-mono">{ssn ?? a.ssn_masked}</span>
                                {a.has_ssn && !ssn && (
                                    <button
                                        type="button"
                                        onClick={reveal}
                                        disabled={revealing}
                                        className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-3 text-sm font-medium hover:bg-gray-50"
                                    >
                                        {revealing ? 'Fetching…' : 'Reveal full number'}
                                    </button>
                                )}
                                {ssn && (
                                    <button
                                        type="button"
                                        onClick={() => setSsn(null)}
                                        className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-3 text-sm font-medium"
                                    >
                                        Hide
                                    </button>
                                )}
                                {ssnError && <span className="text-overdue-fg">{ssnError}</span>}
                                {!ssn && a.has_ssn && (
                                    <span className="w-full text-sm text-gray-600">
                                        Revealing is recorded in the audit log against your name.
                                    </span>
                                )}
                            </span>,
                        ],
                    ]}
                />

                <Section
                    title="Employment & income"
                    rows={[
                        ['Status', labels.employment[e.employment_status] ?? '—'],
                        ['Employer', text(e.employer)],
                        ['Job title', text(e.job_title)],
                        ['Working there since', longDate(e.employed_since)],
                        ['Employer telephone', text(e.employer_phone)],
                        ['Employment contact', text(e.employer_contact_name)],
                        ['Gross monthly income', money(e.monthly_income)],
                        ['Other income', text(e.other_income)],
                        ['Other income per month', money(e.other_income_amount)],
                    ]}
                />

                <Section
                    title="Rental history"
                    rows={[
                        ['Current home', labels.arrangement[r.current_arrangement] ?? '—'],
                        ['Current landlord', text(r.current_landlord_name)],
                        ['Landlord telephone', text(r.current_landlord_phone)],
                        ['Living there since', longDate(r.current_since)],
                        ['Monthly rent', money(r.current_rent)],
                        ['Reason for moving', text(r.reason_for_moving)],
                        ['Previous landlord', text(r.previous_landlord_name)],
                        ['Previous landlord telephone', text(r.previous_landlord_phone)],
                        ['Previous address', text(r.previous_address)],
                        ['Dates', `${longDate(r.previous_from)} – ${longDate(r.previous_to)}`],
                        ['Previous rent', money(r.previous_rent)],
                        ['Reason for leaving', text(r.previous_reason_for_leaving)],
                        ['Payment history', text(r.payment_history)],
                    ]}
                />

                <Section
                    title="Section 8"
                    rows={[
                        ['Voucher', labels.section8[s.section8_status] ?? '—'],
                        ['Housing authority', text(s.housing_authority)],
                        ['Caseworker', text([s.caseworker_name, s.caseworker_phone, s.caseworker_email].filter(Boolean).join(' · '))],
                        ['Voucher bedroom size', text(s.voucher_bedrooms)],
                        ['Voucher expires', longDate(s.voucher_expires)],
                        ['Tenant portion', money(s.tenant_portion)],
                    ]}
                />

                <section className="rounded-lg border border-gray-200 bg-white" aria-label="Documents">
                    <h2 className="border-b border-gray-200 px-4 py-3 text-lg font-semibold">Documents</h2>
                    {documents.length === 0 ? (
                        <p className="px-4 py-3 text-gray-700">No documents.</p>
                    ) : (
                        <ul className="divide-y divide-gray-100">
                            {documents.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                    <span>
                                        <span className="font-medium">{d.kind}</span>
                                        <span className="block text-sm text-gray-600">{d.name}</span>
                                    </span>
                                    <a
                                        href={d.url}
                                        className="inline-flex min-h-touch items-center rounded-md border border-gray-300 bg-white px-3 text-sm font-medium hover:bg-gray-50"
                                    >
                                        Download<span className="sr-only"> {d.kind}</span>
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="border-t border-gray-100 px-4 py-2 text-sm text-gray-600">
                        Links work for five minutes. Every download is recorded. Reload the page for fresh links.
                    </p>
                </section>

                <Section
                    title="Referral and signature"
                    rows={[
                        ['Heard about us', text(a.referral_source)],
                        ['Referred by', text(a.referral_name)],
                        ['Signed as', text(a.typed_signature)],
                        ['Signed from', text(a.signed_ip)],
                        [
                            'Certification',
                            a.certification_intact
                                ? `Version ${a.certification_version}, wording verified unchanged`
                                : `Version ${a.certification_version ?? '—'} — the stored wording does not match. Do not rely on this signature without checking.`,
                        ],
                    ]}
                />

                <AffiliatePanel applicationId={a.id} referral={referral} options={affiliateOptions} />
            </div>

            {/* Permanent deletion — the only way an application is removed. Offered
                at every status (client, 30 Nov): a test, a duplicate or a spam
                submission should not have to be declined first. */}
            <section
                id="delete-application"
                className="mt-8 scroll-mt-4 rounded-lg border border-overdue-border bg-white p-4"
                aria-label="Delete permanently"
            >
                <h2 className="text-lg font-semibold text-overdue-fg">Delete permanently</h2>
                <p className="mt-1 text-base text-gray-700">
                    Deletes this application, its Social Security number and every uploaded document. It cannot be
                    undone. Only the reference and your reason are kept in the audit log.
                    {a.tenant && ' The tenant record made from it is not affected.'}
                </p>
                <form
                    onSubmit={(ev) => {
                        ev.preventDefault();
                        remove.delete(`/admin/applications/${a.id}`);
                    }}
                    className="mt-3 grid gap-3 sm:max-w-md"
                >
                    <div>
                        <label htmlFor="del-reason" className="block text-base font-medium">
                            Reason
                        </label>
                        <input
                            id="del-reason"
                            value={remove.data.reason}
                            onChange={(ev) => remove.setData('reason', ev.target.value)}
                            maxLength={500}
                            className="mt-1 block min-h-touch w-full rounded-md border-gray-300 text-base"
                        />
                        {remove.errors.reason && <p className="mt-1 text-overdue-fg">{remove.errors.reason}</p>}
                    </div>
                    <div>
                        <label htmlFor="del-confirm" className="block text-base font-medium">
                            Type {a.reference} to confirm
                        </label>
                        <input
                            id="del-confirm"
                            value={remove.data.confirm_reference}
                            onChange={(ev) => remove.setData('confirm_reference', ev.target.value)}
                            autoComplete="off"
                            className="mt-1 block min-h-touch w-full rounded-md border-gray-300 text-base"
                        />
                        {remove.errors.confirm_reference && (
                            <p className="mt-1 text-overdue-fg">{remove.errors.confirm_reference}</p>
                        )}
                    </div>
                    <button
                        type="submit"
                        disabled={
                            remove.processing ||
                            remove.data.confirm_reference.trim().toUpperCase() !== a.reference ||
                            remove.data.reason.trim().length < 3
                        }
                        className="inline-flex min-h-touch items-center justify-center rounded-md bg-overdue-fg px-4 text-base font-semibold text-white disabled:opacity-50"
                    >
                        Delete permanently
                    </button>
                </form>
            </section>
        </AdminLayout>
    );
}
