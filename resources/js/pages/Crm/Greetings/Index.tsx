import { Link, router } from '@inertiajs/react';
import { MailOpen, Plus, Send, Users } from 'lucide-react';
import { FormEvent, useState } from 'react';
import StatusBadge from '@/components/StatusBadge';
import { Button } from '@/components/ui/button';
import { DataTable, PaginationLinks } from '@/components/ui/data-table';
import { Input } from '@/components/ui/input';
import { EmptyState, KpiCard, PageHeader } from '@/components/ui/page';
import { formatDate } from '@/lib/datetime';
import AppLayout from '@/layouts/AppLayout';

type GreetingRow = {
    id: string;
    headline: string;
    year: number;
    status: string;
    expires_at: string | null;
    first_opened_at: string | null;
    open_count: number;
    client?: { id: string; company_name: string } | null;
    contact?: { id: string; name: string } | null;
};

type Props = {
    greetings: {
        data: GreetingRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    summary: {
        clients: number;
        greetings: number;
        published: number;
        opened: number;
        waiting: number;
        opens: number;
    };
    filters: { search: string; status: string };
    statuses: Record<string, string>;
    can: { create: boolean };
};

export default function GreetingsIndex({ greetings, summary, filters, statuses, can }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');

    function applyFilters(e: FormEvent) {
        e.preventDefault();
        router.get('/greetings', { search, status }, { preserveState: true });
    }

    return (
        <AppLayout title="Greetings">
            <PageHeader
                title="Greetings"
                description="Create a New Year note, then send the link or QR to the client."
                breadcrumbs={[{ label: 'Workspace' }, { label: 'Greetings' }]}
                actions={
                    can.create ? (
                        <Button asChild>
                            <Link href="/greetings/create">
                                <Plus className="h-4 w-4" />
                                New greeting
                            </Link>
                        </Button>
                    ) : null
                }
            />

            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <KpiCard label="Clients" value={summary.clients} hint={`${summary.greetings} greetings`} icon={Users} />
                <KpiCard label="Published" value={summary.published} hint={`${summary.waiting} not opened`} icon={Send} />
                <KpiCard label="Opened" value={summary.opened} hint={`${summary.opens} total opens`} icon={MailOpen} />
                <KpiCard
                    label="Open rate"
                    value={summary.greetings ? `${Math.round((summary.opened / summary.greetings) * 100)}%` : '0%'}
                    hint={`${summary.opened} of ${summary.greetings} greetings`}
                />
            </div>

            <DataTable
                toolbar={
                    <form onSubmit={applyFilters} className="flex flex-wrap gap-2">
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search greetings…"
                            className="w-full sm:w-64"
                        />
                        <select
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                            className="h-9 rounded-lg border border-input bg-card px-3 text-sm"
                        >
                            <option value="">All statuses</option>
                            {Object.entries(statuses).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <Button type="submit" variant="secondary">
                            Filter
                        </Button>
                    </form>
                }
                columns={[
                    {
                        key: 'client',
                        header: 'Client',
                        cell: (row) => (
                            <div>
                                <Link href={`/greetings/${row.id}`} className="font-medium text-primary hover:underline">
                                    {row.client?.company_name ?? 'Client'}
                                </Link>
                                <div className="text-xs text-muted-foreground">{row.headline}</div>
                            </div>
                        ),
                    },
                    {
                        key: 'year',
                        header: 'Year',
                        hideOnMobile: true,
                        cell: (row) => row.year,
                    },
                    {
                        key: 'status',
                        header: 'Status',
                        cell: (row) => <StatusBadge status={row.status} />,
                    },
                    {
                        key: 'expires',
                        header: 'Expires',
                        hideOnMobile: true,
                        cell: (row) => formatDate(row.expires_at),
                    },
                    {
                        key: 'opened',
                        header: 'Opens',
                        cell: (row) => row.open_count,
                    },
                ]}
                rows={greetings.data}
                rowKey={(row) => row.id}
                empty={
                    <EmptyState
                        title="No greetings yet"
                        description="Create a New Year greeting, then send the link or QR."
                        action={
                            can.create ? (
                                <Button asChild>
                                    <Link href="/greetings/create">New greeting</Link>
                                </Button>
                            ) : null
                        }
                    />
                }
            />
            <PaginationLinks links={greetings.links} />
        </AppLayout>
    );
}
