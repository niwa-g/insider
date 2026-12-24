import { Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import AppLayout from '../../../layouts/AppLayout';

type Props = {
    account: Record<string, unknown> | null;
    types: Record<string, string>;
    users: Array<{ id: number; name: string }>;
    defaults: {
        currency: string;
        bank_name?: string | null;
        account_name?: string | null;
        account_number?: string | null;
        branch?: string | null;
        opening_on: string;
    };
};

export default function MoneyAccountForm({ account, types, users, defaults }: Props) {
    const isEdit = Boolean(account?.id);
    const { data, setData, post, put, processing, errors } = useForm({
        name: (account?.name as string) ?? (defaults.bank_name ? `${defaults.bank_name} current` : ''),
        type: (account?.type as string) ?? 'bank',
        currency: (account?.currency as string) ?? defaults.currency,
        owner_user_id: (account?.owner_user_id as string | number | null) ?? '',
        bank_name: (account?.bank_name as string) ?? defaults.bank_name ?? '',
        account_name: (account?.account_name as string) ?? defaults.account_name ?? '',
        account_number: (account?.account_number as string) ?? defaults.account_number ?? '',
        branch: (account?.branch as string) ?? defaults.branch ?? '',
        opening_balance: (account?.opening_balance as string | number) ?? '0',
        opening_on: (account?.opening_on as string) ?? defaults.opening_on,
        notes: (account?.notes as string) ?? '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        if (isEdit) {
            put(`/money-accounts/${account?.id}`);
        } else {
            post('/money-accounts');
        }
    }

    return (
        <AppLayout title={isEdit ? 'Edit account' : 'New account'}>
            <form onSubmit={submit} className="mx-auto max-w-xl space-y-4">
                <label className="block text-sm font-medium">
                    Name
                    <input className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                    {errors.name && <span className="mt-1 block text-sm text-red-600">{errors.name}</span>}
                </label>
                <div className="grid grid-cols-2 gap-4">
                    <label className="block text-sm font-medium">
                        Type
                        <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.type} onChange={(e) => setData('type', e.target.value)}>
                            {Object.entries(types).map(([v, l]) => (
                                <option key={v} value={v}>{l}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium">
                        Currency
                        <input className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.currency} onChange={(e) => setData('currency', e.target.value.toUpperCase())} required />
                    </label>
                </div>
                {data.type === 'personal' && (
                    <label className="block text-sm font-medium">
                        Owner
                        <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.owner_user_id} onChange={(e) => setData('owner_user_id', e.target.value)}>
                            <option value="">Select person</option>
                            {users.map((user) => (
                                <option key={user.id} value={user.id}>{user.name}</option>
                            ))}
                        </select>
                    </label>
                )}
                <div className="grid grid-cols-2 gap-4">
                    <label className="block text-sm font-medium">
                        Opening balance
                        <input type="number" step="0.01" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.opening_balance} onChange={(e) => setData('opening_balance', e.target.value)} required={!isEdit} disabled={isEdit} />
                    </label>
                    <label className="block text-sm font-medium">
                        Opening date
                        <input type="date" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={String(data.opening_on).slice(0, 10)} onChange={(e) => setData('opening_on', e.target.value)} required={!isEdit} disabled={isEdit} />
                    </label>
                </div>
                {isEdit && <p className="text-xs text-slate-500">Opening balance and date stay fixed after the account is created.</p>}
                <label className="block text-sm font-medium">
                    Bank
                    <input className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.bank_name} onChange={(e) => setData('bank_name', e.target.value)} />
                </label>
                <label className="block text-sm font-medium">
                    Account number
                    <input className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.account_number} onChange={(e) => setData('account_number', e.target.value)} />
                </label>
                <div className="flex gap-2">
                    <button type="submit" disabled={processing} className="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-50">Save</button>
                    <Link href="/money-accounts" className="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</Link>
                </div>
            </form>
        </AppLayout>
    );
}
