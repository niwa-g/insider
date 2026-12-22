import { Link } from '@inertiajs/react';
import { FolderKanban, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DataTable, PaginationLinks } from '@/components/ui/data-table';
import { EmptyState, PageHeader } from '@/components/ui/page';
import { RowActions } from '@/components/ui/row-actions';
import AppLayout from '@/layouts/AppLayout';

type GroupRow = {
    id: string;
    name: string;
    code: string | null;
    color: string | null;
    clients_count: number;
};

type Props = {
    groups: {
        data: GroupRow[];
        links?: Array<{ url: string | null; label: string; active: boolean }>;
    };
    can: { create: boolean };
};

export default function ClientGroupsIndex({ groups, can }: Props) {
    return (
        <AppLayout title="Client groups">
            <PageHeader
                title="Client groups"
                description="Organize clients into logical groups."
                breadcrumbs={[{ label: 'Workspace' }, { label: 'Client groups' }]}
                actions={
                    can.create ? (
                        <Button asChild>
                            <Link href="/client-groups/create">
                                <Plus className="h-4 w-4" />
                                New group
                            </Link>
                        </Button>
                    ) : null
                }
            />

            <DataTable
                columns={[
                    {
                        key: 'name',
                        header: 'Name',
                        cell: (group) => (
                            <div className="flex items-center gap-2 font-medium">
                                {group.color && (
                                    <span
                                        className="h-2.5 w-2.5 shrink-0 rounded-full"
                                        style={{ backgroundColor: group.color }}
                                    />
                                )}
                                <span>{group.name}</span>
                            </div>
                        ),
                    },
                    {
                        key: 'code',
                        header: 'Code',
                        cell: (group) => (
                            <span className="font-mono text-xs text-muted-foreground">
                                {group.code ?? '—'}
                            </span>
                        ),
                    },
                    {
                        key: 'clients',
                        header: 'Clients',
                        cell: (group) => <span className="tabular-nums">{group.clients_count}</span>,
                    },
                    {
                        key: 'actions',
                        header: '',
                        cell: (group) => (
                            <RowActions
                                editHref={`/client-groups/${group.id}/edit`}
                                deleteHref={`/client-groups/${group.id}`}
                                deleteConfirm={`Delete ${group.name}?`}
                            />
                        ),
                    },
                ]}
                rows={groups.data}
                rowKey={(group) => group.id}
                empty={
                    <EmptyState
                        icon={FolderKanban}
                        title="No client groups yet"
                        description="Create a group to segment your clients."
                    />
                }
            />

            {groups.links && <PaginationLinks links={groups.links} />}
        </AppLayout>
    );
}
