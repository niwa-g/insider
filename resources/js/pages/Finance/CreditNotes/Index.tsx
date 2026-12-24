import { Link } from '@inertiajs/react';
import { PaginationLink, PaginationLinks } from '@/components/ui/data-table';
import { formatDate } from '@/lib/datetime';
import { formatMoney } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';

type Note = {
    id: string;
    number: string;
    kind: string;
    status: string;
    amount: string;
    currency: string;
    issue_date: string;
    reason: string;
    client?: { company_name: string } | null;
    vendor?: { name: string } | null;
};

export default function CreditNotesIndex({ notes, can }: { notes: { data: Note[]; links: PaginationLink[] }; can: { create: boolean } }) {
    return (
        <AppLayout title="Credit notes">
            <div className="mb-4 flex items-center justify-between">
                <h1 className="text-xl font-semibold">Credit notes</h1>
                {can.create && <Link href="/credit-notes/create" className="rounded-lg bg-slate-900 px-3 py-2 text-sm text-white">New credit note</Link>}
            </div>
            <div className="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
                <table className="min-w-full text-sm">
                    <thead className="bg-slate-50 dark:bg-slate-900">
                        <tr>
                            <th className="px-4 py-2 text-left">Number</th>
                            <th className="px-4 py-2 text-left">Party</th>
                            <th className="px-4 py-2 text-left">Date</th>
                            <th className="px-4 py-2 text-right">Amount</th>
                            <th className="px-4 py-2 text-left">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {notes.data.map((note) => (
                            <tr key={note.id} className="border-t border-slate-200 dark:border-slate-800">
                                <td className="px-4 py-2"><Link href={`/credit-notes/${note.id}`} className="text-blue-600 hover:underline">{note.number}</Link></td>
                                <td className="px-4 py-2">{note.client?.company_name || note.vendor?.name}</td>
                                <td className="px-4 py-2">{formatDate(note.issue_date)}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(note.amount, note.currency)}</td>
                                <td className="px-4 py-2 capitalize">{note.status}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <PaginationLinks links={notes.links} />
        </AppLayout>
    );
}
