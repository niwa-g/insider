import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';
import { formatDate } from '@/lib/datetime';
import { formatMoney } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';

type Account = { id: string; name: string; type: string };

type Props = {
    bill: {
        id: string;
        number: string;
        status: string;
        description: string;
        amount: string;
        currency?: string;
        amount_paid: number;
        amount_credited?: number;
        balance_due: number;
        issue_date: string;
        due_date: string | null;
        vendor?: { id: string; name: string; email: string | null };
        lines?: Array<{
            id: string;
            description: string;
            amount: string;
            allocation: string;
            client?: { company_name: string } | null;
            client_service?: { name: string } | null;
        }>;
        payments: Array<{
            id: string;
            amount: string;
            method: string;
            paid_on: string;
            reference: string | null;
            money_account_id?: string | null;
            account_name?: string | null;
        }>;
        cost_entries: Array<{
            id: string;
            description: string;
            amount: string;
            status: string;
            occurred_on: string | null;
        }>;
    };
    paymentMethods: Record<string, string>;
    moneyAccounts?: Account[];
    can: { update: boolean };
};

export default function VendorBillShow({ bill, paymentMethods, moneyAccounts = [], can }: Props) {
    const currency = bill.currency || usePage<{ organization?: { currency?: string } }>().props.organization?.currency || 'LKR';
    const money = (amount: number | string) => formatMoney(amount, currency);
    const canPay = can.update && (bill.status === 'open' || bill.status === 'partial') && bill.balance_due > 0;
    const { data, setData, post, processing, errors, reset } = useForm({
        amount: bill.balance_due > 0 ? String(bill.balance_due) : '',
        method: 'bank_transfer',
        paid_on: new Date().toISOString().slice(0, 10),
        reference: '',
        notes: '',
        money_account_id: moneyAccounts[0]?.id ?? '',
    });

    function submitPayment(e: FormEvent) {
        e.preventDefault();
        post(`/vendor-bills/${bill.id}/payments`, {
            onSuccess: () => reset('reference', 'notes'),
        });
    }

    return (
        <AppLayout title={`Bill ${bill.number}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h1 className="text-xl font-semibold">{bill.number}</h1>
                    <p className="text-sm text-slate-600">{bill.vendor?.name}</p>
                    <p className="mt-1 text-sm capitalize">Status: {bill.status}</p>
                    <p className="mt-1 text-sm text-slate-600">{bill.description}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {canPay && moneyAccounts.length === 0 && (
                        <button type="button" onClick={() => router.post(`/vendor-bills/${bill.id}/pay`)} className="rounded-lg bg-green-600 px-3 py-2 text-sm text-white">
                            Pay in full
                        </button>
                    )}
                    <Link href="/vendor-bills" className="rounded-lg border border-slate-300 px-3 py-2 text-sm">Back</Link>
                </div>
            </div>

            <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                    <p className="text-xs text-slate-500">Amount</p>
                    <p className="font-medium tabular-nums">{money(bill.amount)}</p>
                </div>
                <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                    <p className="text-xs text-slate-500">Paid</p>
                    <p className="font-medium tabular-nums">{money(bill.amount_paid)}</p>
                </div>
                <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                    <p className="text-xs text-slate-500">Balance due</p>
                    <p className="font-medium tabular-nums">{money(bill.balance_due)}</p>
                </div>
                <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                    <p className="text-xs text-slate-500">Due date</p>
                    <p className="font-medium">{formatDate(bill.due_date)}</p>
                </div>
            </div>

            {bill.lines && bill.lines.length > 0 && (
                <div className="mb-6 overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
                    <table className="min-w-full text-sm">
                        <thead className="bg-slate-50 dark:bg-slate-900">
                            <tr>
                                <th className="px-4 py-2 text-left">Line</th>
                                <th className="px-4 py-2 text-left">Allocation</th>
                                <th className="px-4 py-2 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {bill.lines.map((line) => (
                                <tr key={line.id} className="border-t border-slate-200 dark:border-slate-800">
                                    <td className="px-4 py-2">
                                        {line.description}
                                        {(line.client || line.client_service) && (
                                            <p className="text-xs text-slate-500">{[line.client?.company_name, line.client_service?.name].filter(Boolean).join(' · ')}</p>
                                        )}
                                    </td>
                                    <td className="px-4 py-2 capitalize">{line.allocation.replace('_', ' ')}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(line.amount)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-2">
                {canPay && (
                    <form onSubmit={submitPayment} className="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                        <h2 className="text-sm font-semibold">Record vendor payment</h2>
                        {(errors as Record<string, string>).payment && (
                            <p className="text-sm text-red-600">{(errors as Record<string, string>).payment}</p>
                        )}
                        <div className="grid grid-cols-2 gap-3">
                            <label className="block text-xs font-medium text-slate-500">
                                Amount
                                <input type="number" step="0.01" min="0.01" max={bill.balance_due} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.amount} onChange={(e) => setData('amount', e.target.value)} required />
                            </label>
                            <label className="block text-xs font-medium text-slate-500">
                                Method
                                <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.method} onChange={(e) => setData('method', e.target.value)}>
                                    {Object.entries(paymentMethods).map(([v, l]) => (
                                        <option key={v} value={v}>{l}</option>
                                    ))}
                                </select>
                            </label>
                        </div>
                        {moneyAccounts.length > 0 && (
                            <label className="block text-xs font-medium text-slate-500">
                                Paid from
                                <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.money_account_id} onChange={(e) => setData('money_account_id', e.target.value)} required>
                                    {moneyAccounts.map((account) => (
                                        <option key={account.id} value={account.id}>{account.name}</option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <label className="block text-xs font-medium text-slate-500">
                            Paid on
                            <input type="date" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.paid_on} onChange={(e) => setData('paid_on', e.target.value)} required />
                        </label>
                        <button type="submit" disabled={processing} className="rounded-lg bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50">
                            {processing ? 'Saving…' : 'Save payment'}
                        </button>
                    </form>
                )}

                <div className="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <h2 className="mb-3 text-sm font-semibold">Payment history</h2>
                    {bill.payments.length === 0 ? (
                        <p className="text-sm text-slate-500">No payments yet.</p>
                    ) : (
                        <ul className="space-y-2 text-sm">
                            {bill.payments.map((p) => (
                                <li key={p.id} className="space-y-2 border-b border-slate-100 pb-2 dark:border-slate-800">
                                    <div className="flex justify-between">
                                        <span className="capitalize text-slate-500">{p.method.replace('_', ' ')} · {formatDate(p.paid_on)}{p.account_name ? ` · ${p.account_name}` : ''}</span>
                                        <span className="tabular-nums font-medium">{money(p.amount)}</span>
                                    </div>
                                    {can.update && !p.money_account_id && moneyAccounts.length > 0 && (
                                        <form
                                            className="flex flex-wrap gap-2"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                const accountId = (e.currentTarget.elements.namedItem('money_account_id') as HTMLSelectElement).value;
                                                router.post(`/vendor-bills/${bill.id}/payments/${p.id}/account`, { money_account_id: accountId });
                                            }}
                                        >
                                            <select name="money_account_id" className="rounded-lg border border-slate-300 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-950" defaultValue={moneyAccounts[0]?.id} required>
                                                {moneyAccounts.map((account) => (
                                                    <option key={account.id} value={account.id}>{account.name}</option>
                                                ))}
                                            </select>
                                            <button type="submit" className="rounded-lg border border-slate-300 px-2 py-1 text-xs">Attach account</button>
                                        </form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {bill.cost_entries.length > 0 && (
                        <div className="mt-4 border-t border-slate-200 pt-3 dark:border-slate-700">
                            <p className="mb-1 text-xs font-medium text-slate-500">Linked cost entries</p>
                            {bill.cost_entries.map((entry) => (
                                <p key={entry.id} className="text-sm">
                                    {entry.description} · {money(entry.amount)}
                                    <span className="ml-1 capitalize text-slate-500">({entry.status})</span>
                                </p>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
