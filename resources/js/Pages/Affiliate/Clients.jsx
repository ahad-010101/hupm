import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AffiliateLayout from '@/Layouts/AffiliateLayout';
import FormField from '@/Components/FormField';
import StatusBadge from '@/Components/StatusBadge';
import EmptyState from '@/Components/EmptyState';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { STAGES } from './stages';

/**
 * An affiliate's clients.  [WP-61, D-37]
 *
 * Add the people you refer, so their application is matched to you by email,
 * and follow each one's stage. A client who has applied is read-only.
 */

function formatDate(iso) {
    return iso
        ? new Intl.DateTimeFormat('en-US', {
              timeZone: 'America/New_York',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          }).format(new Date(iso))
        : '';
}

function ClientForm({ client = null, onDone }) {
    const form = useForm({
        name: client?.name ?? '',
        email: client?.email ?? '',
        phone: client?.phone ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => (client ? onDone() : form.reset()) };
        client ? form.patch(`/affiliate/clients/${client.id}`, options) : form.post('/affiliate/clients', options);
    };

    return (
        <form onSubmit={submit} noValidate>
            <FormField
                label="Name"
                value={form.data.name}
                onChange={(e) => form.setData('name', e.target.value)}
                error={form.errors.name}
                maxLength={150}
                autoComplete="off"
                required
            />
            <div className="grid gap-x-4 sm:grid-cols-2">
                <FormField
                    label="Email"
                    type="email"
                    hint="The address they will apply with, so we can match their application to you."
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    error={form.errors.email}
                    maxLength={190}
                    autoComplete="off"
                />
                <FormField
                    label="Telephone"
                    type="tel"
                    value={form.data.phone}
                    onChange={(e) => form.setData('phone', e.target.value)}
                    error={form.errors.phone}
                    maxLength={30}
                    autoComplete="off"
                />
            </div>
            <div className="flex flex-col-reverse gap-3 sm:flex-row">
                {client && (
                    <button
                        type="button"
                        onClick={onDone}
                        className="inline-flex min-h-touch items-center justify-center rounded-md border border-gray-300 px-4 text-base font-medium hover:bg-gray-50"
                    >
                        Cancel
                    </button>
                )}
                <button
                    type="submit"
                    disabled={form.processing}
                    className="inline-flex min-h-touch items-center justify-center rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-60"
                >
                    {form.processing ? 'Saving…' : client ? 'Save changes' : 'Add client'}
                </button>
            </div>
        </form>
    );
}

export default function Clients({ affiliate, clients }) {
    const { errors = {} } = usePage().props;
    const [editing, setEditing] = useState(null);
    const [removing, setRemoving] = useState(null);
    const [processing, setProcessing] = useState(false);

    return (
        <AffiliateLayout affiliate={affiliate} header="Clients">
            <Head title="Clients" />

            {errors.client && (
                <div role="alert" className="mb-4 rounded-md border border-overdue-border bg-overdue-bg p-3 text-base text-overdue-fg">
                    {errors.client}
                </div>
            )}

            <section className="mb-5 rounded-lg border border-gray-200 bg-white p-4">
                <h2 className="mb-1 text-lg font-semibold text-gray-900">Add a client</h2>
                <p className="mb-3 text-base text-gray-700">
                    Somebody you have referred who has not applied yet. When they apply with the same email
                    address, their application is credited to you.
                </p>
                <ClientForm />
            </section>

            {clients.length === 0 ? (
                <EmptyState
                    title="No clients yet."
                    description="People who apply through your referral link appear here too."
                />
            ) : (
                <ul className="space-y-3" aria-label="Your clients">
                    {clients.map((client) => {
                        const stage = STAGES[client.stage] ?? STAGES.referred;
                        return (
                            <li key={client.id} className="rounded-lg border border-gray-200 bg-white p-4">
                                {editing === client.id ? (
                                    <ClientForm client={client} onDone={() => setEditing(null)} />
                                ) : (
                                    <>
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p className="text-base font-semibold text-gray-900">{client.name}</p>
                                                {(client.email || client.phone) && (
                                                    <p className="text-sm text-gray-600">
                                                        {[client.email, client.phone].filter(Boolean).join(' · ')}
                                                    </p>
                                                )}
                                            </div>
                                            <StatusBadge status={client.stage} label={stage.label} tone={stage.tone} />
                                        </div>
                                        <p className="mt-2 text-sm text-gray-700">{stage.help}</p>
                                        <p className="mt-1 text-sm text-gray-500">
                                            {client.source === 'link'
                                                ? 'Applied through your link'
                                                : client.source === 'admin'
                                                  ? 'Credited to you by the office'
                                                  : 'Added by you'}
                                            {client.added_on && ` on ${formatDate(client.added_on)}`}
                                        </p>
                                        {client.editable && (
                                            <div className="mt-3 flex gap-4">
                                                <button type="button" onClick={() => setEditing(client.id)} className="min-h-touch text-base underline">
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setRemoving(client)}
                                                    className="min-h-touch text-base text-overdue-fg underline"
                                                >
                                                    Remove
                                                </button>
                                            </div>
                                        )}
                                    </>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            <ConfirmDialog
                open={removing !== null}
                title={`Remove ${removing?.name}?`}
                confirmLabel="Remove"
                tone="danger"
                processing={processing}
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    setProcessing(true);
                    router.delete(`/affiliate/clients/${removing.id}`, {
                        preserveScroll: true,
                        onFinish: () => {
                            setProcessing(false);
                            setRemoving(null);
                        },
                    });
                }}
            >
                If they apply later, their application will not be credited to you unless they use your link.
            </ConfirmDialog>
        </AffiliateLayout>
    );
}
