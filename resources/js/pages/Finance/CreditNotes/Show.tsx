import { Link } from '@inertiajs/react';
import { formatDate } from '@/lib/datetime';
import { formatMoney } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';

type Props = {
    note: {
        id: string;
        number: string;
        kind: string;
        status: string;
        amount: string;
        currency: string;
        issue_date: string;
        reason: string;
        notes: string | null;
        client?: { company_name: string } | null;
        vendor?: { name: string } | null;
        invoice?: { id: string; number: string } | null;
        vendor_bill?: { id: string; number: string } | null;
        money_account?: { name: string } | null;
    };
};

export default function CreditNoteShow({ note }: Props) {
    return (
        <AppLayout title={note.number}>
            <div className="mb-6 flex items-start justify-between">
                <div>
                    <h1 className="text-xl font-semibold">{note.number}</h1>
                    <p className="text-sm capitalize text-slate-600">{note.kind} · {note.status}</p>
                </div>
                <Link href="/credit-notes" className="rounded-lg border border-slate-300 px-3 py-2 text-sm">Back</Link>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                    <p className="text-xs text-slate-500">Amount</p>
                    <p className="font-medium">{formatMoney(note.amount, note.currency)}</p>
                </div>
                <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                    <p className="text-xs text-slate-500">Issue date</p>
                    <p className="font-medium">{formatDate(note.issue_date)}</p>
                </div>
            </div>
            <div className="mt-4 rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-800">
                <p>{note.client?.company_name || note.vendor?.name}</p>
                {note.invoice && <p>Invoice {note.invoice.number}</p>}
                {note.vendor_bill && <p>Bill {note.vendor_bill.number}</p>}
                {note.money_account && <p>Account {note.money_account.name}</p>}
                <p className="mt-2">{note.reason}</p>
            </div>
        </AppLayout>
    );
}
