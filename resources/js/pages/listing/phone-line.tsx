import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Line {
    kind: 'dedicated' | 'shared';
    number: string;
    code: string | null;
    status: 'active' | 'off' | 'released';
    minutes_used: number;
    minutes_limit: number;
    transfer_enabled: boolean;
    transfer_to: string | null;
    hours: { from: string; to: string; days: number[] };
}

interface Props {
    area: 'seller' | 'agent' | 'agency';
    listing: { id: string; address: string };
    available: boolean;
    dedicated: boolean;
    line: Line | null;
    calls: { id: number; who: string; at: string | null }[];
}

const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** Type what a buyer might say and hear what the line would answer. Nothing is sent. */
function TryLine({ base }: { base: string }) {
    const [speech, setSpeech] = useState('');
    const [answer, setAnswer] = useState<{ say: string; handover: boolean } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const ask: FormEventHandler = async (e) => {
        e.preventDefault();
        setError(null);
        try {
            const response = await fetch(`${base}/try`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ speech }),
            });
            if (!response.ok) throw new Error();
            setAnswer(await response.json());
        } catch {
            setError('Couldn’t try the line just now. Try again in a moment.');
        }
    };
    return (
        <SectionCard title="Try your line">
            <form onSubmit={ask} className="grid gap-2 text-sm">
                <label htmlFor="try-line" className="font-medium">
                    Type what a buyer might say
                </label>
                <input
                    id="try-line"
                    className={field}
                    value={speech}
                    onChange={(e) => setSpeech(e.target.value)}
                    placeholder="How many bedrooms are there?"
                    maxLength={300}
                />
                <button
                    type="submit"
                    disabled={speech.trim() === ''}
                    className="border-brand-line min-h-10 justify-self-start rounded-full border px-4 font-semibold disabled:opacity-50"
                >
                    Hear the answer
                </button>
            </form>
            {error && (
                <p role="alert" className="mt-2 text-sm text-red-800">
                    {error}
                </p>
            )}
            {answer && (
                <p role="status" className="bg-brand-cream mt-3 rounded-xl p-3 text-sm">
                    “{answer.say}”
                    {answer.handover && (
                        <span className="text-brand-muted block text-xs">On a real call, you’d get a text, or the call put through.</span>
                    )}
                </p>
            )}
        </SectionCard>
    );
}

