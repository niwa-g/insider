import { Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout';

type ClientOption = { id: string; company_name: string };
type ContactOption = { id: string; client_id: string; name: string };

type GreetingForm = {
    id: string;
    client_id: string;
    contact_id: string | null;
    year: number;
    headline: string;
    personal_message: string | null;
    signature: string | null;
    expires_at: string | null;
    hide_message_after_open: boolean;
    show_year_together: boolean;
};

type Props = {
    greeting: GreetingForm | null;
    defaults: {
        client_id: string;
        year: number;
        headline: string;
        personal_message: string;
        signature: string;
        expires_at: string;
        hide_message_after_open: boolean;
        show_year_together: boolean;
    };
    clients: ClientOption[];
    contacts: ContactOption[];
};

export default function GreetingForm({ greeting, defaults, clients, contacts }: Props) {
    const isEdit = Boolean(greeting?.id);
    const { data, setData, post, put, processing, errors } = useForm({
        client_id: greeting?.client_id ?? defaults.client_id ?? '',
        contact_id: greeting?.contact_id ?? '',
        year: greeting?.year ?? defaults.year,
        headline: greeting?.headline ?? defaults.headline,
        personal_message: greeting?.personal_message ?? defaults.personal_message,
        signature: greeting?.signature ?? defaults.signature,
        expires_at: greeting?.expires_at ?? defaults.expires_at,
        hide_message_after_open: greeting?.hide_message_after_open ?? defaults.hide_message_after_open,
        show_year_together: greeting?.show_year_together ?? defaults.show_year_together,
    });

    const clientContacts = contacts.filter((contact) => contact.client_id === data.client_id);

    function submit(e: FormEvent) {
        e.preventDefault();
        if (isEdit) {
            put(`/greetings/${greeting?.id}`);
        } else {
            post('/greetings');
        }
    }

    return (
        <AppLayout title={isEdit ? 'Edit greeting' : 'New greeting'}>
            <form onSubmit={submit} className="mx-auto max-w-xl space-y-4">
                <div>
                    <h1 className="text-xl font-semibold">{isEdit ? 'Edit greeting' : 'New Year greeting'}</h1>
                    <p className="mt-1 text-sm text-slate-500">
                        Configure the note, expiry, and what the client sees after they open it.
                    </p>
                </div>

                <label className="block text-sm font-medium">
                    Client
                    <select
                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
                        value={data.client_id}
                        onChange={(e) => {
                            setData('client_id', e.target.value);
                            setData('contact_id', '');
                        }}
                    >
                        <option value="">Select client</option>
                        {clients.map((client) => (
                            <option key={client.id} value={client.id}>
                                {client.company_name}
                            </option>
                        ))}
                    </select>
                    {errors.client_id && <span className="text-sm text-rose-600">{errors.client_id}</span>}
                </label>

                <label className="block text-sm font-medium">
                    Contact
                    <select
                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
                        value={data.contact_id}
                        onChange={(e) => setData('contact_id', e.target.value)}
                    >
                        <option value="">Company name</option>
                        {clientContacts.map((contact) => (
                            <option key={contact.id} value={contact.id}>
                                {contact.name}
                            </option>
                        ))}
                    </select>
                    {errors.contact_id && <span className="text-sm text-rose-600">{errors.contact_id}</span>}
                </label>

                <label className="block text-sm font-medium">
                    Year
                    <Input
                        type="number"
                        className="mt-1"
                        value={data.year}
                        onChange={(e) => setData('year', Number(e.target.value))}
                    />
                    {errors.year && <span className="text-sm text-rose-600">{errors.year}</span>}
                </label>

                <label className="block text-sm font-medium">
                    Headline
                    <Input className="mt-1" value={data.headline} onChange={(e) => setData('headline', e.target.value)} />
                    {errors.headline && <span className="text-sm text-rose-600">{errors.headline}</span>}
                </label>

                <label className="block text-sm font-medium">
                    Personal message
                    <textarea
                        className="mt-1 min-h-32 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
                        value={data.personal_message}
                        onChange={(e) => setData('personal_message', e.target.value)}
                    />
                    {errors.personal_message && <span className="text-sm text-rose-600">{errors.personal_message}</span>}
                </label>

                <label className="block text-sm font-medium">
                    Signature
                    <Input className="mt-1" value={data.signature} onChange={(e) => setData('signature', e.target.value)} />
                </label>

                <label className="block text-sm font-medium">
                    Expiry date
                    <Input
                        type="date"
                        className="mt-1"
                        value={data.expires_at}
                        onChange={(e) => setData('expires_at', e.target.value)}
                    />
                    <span className="mt-1 block text-xs font-normal text-slate-500">
                        After this date the link shows a closed note.
                    </span>
                    {errors.expires_at && <span className="text-sm text-rose-600">{errors.expires_at}</span>}
                </label>

                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1"
                        checked={data.show_year_together}
                        onChange={(e) => setData('show_year_together', e.target.checked)}
                    />
                    <span>
                        Show “our year together”
                        <span className="mt-0.5 block text-xs text-slate-500">
                            A short thank-you using the client or business name only.
                        </span>
                    </span>
                </label>

                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1"
                        checked={data.hide_message_after_open}
                        onChange={(e) => setData('hide_message_after_open', e.target.checked)}
                    />
                    <span>
                        Hide personal message after first open
                        <span className="mt-0.5 block text-xs text-slate-500">
                            The client sees the personal note once. Later opens keep the New Year page without that note.
                        </span>
                    </span>
                </label>

                <div className="flex gap-2 pt-2">
                    <Button type="submit" disabled={processing}>
                        {isEdit ? 'Save' : 'Save draft'}
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <Link href={isEdit ? `/greetings/${greeting?.id}` : '/greetings'}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
