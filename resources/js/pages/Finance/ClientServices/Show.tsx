import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { formatDate, toDateInput } from '@/lib/datetime';
import { convertToBase, ENTRY_CURRENCIES, formatMoney, formatServicePrice } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';
import StatusBadge from '../../../components/StatusBadge';

type HistoryRow = {
    id: string;
    event: string;
    occurred_on: string | null;
    period_start: string | null;
    period_end: string | null;
    currency: string | null;
    cost: string;
    selling_price: string;
    selling_price_base: string;
    notes: string | null;
    changed_by: string | null;
};

type Props = {
    service: {
        id: string;
        name: string;
        status: string;
        billing_cycle: string | null;
        start_date: string | null;
        end_date: string | null;
        renewal_date: string | null;
        currency: string | null;
        cost: string;
        selling_price: string;
        selling_price_base: string;
        client?: { id: string; company_name: string } | null;
        service_type?: { id: string; name: string; code: string } | null;
        vendor?: { id: string; name: string } | null;
    };
    history: HistoryRow[];
    can: { update: boolean };
};

const eventLabels: Record<string, string> = {
    assigned: 'Service started',
    price_changed: 'Fee changed',
    renewed: 'Renewed',
    invoiced: 'Invoiced',
};

const emptyHistory = {
    event: 'price_changed',
    occurred_on: new Date().toISOString().slice(0, 10),
    period_start: '',
    period_end: '',
    currency: 'LKR',
    cost: '0',
    selling_price: '0',
    notes: '',
};

