import { Head, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import Alert from '@/Components/Alert';

/**
 * System settings.  [API-ADM-40, D-39]
 *
 * One control and one Save per setting, nothing else. Saving a decision that
 * still needs an answer also records it as answered (D-39), so the go-live
 * check keeps working without a separate "agreed with the client" step. The
 * decision references and confirmation history stay in the database and the
 * audit log rather than on the screen.
 *
 * Warnings stay next to the control: "do not switch this on before the privacy
 * notice is published" is only useful at the moment somebody reaches for it.
 */

const inputClass = 'min-h-touch w-full rounded-md border-gray-300 text-base sm:w-96';

function Field({ setting }) {
    const form = useForm({ key: setting.key, value: setting.value });
    const dirty = form.data.value !== setting.value;
    const canSave = (dirty || setting.needs_answer) && !form.processing;

    const save = (event) => {
        event.preventDefault();
        form.patch('/admin/settings', { preserveScroll: true });
    };

    const control = () => {
        if (setting.input === 'bool') {
            return (
                <label className="inline-flex min-h-touch cursor-pointer items-center gap-2 text-base text-gray-900">
                    <input
                        type="checkbox"
                        checked={form.data.value === 'true'}
                        onChange={(e) => form.setData('value', e.target.checked ? 'true' : 'false')}
                        className="h-5 w-5 rounded border-gray-300 text-brand-600 focus:ring-brand-600"
                    />
                    {setting.label}
                </label>
            );
        }

        if (setting.input === 'select') {
            return (
                <select
                    aria-label={setting.label}
                    value={form.data.value}
                    onChange={(e) => form.setData('value', e.target.value)}
                    className={inputClass}
                >
                    {Object.entries(setting.options ?? {}).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            );
        }

        if (setting.input === 'textarea') {
            return (
                <textarea
                    aria-label={setting.label}
                    value={form.data.value}
                    onChange={(e) => form.setData('value', e.target.value)}
                    rows={8}
                    maxLength={setting.max ?? 5000}
                    className="w-full rounded-md border-gray-300 text-base"
                />
            );
        }

        return (
            <input
                aria-label={setting.label}
                type={setting.input === 'number' ? 'number' : 'text'}
                value={form.data.value}
                min={setting.min ?? undefined}
                max={setting.max ?? undefined}
                // Without this the browser applies step="1" and rejects 2.9 on
                // a percentage, with no message anybody can see.
                step={setting.step ?? undefined}
                onChange={(e) => form.setData('value', e.target.value)}
                className={inputClass}
            />
        );
    };

    return (
        <form onSubmit={save} className="border-t border-gray-200 p-4 first:border-t-0">
            {setting.input !== 'bool' && (
                <p className="text-base font-semibold text-gray-900">{setting.label}</p>
            )}
            <p className="mt-0.5 max-w-prose text-sm text-gray-600">{setting.help}</p>

            {setting.warning && (
                <Alert tone="warning" className="mt-3">
                    {setting.warning}
                </Alert>
            )}

            <div className="mt-3 flex flex-wrap items-center gap-2">
                {control()}

                <button
                    type="submit"
                    disabled={!canSave}
                    className="min-h-touch rounded-md bg-brand-600 px-4 text-base font-semibold text-white hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-40"
                >
                    {form.processing ? 'Saving…' : 'Save'}
                </button>

                {dirty && (
                    <button
                        type="button"
                        onClick={() => form.setData('value', setting.value)}
                        className="min-h-touch rounded-md border border-gray-300 px-3 text-base font-medium hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                    >
                        Cancel
                    </button>
                )}
            </div>

            {form.errors.value && <p className="mt-2 text-base text-overdue-fg">{form.errors.value}</p>}
        </form>
    );
}

export default function Index({ settings = [], groups = [], unconfirmed = [] }) {
    const { flash } = usePage().props;

    return (
        <AdminLayout header="Settings">
            <Head title="Settings" />

            {flash?.status && (
                <Alert tone="success" className="mb-4">
                    {flash.status}
                </Alert>
            )}

            {unconfirmed.length > 0 && (
                <Alert tone="warning" className="mb-5">
                    {unconfirmed.length} setting{unconfirmed.length === 1 ? '' : 's'} still need
                    {unconfirmed.length === 1 ? 's' : ''} a decision. Check the value and press Save, even if you keep
                    it as it is.
                </Alert>
            )}

            <div className="space-y-6">
                {groups.map((group) => (
                    <section key={group} className="rounded-lg border border-gray-200 bg-white">
                        <h2 className="border-b border-gray-200 px-4 py-3 text-base font-semibold text-gray-900">
                            {group}
                        </h2>

                        <div>
                            {settings
                                .filter((s) => s.group === group)
                                .map((setting) => (
                                    <Field key={setting.key} setting={setting} />
                                ))}
                        </div>
                    </section>
                ))}
            </div>
        </AdminLayout>
    );
}
