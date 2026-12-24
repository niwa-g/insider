import { Link } from '@inertiajs/react';
import { formatMoney } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';

type Account = {
    id: string;
    name: string;
    type: string;
    currency: string;
    opening_balance: string;
    opening_on: string;
    balance: number;
    bank_name: string | null;
    account_number: string | null;
    owner?: { id: number; name: string } | null;
};

export default function MoneyAccountsIndex({ accounts, can }: { accounts: Account[]; can: { create: boolean; update: boolean } }) {
    return (
        <AppLayout title="Accounts">
            <div className="mb-4 flex items-center justify-between">
                <h1 className="text-xl font-semibold">Bank and cash accounts</h1>
                {can.create && (
                    <Link href="/money-accounts/create" className="rounded-lg bg-slate-900 px-3 py-2 text-sm text-white">
                        Add account
                    </Link>
                )}
            </div>
            <div className="grid gap-4 md:grid-cols-2">
                {accounts.length === 0 ? (
                    <p className="text-sm text-slate-500">Add the company bank with today’s opening balance. Later payments will keep the ledger in sync.</p>
                ) : (
                    accounts.map((account) => (
                        <Link key={account.id} href={`/money-accounts/${account.id}`} className="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                            <p className="text-xs uppercase tracking-wide text-slate-500">{account.type}</p>
                            <p className="text-lg font-semibold">{account.name}</p>
                            <p className="mt-2 text-2xl font-semibold tabular-nums">{formatMoney(account.balance, account.currency)}</p>
                            <p className="mt-1 text-xs text-slate-500">
                                Opening {formatMoney(account.opening_balance, account.currency)} on {account.opening_on}
                                {account.account_number ? ` · ${account.account_number}` : ''}
                            </p>
                        </Link>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
