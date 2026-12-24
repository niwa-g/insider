import { Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import AppLayout from '../../../layouts/AppLayout';

type Props = {
    kinds: Record<string, string>;
    invoices: Array<{ id: string; number: string; status: string; total: string; currency: string }>;
    vendorBills: Array<{ id: string; number: string; status: string; amount: string; currency: string }>;
    moneyAccounts: Array<{ id: string; name: string }>;
};

export default function CreditNoteForm({ kinds, invoices, vendorBills, moneyAccounts }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        kind: 'client',
        invoice_id: '',
        vendor_bill_id: '',
        amount: '',
        issue_date: new Date().toISOString().slice(0, 10),
        reason: '',
        notes: '',
        money_account_id: '',
    });

    const selectedInvoice = invoices.find((invoice) => invoice.id === data.invoice_id);
    const selectedBill = vendorBills.find((bill) => bill.id === data.vendor_bill_id);
    const needsAccount = (data.kind === 'client' && selectedInvoice?.status === 'paid') || (data.kind === 'vendor' && selectedBill?.status === 'paid');

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/credit-notes');
    }

    return (
        <AppLayout title="New credit note">
            <form onSubmit={submit} className="mx-auto max-w-xl space-y-4">
                {(errors as Record<string, string>).credit_note && <p className="text-sm text-red-600">{(errors as Record<string, string>).credit_note}</p>}
                <label className="block text-sm font-medium">
                    Type
                    <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.kind} onChange={(e) => setData({ ...data, kind: e.target.value, invoice_id: '', vendor_bill_id: '' })}>
                        {Object.entries(kinds).map(([v, l]) => (
                            <option key={v} value={v}>{l}</option>
                        ))}
                    </select>
                </label>
                {data.kind === 'client' ? (
                    <label className="block text-sm font-medium">
                        Invoice
                        <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.invoice_id} onChange={(e) => setData('invoice_id', e.target.value)} required>
                            <option value="">Select invoice</option>
                            {invoices.map((invoice) => (
                                <option key={invoice.id} value={invoice.id}>{invoice.number} · {invoice.status}</option>
                            ))}
                        </select>
                    </label>
                ) : (
                    <label className="block text-sm font-medium">
                        Vendor bill
                        <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.vendor_bill_id} onChange={(e) => setData('vendor_bill_id', e.target.value)} required>
                            <option value="">Select bill</option>
                            {vendorBills.map((bill) => (
                                <option key={bill.id} value={bill.id}>{bill.number} · {bill.status}</option>
                            ))}
                        </select>
                    </label>
                )}
                <label className="block text-sm font-medium">
                    Amount
                    <input type="number" step="0.01" min="0.01" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.amount} onChange={(e) => setData('amount', e.target.value)} required />
                </label>
                <label className="block text-sm font-medium">
                    Issue date
                    <input type="date" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} required />
                </label>
                <label className="block text-sm font-medium">
                    Reason
                    <input className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.reason} onChange={(e) => setData('reason', e.target.value)} required />
                </label>
                {needsAccount && (
                    <label className="block text-sm font-medium">
                        Refund account
                        <select className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" value={data.money_account_id} onChange={(e) => setData('money_account_id', e.target.value)} required>
                            <option value="">Select account</option>
                            {moneyAccounts.map((account) => (
                                <option key={account.id} value={account.id}>{account.name}</option>
                            ))}
                        </select>
                    </label>
                )}
                <div className="flex gap-2">
                    <button type="submit" disabled={processing} className="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-50">Issue</button>
                    <Link href="/credit-notes" className="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</Link>
                </div>
            </form>
        </AppLayout>
    );
}
