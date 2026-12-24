import { Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';
import { formatMoney } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';

type Line = {
    description: string;
    amount: string;
    client_id: string;
    client_service_id: string;
    allocation: string;
    category: string;
};

type Service = {
    id: string;
    name: string;
    client_id: string;
    vendor_id: string | null;
    cost: string | number;
};

type Props = {
    bill: null;
    vendors: Array<{ id: string; name: string }>;
    clients: Array<{ id: string; company_name: string }>;
    clientServices: Service[];
    allocations: Record<string, string>;
    categories: Record<string, string>;
    currency: string;
};

const emptyLine = (): Line => ({
    description: '',
    amount: '',
    client_id: '',
    client_service_id: '',
    allocation: 'unallocated',
    category: 'vendor',
});

export default function VendorBillForm({ vendors, clients, clientServices, allocations, categories, currency }: Props) {
    const orgCurrency = usePage<{ organization?: { currency?: string } }>().props.organization?.currency ?? currency;
    const { data, setData, post, processing, errors } = useForm({
        vendor_id: '',
        description: '',
        currency: orgCurrency,
        issue_date: new Date().toISOString().slice(0, 10),
        due_date: new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10),
        notes: '',
        lines: [emptyLine()],
    });

    const total = data.lines.reduce((sum, line) => sum + Number(line.amount || 0), 0);

    function updateLine(index: number, patch: Partial<Line>) {
        setData('lines', data.lines.map((line, i) => (i === index ? { ...line, ...patch } : line)));
    }

    function onServiceChange(index: number, id: string) {
        const service = clientServices.find((s) => s.id === id);
        updateLine(index, {
            client_service_id: id,
            client_id: service?.client_id ?? '',
            allocation: id ? 'service' : 'unallocated',
            amount: service && !data.lines[index].amount ? String(service.cost) : data.lines[index].amount,
            description: service && !data.lines[index].description ? service.name : data.lines[index].description,
        });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/vendor-bills');
    }

    return (
        <AppLayout title="New vendor bill">
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4">
                <label className="block text-sm font-medium">
                    Vendor
                    <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.vendor_id} onChange={(e) => setData('vendor_id', e.target.value)} required>
                        <option value="">Select vendor</option>
                        {vendors.map((v) => (
                            <option key={v.id} value={v.id}>{v.name}</option>
                        ))}
                    </select>
                    {errors.vendor_id && <span className="mt-1 block text-sm text-red-600">{errors.vendor_id}</span>}
                </label>
                <label className="block text-sm font-medium">
                    Description
                    <input className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.description} onChange={(e) => setData('description', e.target.value)} placeholder="AWS monthly invoice" />
                </label>
                <div className="grid grid-cols-2 gap-4">
                    <label className="block text-sm font-medium">
                        Issue date
                        <input type="date" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} required />
                    </label>
                    <label className="block text-sm font-medium">
                        Due date
                        <input type="date" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.due_date} onChange={(e) => setData('due_date', e.target.value)} />
                    </label>
                </div>

                <div className="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div className="flex items-center justify-between">
                        <h2 className="text-sm font-semibold">Bill lines</h2>
                        <button type="button" onClick={() => setData('lines', [...data.lines, emptyLine()])} className="text-sm text-blue-600 hover:underline">
                            Add line
                        </button>
                    </div>
                    {data.lines.map((line, index) => (
                        <div key={index} className="space-y-2 rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-medium text-slate-500">Line {index + 1}</span>
                                {data.lines.length > 1 && (
                                    <button type="button" onClick={() => setData('lines', data.lines.filter((_, i) => i !== index))} className="text-xs text-red-600 hover:underline">
                                        Remove
                                    </button>
                                )}
                            </div>
                            <input className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" placeholder="Description" value={line.description} onChange={(e) => updateLine(index, { description: e.target.value })} required />
                            <div className="grid gap-2 sm:grid-cols-2">
                                <select className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={line.client_id} onChange={(e) => updateLine(index, { client_id: e.target.value, client_service_id: '' })}>
                                    <option value="">Client (optional)</option>
                                    {clients.map((c) => (
                                        <option key={c.id} value={c.id}>{c.company_name}</option>
                                    ))}
                                </select>
                                <select className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={line.client_service_id} onChange={(e) => onServiceChange(index, e.target.value)}>
                                    <option value="">Service (optional)</option>
                                    {clientServices.filter((s) => !line.client_id || s.client_id === line.client_id).map((s) => (
                                        <option key={s.id} value={s.id}>{s.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-2 sm:grid-cols-3">
                                <select className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={line.allocation} onChange={(e) => updateLine(index, { allocation: e.target.value })}>
                                    {Object.entries(allocations).map(([v, l]) => (
                                        <option key={v} value={v}>{l}</option>
                                    ))}
                                </select>
                                <select className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={line.category} onChange={(e) => updateLine(index, { category: e.target.value })}>
                                    {Object.entries(categories).map(([v, l]) => (
                                        <option key={v} value={v}>{l}</option>
                                    ))}
                                </select>
                                <input type="number" step="0.01" min="0.01" className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" placeholder="Amount" value={line.amount} onChange={(e) => updateLine(index, { amount: e.target.value })} required />
                            </div>
                        </div>
                    ))}
                    {errors.lines && <p className="text-sm text-red-600">{errors.lines}</p>}
                    <p className="text-right text-sm font-semibold">Total {formatMoney(total, orgCurrency)}</p>
                </div>

                <div className="flex gap-2">
                    <button type="submit" disabled={processing} className="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-50">Create</button>
                    <Link href="/vendor-bills" className="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</Link>
                </div>
            </form>
        </AppLayout>
    );
}
