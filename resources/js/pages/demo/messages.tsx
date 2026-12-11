import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { Logo } from '@/components/soldly/logo';

interface DemoMessageRow {
    id: number;
    kind: string;
    kind_label: string;
    to: string | null;
    subject: string | null;
    body: string | null;
    has_html: boolean;
    service: string | null;
    at: string | null;
}

interface Props {
    kinds: Record<string, string>;
    kind: string | null;
    counts: Record<string, number>;
    messages: DemoMessageRow[];
    pagination: { current: number; last: number; total: number };
}

const when = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', timeZone: 'Australia/Sydney' })
        : '';

function Message({ m }: { m: DemoMessageRow }) {
    const [open, setOpen] = useState(false);
    return (
        <li className="border-brand-line rounded-2xl border bg-white p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="font-semibold">
                    <span className="bg-brand-cream mr-2 rounded-full px-2 py-0.5 text-xs">{m.kind_label}</span>
                    {m.subject ?? 'Message'}
                </p>
                <span className="text-brand-muted text-xs">{when(m.at)}</span>
            </div>
            {m.to && <p className="text-brand-muted mt-1 text-sm">To: {m.to}</p>}
            {m.body && <p className="mt-2 line-clamp-4 text-sm whitespace-pre-wrap">{m.body}</p>}
            {m.has_html && (
                <div className="mt-2">
                    <button type="button" className="text-sm font-semibold underline" aria-expanded={open} onClick={() => setOpen(!open)}>
                        {open ? 'Hide the email' : 'Show the email as it would look'}
                    </button>
                    {open && (
                        <iframe
                            title={`Email: ${m.subject ?? ''}`}
                            src={`/demo/messages/${m.id}/email`}
                            sandbox=""
                            className="border-brand-line mt-2 h-[32rem] w-full rounded-xl border bg-white"
                        />
                    )}
                </div>
            )}
            {!m.body && !m.has_html && m.service && <p className="text-brand-muted mt-2 text-xs">Would have gone to {m.service}.</p>}
        </li>
    );
}

/** Demo site: everything SoldSolo would have sent, shown instead of being sent (Sprint 14.6). */
export default function DemoMessages({ kinds, kind, counts, messages, pagination }: Props) {
    const total = Object.values(counts).reduce((a, b) => a + Number(b), 0);
    return (
        <>
            <Head title="Messages sent (demo)" />
            <div className="bg-brand-cream text-brand-ink min-h-screen">
                <header className="border-brand-line flex items-center justify-between border-b bg-white px-4 py-3 md:px-8">
                    <Link href="/" aria-label="SoldSolo home">
                        <Logo />
                    </Link>
                    <Link href="/login" className="text-sm font-semibold underline">
                        Try another role
                    </Link>
                </header>
                <main id="main" className="mx-auto max-w-3xl px-4 py-6">
                    <h1 className="text-2xl font-semibold">Messages sent</h1>
                    <p className="text-brand-muted mt-1">
                        On the demo site, SoldSolo keeps every email, text, WhatsApp message and update to portals, CRMs and payments here instead of
                        sending it. This is what buyers, sellers and agents would receive.
                    </p>
                    <nav aria-label="Filter messages" className="mt-4 flex flex-wrap gap-2">
                        <Link
                            href="/demo/messages"
                            className={`rounded-full border px-3 py-1.5 text-sm ${kind === null ? 'bg-brand-ink text-white' : 'bg-white'}`}
                            aria-current={kind === null ? 'page' : undefined}
                        >
                            All ({total})
                        </Link>
                        {Object.entries(kinds)
                            .filter(([k]) => Number(counts[k] ?? 0) > 0)
                            .map(([k, label]) => (
                                <Link
                                    key={k}
                                    href={`/demo/messages?kind=${k}`}
                                    className={`rounded-full border px-3 py-1.5 text-sm ${kind === k ? 'bg-brand-ink text-white' : 'bg-white'}`}
                                    aria-current={kind === k ? 'page' : undefined}
                                >
                                    {label} ({counts[k]})
                                </Link>
                            ))}
                    </nav>
                    {messages.length === 0 ? (
                        <p className="mt-6">Nothing yet. Try making an offer, replying to a buyer or booking an inspection, then come back here.</p>
                    ) : (
                        <ul className="mt-4 space-y-3">
                            {messages.map((m) => (
                                <Message key={m.id} m={m} />
                            ))}
                        </ul>
                    )}
                    {pagination.last > 1 && (
                        <nav aria-label="Pages" className="mt-6 flex items-center justify-between text-sm">
                            {pagination.current > 1 ? (
                                <Link href={`/demo/messages?page=${pagination.current - 1}${kind ? `&kind=${kind}` : ''}`} className="underline">
                                    Newer
                                </Link>
                            ) : (
                                <span />
                            )}
                            <span>
                                Page {pagination.current} of {pagination.last}
                            </span>
                            {pagination.current < pagination.last ? (
                                <Link href={`/demo/messages?page=${pagination.current + 1}${kind ? `&kind=${kind}` : ''}`} className="underline">
                                    Older
                                </Link>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </main>
            </div>
        </>
    );
}
