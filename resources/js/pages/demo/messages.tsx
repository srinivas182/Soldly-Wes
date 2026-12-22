import { Head, Link, usePage } from '@inertiajs/react';
import { Check, Copy, ExternalLink } from 'lucide-react';
import { useState } from 'react';

import { DemoSignIn, type DemoInfo } from '@/components/soldly/demo-banner';
import { Logo } from '@/components/soldly/logo';
import { toast } from '@/components/soldly/toaster';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

interface DemoMessageRow {
    id: number;
    kind: string;
    kind_label: string;
    to: string | null;
    subject: string | null;
    body: string | null;
    has_html: boolean;
    /** Sprint 53.1: it went out for real too */
    sent?: boolean;
    service: string | null;
    at: string | null;
    links?: { label: string; url: string }[];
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

/** Copies text, with a fallback for browsers that block the clipboard API. */
async function copyText(text: string): Promise<boolean> {
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch {
        // fall through to the old way
    }
    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    }
    area.remove();
    return ok;
}

/** A link from the email (confirm, accept, reset): open it here, or copy it to paste elsewhere (QA round 4). */
function EmailLink({ link }: { link: { label: string; url: string } }) {
    const [copied, setCopied] = useState(false);
    return (
        <li className="border-brand-line rounded-xl border bg-gray-50 p-3">
            <p className="text-sm font-semibold">{link.label}</p>
            <p className="text-brand-muted mt-1 font-mono text-xs break-all">{link.url}</p>
            <div className="mt-2 flex flex-wrap items-center gap-2">
                <a
                    href={link.url}
                    className="bg-brand-ink inline-flex min-h-10 items-center gap-1.5 rounded-full px-4 text-sm font-semibold text-white"
                >
                    <ExternalLink className="size-4" aria-hidden="true" />
                    Open the link
                </a>
                <button
                    type="button"
                    onClick={async () => {
                        const ok = await copyText(link.url);
                        setCopied(ok);
                        toast(ok ? 'success' : 'error', ok ? 'Link copied' : 'Could not copy. Select the link and copy it.');
                        if (ok) window.setTimeout(() => setCopied(false), 3000);
                    }}
                    className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-semibold"
                    aria-label={`Copy the link: ${link.label}`}
                >
                    {copied ? <Check className="size-4" aria-hidden="true" /> : <Copy className="size-4" aria-hidden="true" />}
                    {copied ? 'Link copied' : 'Copy link'}
                </button>
            </div>
        </li>
    );
}

function Message({ m }: { m: DemoMessageRow }) {
    const [open, setOpen] = useState(false);
    return (
        <li className="border-brand-line rounded-2xl border bg-white p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="font-semibold">
                    <span className="bg-brand-cream mr-2 rounded-full px-2 py-0.5 text-xs">{m.kind_label}</span>
                    {m.subject ?? 'Message'}
                    {m.sent && <span className="bg-tone-green-bg text-tone-green-fg ml-2 rounded-full px-2 py-0.5 text-xs">Sent for real</span>}
                </p>
                <span className="text-brand-muted text-xs">{when(m.at)}</span>
            </div>
            {m.to && <p className="text-brand-muted mt-1 text-sm">To: {m.to}</p>}
            {m.body && <p className="mt-2 line-clamp-4 text-sm whitespace-pre-wrap">{m.body}</p>}
            {m.links && m.links.length > 0 && (
                <ul className="mt-3 space-y-2" aria-label="Links in this email">
                    {m.links.map((link) => (
                        <EmailLink key={link.url} link={link} />
                    ))}
                </ul>
            )}
            {m.has_html && (
                <div className="mt-2">
                    <button type="button" className="text-sm font-semibold underline" aria-expanded={open} onClick={() => setOpen(!open)}>
                        {open ? 'Hide the email' : 'Show the email as it would look'}
                    </button>
                    {open && (
                        <iframe
                            title={`Email: ${m.subject ?? ''}`}
                            src={`/demo/messages/${m.id}/email`}
                            sandbox="allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation"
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
    const demo = usePage<{ demo?: DemoInfo | null }>().props.demo ?? null;
    const [choosing, setChoosing] = useState(false);
    return (
        <>
            <Head title="Messages sent (demo)" />
            <div className="bg-brand-cream text-brand-ink min-h-screen">
                <header className="border-brand-line flex items-center justify-between border-b bg-white px-4 py-3 md:px-8">
                    <Link href="/" aria-label="SoldSolo home">
                        <Logo />
                    </Link>
                    {demo ? (
                        <button type="button" onClick={() => setChoosing(true)} className="min-h-10 text-sm font-semibold underline">
                            Try another role
                        </button>
                    ) : (
                        <a href="/login" className="text-sm font-semibold underline">
                            Try another role
                        </a>
                    )}
                </header>
                {/* The roles come with the page, so the box is never empty (QA round 4). */}
                <Dialog open={choosing} onOpenChange={setChoosing}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogTitle>Try another role</DialogTitle>
                        <DialogDescription>Choose who to be next. You are signed in as them straight away.</DialogDescription>
                        <DemoSignIn demo={demo} />
                    </DialogContent>
                </Dialog>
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
