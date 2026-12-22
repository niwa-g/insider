import { Link } from '@inertiajs/react';
import { PaginationLink, PaginationLinks } from '@/components/ui/data-table';
import { RowActions } from '@/components/ui/row-actions';
import { formatDate } from '@/lib/datetime';
import AppLayout from '../../../layouts/AppLayout';
import StatusBadge from '../../../components/StatusBadge';

type Props = { certificates: { data: Array<Record<string, unknown> & { id: string }>; links?: PaginationLink[] }; filters: Record<string, string>; can: { create: boolean } };

export default function SslCertificatesIndex({ certificates, can }: Props) {
    return (
        <AppLayout title="SSL Certificates">
            <div className="mb-4 flex justify-end">{can.create && <Link href="/ssl-certificates/create" className="rounded-lg bg-blue-600 px-3 py-2 text-sm text-white">New certificate</Link>}</div>
            <div className="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table className="min-w-full text-left text-sm">
                    <thead className="border-b bg-slate-50 dark:bg-slate-950"><tr><th className="px-4 py-3">Common name</th><th className="px-4 py-3">Expires</th><th className="px-4 py-3">Status</th><th className="px-4 py-3"></th></tr></thead>
                    <tbody>{certificates.data.map((c) => (<tr key={c.id} className="border-b dark:border-slate-800"><td className="px-4 py-3">{String(c.common_name)}</td><td className="px-4 py-3">{formatDate(c.expires_at ? String(c.expires_at) : null)}</td><td className="px-4 py-3">{c.status ? <StatusBadge status={String(c.status)} /> : '—'}</td><td className="px-4 py-3"><RowActions editHref={`/ssl-certificates/${c.id}/edit`} deleteHref={`/ssl-certificates/${c.id}`} /></td></tr>))}</tbody>
                </table>
            </div>
            <PaginationLinks links={certificates.links} />
        </AppLayout>
    );
}