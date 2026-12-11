import { useForm, usePage } from '@inertiajs/react';
import { Flag } from 'lucide-react';
import { useId, useState } from 'react';

import InputError from '@/components/input-error';
import { type SharedData } from '@/types';

export const reportReasons: Record<string, string> = {
    scam: 'It looks like a scam',
    fake: 'The home or person isn’t real',
    wrong: 'The details are wrong',
    offensive: 'Offensive or abusive',
    harassment: 'Harassment or unwanted contact',
    other: 'Something else',
};

/** The report button (Sprint 17.6): a short form that goes to SoldSolo's trust team. */
export function ReportButton({ url, label = 'Report', what }: { url: string; label?: string; what: string }) {
    const [open, setOpen] = useState(false);
    const id = useId();

    return (
        <div className="text-sm">
            <button
                type="button"
                className="text-brand-muted inline-flex items-center gap-1 underline"
                aria-expanded={open}
                aria-controls={id}
                onClick={() => setOpen(!open)}
            >
                <Flag className="size-3.5" aria-hidden="true" /> {label}
            </button>
            {open && <ReportForm id={id} url={url} what={what} onDone={() => setOpen(false)} />}
        </div>
    );
}

/** The form itself, only mounted once the button is opened. */
function ReportForm({ id, url, what, onDone }: { id: string; url: string; what: string; onDone: () => void }) {
    const { auth } = usePage<SharedData>().props;
    const signedIn = Boolean(auth?.user);
    const form = useForm({ reason: '', details: '', email: '' });

    return (
        <form
            id={id}
            className="border-brand-line mt-2 grid max-w-md gap-2 rounded-xl border bg-white p-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(url, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <label className="font-medium">
                What’s wrong with this {what}?
                <select
                    className="border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                >
                    <option value="">Choose…</option>
                    {Object.entries(reportReasons).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <InputError message={form.errors.reason} />
            <label className="font-medium">
                Anything else we should know (optional)
                <textarea
                    rows={3}
                    className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2 font-normal"
                    value={form.data.details}
                    onChange={(e) => form.setData('details', e.target.value)}
                />
            </label>
            {!signedIn && (
                <label className="font-medium">
                    Your email
                    <input
                        type="email"
                        autoComplete="email"
                        className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2 font-normal"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                    <InputError message={form.errors.email} />
                </label>
            )}
            <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-10 w-fit rounded-full px-4 font-semibold text-white">
                Send report
            </button>
        </form>
    );
}
