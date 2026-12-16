import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import FormField from '@/Components/FormField';

/** Affiliate create/edit.  [WP-59, WP-63] */
export default function Form({ affiliate, defaultCommission = null }) {
    const editing = Boolean(affiliate);

    const { data, setData, post, patch, processing, errors } = useForm({
        name: affiliate?.name ?? '',
        company: affiliate?.company ?? '',
        email: affiliate?.email ?? '',
        phone: affiliate?.phone ?? '',
        notes: affiliate?.notes ?? '',
        // A new affiliate starts at the standard fee from Settings (D-38).
        commission_amount: affiliate ? (affiliate.commission_amount ?? '') : (defaultCommission ?? ''),
    });

    const submit = (e) => {
        e.preventDefault();
        editing ? patch(`/admin/affiliates/${affiliate.id}`) : post('/admin/affiliates');
    };

    return (
        <AdminLayout header={editing ? `Edit ${affiliate.name}` : 'Add affiliate'}>
            <Head title={editing ? 'Edit affiliate' : 'Add affiliate'} />

            <form onSubmit={submit} noValidate className="max-w-2xl">
                <FormField
                    label="Name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    error={errors.name}
                    maxLength={150}
                    required
                />

                <FormField
                    label="Company"
                    value={data.company}
                    onChange={(e) => setData('company', e.target.value)}
                    error={errors.company}
                    maxLength={150}
                />

                <div className="grid gap-x-4 sm:grid-cols-2">
                    <FormField
                        label="Email"
                        type="email"
                        hint="Needed to invite them to sign in."
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        error={errors.email}
                        maxLength={255}
                    />
                    <FormField
                        label="Phone"
                        value={data.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                        error={errors.phone}
                        maxLength={30}
                    />
                </div>

                <FormField label="Notes" error={errors.notes} hint="Only the office sees these.">
                    <textarea
                        rows={4}
                        maxLength={2000}
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        className="block w-full rounded-md border-gray-300 text-base shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                </FormField>

                {/* [WP-60] A pending sign-up gets its commission when it is approved. */}
                {affiliate?.status !== 'pending' && (
                    <FormField
                        label="Commission per referral ($)"
                        inputMode="decimal"
                        hint={
                            'A fixed amount for each renter they refer who signs a lease' +
                            (defaultCommission ? '; the standard fee is $' + defaultCommission : '') +
                            '. A change applies to commissions earned from now on.'
                        }
                        value={data.commission_amount}
                        onChange={(e) => setData('commission_amount', e.target.value)}
                        error={errors.commission_amount}
                        maxLength={9}
                        required
                    />
                )}

                <div className="mt-2 flex flex-col-reverse gap-3 sm:flex-row">
                    <Link
                        href={editing ? `/admin/affiliates/${affiliate.id}` : '/admin/affiliates'}
                        className="inline-flex min-h-touch items-center justify-center rounded-md border border-gray-300 px-4 text-base font-medium hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                    >
                        Cancel
                    </Link>
                    <button
                        type="submit"
                        disabled={processing}
                        className="min-h-touch rounded-md bg-brand-600 px-4 py-2 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-60"
                    >
                        {processing ? 'Saving…' : editing ? 'Save changes' : 'Add affiliate'}
                    </button>
                </div>
            </form>
        </AdminLayout>
    );
}
