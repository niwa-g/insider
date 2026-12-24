import { useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { PaginationLink, PaginationLinks } from '@/components/ui/data-table';
import { formatDate } from '@/lib/datetime';
import { formatMoney } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';

type Payable = {
    id: string;
    amount: string;
    currency: string;
    status: string;
    incurred_on: string;
    description: string;
    user?: { name: string };
    vendor_bill?: { number: string } | null;
};

export default function ReimbursementsIndex({
    payables,
    companyAccounts,
    openTotal,
    can,
}: {
    payables: { data: Payable[]; links: PaginationLink[] };
    companyAccounts: Array<{ id: string; name: string }>;
    openTotal: number;
    can: { settle: boolean };
}) {
    const currency = usePage<{ organization?: { currency?: string } }>().props.organization?.currency ?? 'LKR';
    const [settlingId, setSettlingId] = useState<string | null>(null);
    const settle = useForm({
        money_account_id: companyAccounts[0]?.id ?? '',
        settled_on: new Date().toISOString().slice(0, 10),
    });

    function submit(e: FormEvent, id: string) {
        e.preventDefault();
        settle.post(`/reimbursements/${id}/settle`, { onSuccess: () => setSettlingId(null) });
    }

    return (
        <AppLayout title="Reimbursements">
            <div className="mb-4 flex items-center justify-between">
                <div>
                    <h1 className="text-xl font-semibold">Reimbursements</h1>
                    <p className="text-sm text-slate-500">Open {formatMoney(openTotal, currency)}</p>
                </div>
            </div>
            <div className="space-y-3">
                {payables.data.map((payable) => (
                    <div key={payable.id} className="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <p className="font-medium">{payable.description}</p>
                                <p className="text-sm text-slate-500">{payable.user?.name} · {formatDate(payable.incurred_on)} · {payable.status}</p>
                            </div>
                            <p className="font-semibold tabular-nums">{formatMoney(payable.amount, payable.currency)}</p>
                        </div>
                        {can.settle && payable.status === 'open' && (
                            settlingId === payable.id ? (
                                <form onSubmit={(e) => submit(e, payable.id)} className="mt-3 grid gap-2 sm:grid-cols-3">
                                    <select className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={settle.data.money_account_id} onChange={(e) => settle.setData('money_account_id', e.target.value)} required>
                                        {companyAccounts.map((account) => (
                                            <option key={account.id} value={account.id}>{account.name}</option>
                                        ))}
                                    </select>
                                    <input type="date" className="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={settle.data.settled_on} onChange={(e) => settle.setData('settled_on', e.target.value)} required />
                                    <button type="submit" className="rounded-lg bg-slate-900 px-3 py-2 text-sm text-white">Settle</button>
                                </form>
                            ) : (
                                <button type="button" onClick={() => setSettlingId(payable.id)} className="mt-3 text-sm text-blue-600 hover:underline">Settle from company account</button>
                            )
                        )}
                    </div>
                ))}
            </div>
            <PaginationLinks links={payables.links} />
        </AppLayout>
    );
}
