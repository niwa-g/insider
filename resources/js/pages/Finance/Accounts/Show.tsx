import { Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { formatDate } from '@/lib/datetime';
import { formatMoney } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';

type Props = {
    account: {
        id: string;
        name: string;
        type: string;
        currency: string;
        balance: number;
        opening_balance: string;
        opening_on: string;
        bank_name: string | null;
        account_number: string | null;
    };
    ledger: Array<{
        id: string;
        occurred_on: string | null;
        description: string;
        in: number;
        out: number;
        balance: number;
    }>;
    can: { update: boolean };
};

export default function MoneyAccountShow({ account, ledger, can }: Props) {
    const adjust = useForm({
        direction: 'out',
        amount: '',
        occurred_on: new Date().toISOString().slice(0, 10),
        description: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        adjust.post(`/money-accounts/${account.id}/adjust`);
    }

    return (
        <AppLayout title={account.name}>
            <div className="mb-6 flex items-start justify-between gap-4">
                <div>
                    <h1 className="text-xl font-semibold">{account.name}</h1>
                    <p className="text-sm capitalize text-slate-600">{account.type}{account.account_number ? ` · ${account.account_number}` : ''}</p>
                    <p className="mt-2 text-3xl font-semibold tabular-nums">{formatMoney(account.balance, account.currency)}</p>
                </div>
                <div className="flex gap-2">
                    {can.update && <Link href={`/money-accounts/${account.id}/edit`} className="rounded-lg border border-slate-300 px-3 py-2 text-sm">Edit</Link>}
                    <Link href="/money-accounts" className="rounded-lg border border-slate-300 px-3 py-2 text-sm">Back</Link>
                </div>
            </div>

            <div className="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
                <table className="min-w-full text-sm">
                    <thead className="bg-slate-50 dark:bg-slate-900">
                        <tr>
                            <th className="px-4 py-2 text-left">Date</th>
                            <th className="px-4 py-2 text-left">Description</th>
                            <th className="px-4 py-2 text-right">In</th>
                            <th className="px-4 py-2 text-right">Out</th>
                            <th className="px-4 py-2 text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        {ledger.map((row) => (
                            <tr key={row.id} className="border-t border-slate-200 dark:border-slate-800">
                                <td className="px-4 py-2">{formatDate(row.occurred_on)}</td>
                                <td className="px-4 py-2">{row.description}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{row.in ? formatMoney(row.in, account.currency) : ''}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{row.out ? formatMoney(row.out, account.currency) : ''}</td>
                                <td className="px-4 py-2 text-right tabular-nums font-medium">{formatMoney(row.balance, account.currency)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {can.update && (
                <form onSubmit={submit} className="mt-6 max-w-xl space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <h2 className="text-sm font-semibold">Ledger adjustment</h2>
                    <div className="grid grid-cols-2 gap-3">
                        <select className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={adjust.data.direction} onChange={(e) => adjust.setData('direction', e.target.value)}>
                            <option value="in">Money in</option>
                            <option value="out">Money out</option>
                        </select>
                        <input type="number" step="0.01" min="0.01" className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={adjust.data.amount} onChange={(e) => adjust.setData('amount', e.target.value)} required />
                    </div>
                    <input type="date" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={adjust.data.occurred_on} onChange={(e) => adjust.setData('occurred_on', e.target.value)} required />
                    <input className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" placeholder="Bank charge, interest, correction" value={adjust.data.description} onChange={(e) => adjust.setData('description', e.target.value)} required />
                    <button type="submit" disabled={adjust.processing} className="rounded-lg bg-slate-900 px-3 py-2 text-sm text-white">Record</button>
                </form>
            )}
        </AppLayout>
    );
}
