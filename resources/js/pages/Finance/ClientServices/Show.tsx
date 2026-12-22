import { Link, usePage } from '@inertiajs/react';
import { formatDate } from '@/lib/datetime';
import { formatServicePrice } from '@/lib/money';
import AppLayout from '../../../layouts/AppLayout';
import StatusBadge from '../../../components/StatusBadge';

type HistoryRow = {
    id: string;
    event: string;
    occurred_on: string | null;
    period_start: string | null;
    period_end: string | null;
    currency: string | null;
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
};

export default function ClientServiceShow({ service, history, can }: Props) {
    const baseCurrency = usePage<{ organization?: { currency?: string } }>().props.organization?.currency ?? 'LKR';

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
                            <th className="px-4 py-3 font-medium">By</th>
                        </tr>
                    </thead>
                    <tbody>
                        {history.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="px-4 py-8 text-center text-slate-500">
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
                                    <td className="px-4 py-3">{row.changed_by ?? '—'}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </AppLayout>
    );
}