/** A listing's AI phone line (Sprint 16.2): its number, what it does, and when calls are put through. */
export default function PhoneLine({ area, listing, available, dedicated, line, calls }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const base = `/${area}/listings/${listing.id}/phone-line`;
    const form = useForm({
        transfer_enabled: line?.transfer_enabled ?? false,
        transfer_to: line?.transfer_to ?? '',
        from: line?.hours.from ?? '09:00',
        to: line?.hours.to ?? '18:00',
        days: line?.hours.days ?? [1, 2, 3, 4, 5, 6, 7],
    });
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(base, { preserveScroll: true });
    };
    const owner = area === 'seller' ? 'you' : 'the listing agent';

    return (
        <BackOfficeShell area={area} title="Phone line">
            <PageHeader title="Phone line" description={listing.address} />
            <FlashStatus />
            {errors.line && (
                <p role="alert" className="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-800">
                    {errors.line}
                </p>
            )}
            <div className="grid gap-5 xl:grid-cols-2">
                <SectionCard title={line && line.status === 'active' ? 'Your number' : 'Turn on a phone line'}>
                    {!available ? (
                        <p className="text-sm">Phone lines aren’t switched on yet.</p>
                    ) : line && line.status === 'active' ? (
                        <>
                            <p className="text-2xl font-semibold">{line.number}</p>
                            {line.code && (
                                <p className="mt-1 text-sm">
                                    Callers key in code <strong>{line.code}</strong>. It’s shown with the number on your listing.
                                </p>
                            )}
                            <p className="text-brand-muted mt-2 text-sm">
                                {line.kind === 'dedicated'
                                    ? 'This number is your listing’s own. It’s on your SoldSolo listing and the portals, so your own number stays private.'
                                    : 'This is SoldSolo’s shared number. It’s on your SoldSolo listing.'}
                            </p>
                            <p className="mt-3 text-sm">
                                {line.minutes_used} of {line.minutes_limit} call minutes used.
                            </p>
                            <button
                                type="button"
                                onClick={() => router.delete(base, { preserveScroll: true })}
                                className="border-brand-line mt-4 min-h-10 rounded-full border px-4 text-sm font-semibold"
                            >
                                Turn the line off
                            </button>
                        </>
                    ) : (
                        <>
                            <p className="text-sm">
                                An automated assistant answers buyers’ calls any time: it answers questions from your listing, books open homes, and
                                passes anyone who wants to make an offer or talk to a person to {owner}. Calls aren’t recorded; you get a written
                                transcript in your inbox.
                            </p>
                            <p className="text-brand-muted mt-2 text-sm">
                                {dedicated
                                    ? 'Your package includes the listing’s own Australian number.'
                                    : 'You’ll share SoldSolo’s number with a 4-digit code for your listing. Plus and Assisted packages include the listing’s own number.'}
                            </p>
                            <button
                                type="button"
                                onClick={() => router.post(base, {}, { preserveScroll: true })}
                                className="bg-brand-ink mt-4 min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                            >
                                {line ? 'Turn the line back on' : 'Turn on my phone line'}
                            </button>
                        </>
                    )}
                </SectionCard>
                {line && line.status === 'active' && (
                    <SectionCard title="Putting calls through">
                        <form onSubmit={save} className="grid gap-3 text-sm">
                            <label className="flex items-center gap-2 font-medium">
                                <input
                                    type="checkbox"
                                    checked={form.data.transfer_enabled}
                                    onChange={(e) => form.setData('transfer_enabled', e.target.checked)}
                                />
                                Put keen buyers through to a mobile during these hours
                            </label>
                            <label className="font-medium">
                                Mobile to put calls through to
                                <input
                                    className={field}
                                    inputMode="tel"
                                    value={form.data.transfer_to}
                                    onChange={(e) => form.setData('transfer_to', e.target.value)}
                                    placeholder="0412 345 678"
                                />
                                <span className="text-brand-muted text-xs font-normal">
                                    Callers never see this number. Outside these hours they’re told you’ll call back, and you get a text.
                                </span>
                                {errors.transfer_to && <span className="block text-xs text-red-700">{errors.transfer_to}</span>}
                            </label>
                            <div className="grid grid-cols-2 gap-3">
                                <label className="font-medium">
                                    From
                                    <input
                                        type="time"
                                        className={field}
                                        value={form.data.from}
                                        onChange={(e) => form.setData('from', e.target.value)}
                                    />
                                </label>
                                <label className="font-medium">
                                    To
                                    <input type="time" className={field} value={form.data.to} onChange={(e) => form.setData('to', e.target.value)} />
                                </label>
                            </div>
                            <fieldset>
                                <legend className="font-medium">Days</legend>
                                <div className="mt-1 flex flex-wrap gap-3">
                                    {DAYS.map((d, i) => (
                                        <label key={d} className="flex items-center gap-1">
                                            <input
                                                type="checkbox"
                                                checked={form.data.days.includes(i + 1)}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'days',
                                                        e.target.checked
                                                            ? [...form.data.days, i + 1].sort()
                                                            : form.data.days.filter((x) => x !== i + 1),
                                                    )
                                                }
                                            />
                                            {d}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-ink min-h-11 justify-self-start rounded-full px-5 font-semibold text-white"
                            >
                                Save
                            </button>
                        </form>
                    </SectionCard>
                )}
            </div>
            {line && line.status === 'active' && (
                <div className="mt-5">
                    <TryLine base={base} />
                </div>
            )}
            {calls.length > 0 && (
                <SectionCard title="Recent calls">
                    <ul className="divide-brand-line divide-y text-sm">
                        {calls.map((c) => (
                            <li key={c.id} className="flex justify-between py-2">
                                <Link href={`/${area}/inbox/${c.id}`} className="underline">
                                    {c.who}
                                </Link>
                                <span className="text-brand-muted">
                                    {c.at
                                        ? new Date(c.at).toLocaleString('en-AU', {
                                              day: 'numeric',
                                              month: 'short',
                                              hour: 'numeric',
                                              minute: '2-digit',
                                          })
                                        : ''}
                                </span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
