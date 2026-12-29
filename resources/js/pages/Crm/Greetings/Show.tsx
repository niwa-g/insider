import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import StatusBadge from '@/components/StatusBadge';
import { Button } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/lib/datetime';
import AppLayout from '@/layouts/AppLayout';

type Props = {
    greeting: {
        id: string;
        headline: string;
        year: number;
        status: string;
        personal_message: string | null;
        signature: string | null;
        expires_at: string | null;
        hide_message_after_open: boolean;
        show_year_together: boolean;
        first_opened_at: string | null;
        last_opened_at: string | null;
        open_count: number;
        message_consumed_at: string | null;
        public_url: string;
        expired: boolean;
        qr_svg: string;
        client?: { id: string; company_name: string } | null;
        contact?: { id: string; name: string } | null;
    };
    can: { update: boolean; delete: boolean };
};

export default function GreetingShow({ greeting, can }: Props) {
    const { flash } = usePage<{ flash?: { success?: string } }>().props;
    const [copied, setCopied] = useState(false);

    async function copyLink() {
        await navigator.clipboard.writeText(greeting.public_url);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 1500);
    }

    function downloadQr() {
        const blob = new Blob([greeting.qr_svg], { type: 'image/svg+xml' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `greeting-${greeting.client?.company_name ?? greeting.id}.svg`;
        link.click();
        URL.revokeObjectURL(url);
    }

    return (
        <AppLayout title={greeting.headline}>
            {flash?.success && (
                <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                    {flash.success}
                </div>
            )}

            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="flex items-center gap-3">
                        <h1 className="text-xl font-semibold">{greeting.headline}</h1>
                        <StatusBadge status={greeting.status} />
                    </div>
                    <p className="mt-1 text-sm text-slate-500">
                        {greeting.client?.company_name}
                        {greeting.contact?.name ? ` · ${greeting.contact.name}` : ''}
                        {` · ${greeting.year}`}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <a href={`/greetings/${greeting.id}/preview`} target="_blank" rel="noreferrer">
                            Preview
                        </a>
                    </Button>
                    {can.update && (
                        <Button variant="outline" asChild>
                            <Link href={`/greetings/${greeting.id}/edit`}>Edit</Link>
                        </Button>
                    )}
                    {can.update && greeting.status !== 'published' && (
                        <Button type="button" onClick={() => router.post(`/greetings/${greeting.id}/publish`)}>
                            Publish
                        </Button>
                    )}
                    {can.update && greeting.status === 'published' && (
                        <Button type="button" variant="outline" onClick={() => router.post(`/greetings/${greeting.id}/disable`)}>
                            Disable
                        </Button>
                    )}
                    {can.delete && (
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => {
                                if (confirm('Delete this greeting?')) {
                                    router.delete(`/greetings/${greeting.id}`);
                                }
                            }}
                        >
                            Delete
                        </Button>
                    )}
                </div>
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <section className="space-y-3 rounded-xl border border-slate-200 bg-white p-4 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
                    <h2 className="font-semibold">Share</h2>
                    {greeting.status !== 'published' && (
                        <p className="text-sm text-slate-500">Publish first, then send this link or QR.</p>
                    )}
                    {greeting.expired && <p className="text-sm text-amber-700">This greeting has expired.</p>}
                    <div className="flex flex-wrap gap-2">
                        <code className="flex-1 rounded-lg bg-slate-100 px-3 py-2 text-xs break-all dark:bg-slate-950">
                            {greeting.public_url}
                        </code>
                        <Button type="button" variant="secondary" onClick={copyLink}>
                            {copied ? 'Copied' : 'Copy link'}
                        </Button>
                    </div>
                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-slate-500">Expires</dt>
                            <dd className="font-medium">{formatDate(greeting.expires_at)}</dd>
                        </div>
                        <div>
                            <dt className="text-slate-500">Opened</dt>
                            <dd className="font-medium">
                                {greeting.first_opened_at
                                    ? `${greeting.open_count} · first ${formatDateTime(greeting.first_opened_at)}`
                                    : 'Not yet'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-slate-500">Year together</dt>
                            <dd className="font-medium">{greeting.show_year_together ? 'On' : 'Off'}</dd>
                        </div>
                        <div>
                            <dt className="text-slate-500">Hide message after open</dt>
                            <dd className="font-medium">{greeting.hide_message_after_open ? 'On' : 'Off'}</dd>
                        </div>
                    </dl>
                    {greeting.personal_message && (
                        <div>
                            <h3 className="text-sm font-medium">Personal message</h3>
                            <p className="mt-1 whitespace-pre-wrap text-sm text-slate-600 dark:text-slate-300">
                                {greeting.personal_message}
                            </p>
                        </div>
                    )}
                </section>

                <section className="rounded-xl border border-slate-200 bg-white p-4 text-center dark:border-slate-800 dark:bg-slate-900">
                    <h2 className="mb-3 font-semibold">QR code</h2>
                    <div
                        className="mx-auto inline-block rounded-lg bg-white p-3 [&_svg]:h-48 [&_svg]:w-48"
                        dangerouslySetInnerHTML={{ __html: greeting.qr_svg }}
                    />
                    <div className="mt-3">
                        <Button type="button" variant="outline" onClick={downloadQr}>
                            Download QR
                        </Button>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