export default function ClientServiceShow({ service, history, can }: Props) {
    const organization = usePage<{ organization?: { currency?: string; usd_lkr_rate?: number | null } }>().props.organization;
    const baseCurrency = organization?.currency ?? 'LKR';
    const usdLkrRate = organization?.usd_lkr_rate ?? null;
    const [editingId, setEditingId] = useState<string | null>(null);

    const { data, setData, post, put, processing, errors, reset } = useForm({
        ...emptyHistory,
        currency: service.currency || baseCurrency,
        cost: service.cost ?? '0',
        selling_price: service.selling_price ?? '0',
        period_start: toDateInput(service.start_date) || '',
    });

    const sellingBase = convertToBase(Number(data.selling_price || 0), data.currency, baseCurrency, usdLkrRate);

    function startCreate() {
        setEditingId(null);
        reset();
        setData({
            ...emptyHistory,
            currency: service.currency || baseCurrency,
            cost: String(service.cost ?? 0),
            selling_price: String(service.selling_price ?? 0),
            occurred_on: new Date().toISOString().slice(0, 10),
            period_start: toDateInput(service.start_date) || '',
        });
    }

    function startEdit(row: HistoryRow) {
        setEditingId(row.id);
        setData({
            event: row.event,
            occurred_on: toDateInput(row.occurred_on),
            period_start: toDateInput(row.period_start),
            period_end: toDateInput(row.period_end),
            currency: row.currency || service.currency || baseCurrency,
            cost: String(row.cost ?? 0),
            selling_price: String(row.selling_price ?? 0),
            notes: row.notes ?? '',
        });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        const options = {
            onSuccess: () => startCreate(),
        };
        if (editingId) {
            put(`/client-services/${service.id}/history/${editingId}`, options);
            return;
        }
        post(`/client-services/${service.id}/history`, options);
    }

    function remove(row: HistoryRow) {
        if (!confirm('Delete this history entry?')) {
            return;
        }
        router.delete(`/client-services/${service.id}/history/${row.id}`);
    }

    return (
        <AppLayout title={service.name}>
            <div className="mb-4 flex flex-wrap gap-2">
                <Link href="/client-services" className="text-sm text-slate-500">
                    ← Client services
                </Link>
                {can.update && (
                    <Link href={`/client-services/${service.id}/edit`} className="rounded-lg border px-3 py-1 text-sm">
                        Edit
                    </Link>
                )}
            </div>

            <div className="mb-6 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 className="text-xl font-semibold">{service.name}</h2>
                        <p className="mt-1 text-sm text-slate-500">
                            {[service.client?.company_name, service.service_type?.name, service.billing_cycle]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                    <StatusBadge status={service.status} />
                </div>
                <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt className="text-xs text-slate-500">Start date</dt>
                        <dd className="font-medium">{formatDate(service.start_date)}</dd>
                    </div>
                    <div>
                        <dt className="text-xs text-slate-500">Next renewal</dt>
                        <dd className="font-medium">{formatDate(service.renewal_date)}</dd>
                    </div>
                    <div>
                        <dt className="text-xs text-slate-500">Current fee</dt>
                        <dd className="font-medium">
                            {formatServicePrice(service.selling_price, service.currency, service.selling_price_base, baseCurrency)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-slate-500">Vendor</dt>
                        <dd className="font-medium">{service.vendor?.name ?? '—'}</dd>
                    </div>
                </dl>
            </div>

            {can.update && (
                <form onSubmit={submit} className="mb-6 space-y-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="font-semibold">{editingId ? 'Edit history' : 'Add history'}</h3>
                        {editingId && (
                            <button type="button" onClick={startCreate} className="text-sm text-slate-500 hover:underline">
                                Cancel edit
                            </button>
                        )}
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label className="block text-sm font-medium">
                            Event
                            <select
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.event}
                                onChange={(e) => setData('event', e.target.value)}
                            >
                                {Object.entries(eventLabels).map(([value, label]) => (
                                    <option key={value} value={value}>{label}</option>
                                ))}
                            </select>
                            {errors.event && <span className="text-sm text-red-600">{errors.event}</span>}
                        </label>
                        <label className="block text-sm font-medium">
                            Date
                            <input
                                type="date"
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.occurred_on}
                                onChange={(e) => setData('occurred_on', e.target.value)}
                                required
                            />
                            {errors.occurred_on && <span className="text-sm text-red-600">{errors.occurred_on}</span>}
                        </label>
                        <label className="block text-sm font-medium">
                            Period start
                            <input
                                type="date"
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.period_start}
                                onChange={(e) => setData('period_start', e.target.value)}
                            />
                            {errors.period_start && <span className="text-sm text-red-600">{errors.period_start}</span>}
                        </label>
                        <label className="block text-sm font-medium">
                            Period end
                            <input
                                type="date"
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.period_end}
                                onChange={(e) => setData('period_end', e.target.value)}
                            />
                            {errors.period_end && <span className="text-sm text-red-600">{errors.period_end}</span>}
                        </label>
                        <label className="block text-sm font-medium">
                            Currency
                            <select
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.currency}
                                onChange={(e) => setData('currency', e.target.value)}
                            >
                                {ENTRY_CURRENCIES.map((currency) => (
                                    <option key={currency} value={currency}>{currency}</option>
                                ))}
                            </select>
                            {errors.currency && <span className="text-sm text-red-600">{errors.currency}</span>}
                        </label>
                        <label className="block text-sm font-medium">
                            Fee
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.selling_price}
                                onChange={(e) => setData('selling_price', e.target.value)}
                                required
                            />
                            {data.currency !== baseCurrency && (
                                <span className="mt-1 block text-xs text-slate-500">
                                    {sellingBase === null ? 'Set the USD/LKR rate in company settings.' : formatMoney(sellingBase, baseCurrency)}
                                </span>
                            )}
                            {errors.selling_price && <span className="text-sm text-red-600">{errors.selling_price}</span>}
                        </label>
                        <label className="block text-sm font-medium">
                            Cost
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.cost}
                                onChange={(e) => setData('cost', e.target.value)}
                            />
                            {errors.cost && <span className="text-sm text-red-600">{errors.cost}</span>}
                        </label>
                        <label className="block text-sm font-medium sm:col-span-2 lg:col-span-1">
                            Notes
                            <input
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                            />
                            {errors.notes && <span className="text-sm text-red-600">{errors.notes}</span>}
                        </label>
                    </div>
                    <button type="submit" disabled={processing} className="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-50">
                        {editingId ? 'Save history' : 'Add history'}
                    </button>
                </form>
            )}

            <div className="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <div className="border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <h3 className="font-semibold">History</h3>
                    <p className="text-xs text-slate-500">
                        From service start {formatDate(service.start_date)} to today
                    </p>
                </div>
                <table className="min-w-full text-left text-sm">
                    <thead className="border-b border-slate-200 bg-slate-50 text-slate-500 dark:border-slate-800 dark:bg-slate-950">
                        <tr>
                            <th className="px-4 py-3 font-medium">Date</th>
                            <th className="px-4 py-3 font-medium">Event</th>
                            <th className="px-4 py-3 font-medium">Period</th>
                            <th className="px-4 py-3 font-medium">Fee</th>
                            <th className="px-4 py-3 font-medium">Notes</th>
                            <th className="px-4 py-3 font-medium">By</th>
                            {can.update && <th className="px-4 py-3 font-medium" />}
                        </tr>
                    </thead>
                    <tbody>
                        {history.length === 0 ? (
                            <tr>
                                <td colSpan={can.update ? 7 : 6} className="px-4 py-8 text-center text-slate-500">
                                    No history yet.
                                </td>
                            </tr>
                        ) : (
                            history.map((row) => (
                                <tr key={row.id} className="border-b border-slate-100 dark:border-slate-800">
                                    <td className="px-4 py-3 whitespace-nowrap">{formatDate(row.occurred_on)}</td>
                                    <td className="px-4 py-3">{eventLabels[row.event] ?? row.event}</td>
                                    <td className="px-4 py-3 text-slate-500">
                                        {row.period_start
                                            ? `${formatDate(row.period_start)} – ${row.period_end ? formatDate(row.period_end) : 'today'}`
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        {formatServicePrice(row.selling_price, row.currency, row.selling_price_base, baseCurrency)}
                                    </td>
                                    <td className="px-4 py-3 text-slate-500">{row.notes || '—'}</td>
                                    <td className="px-4 py-3">{row.changed_by ?? '—'}</td>
                                    {can.update && (
                                        <td className="px-4 py-3 text-right whitespace-nowrap">
                                            <button type="button" onClick={() => startEdit(row)} className="mr-3 text-blue-600 hover:underline">
                                                Edit
                                            </button>
                                            <button type="button" onClick={() => remove(row)} className="text-red-600 hover:underline">
                                                Delete
                                            </button>
                                        </td>
                                    )}
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </AppLayout>
    );
}
