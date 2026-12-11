import { router, useForm } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StorefrontTabs } from '@/components/soldly/storefront-tabs';
import BackOfficeShell from '@/layouts/back-office-shell';

type DnsRecord = { type: string; name: string; value: string; why?: string };

type Props = {
    allowed: boolean;
    soldlyAddress: string;
    live: string | null;
    hosts: { host: string; kind: string; status: string; error: string | null; checked_at: string | null }[];
    records: DnsRecord[];
    email: { domain: string; local_part: string; status: string; error: string | null; from: string } | null;
    emailRecords: DnsRecord[];
};

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const outline = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';
const statusText: Record<string, string> = {
    waiting: 'Waiting for the records',
    active: 'Working',
    failing: 'Not working',
    pending: 'Waiting for the records',
    verified: 'Verified',
};

/** The DNS records to add, each with a copy button. */
export function RecordsTable({ records }: { records: DnsRecord[] }) {
    const [copied, setCopied] = useState<string | null>(null);
    const copy = async (value: string) => {
        try {
            await navigator.clipboard.writeText(value);
            setCopied(value);
        } catch {
            setCopied(null);
        }
    };
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead>
                    <tr className="text-brand-muted">
                        <th className="py-1 pr-3 font-medium">Type</th>
                        <th className="py-1 pr-3 font-medium">Name (host)</th>
                        <th className="py-1 pr-3 font-medium">Value (points to)</th>
                    </tr>
                </thead>
                <tbody>
                    {records.map((r) => (
                        <tr key={`${r.type}-${r.name}-${r.value}`} className="border-brand-line border-t align-top">
                            <td className="py-2 pr-3 font-mono">{r.type}</td>
                            <td className="py-2 pr-3 font-mono">{r.name}</td>
                            <td className="py-2 pr-3">
                                <span className="flex items-center gap-2">
                                    <code className="break-all">{r.value}</code>
                                    <button
                                        type="button"
                                        className="inline-flex size-9 shrink-0 items-center justify-center rounded-full border"
                                        onClick={() => void copy(r.value)}
                                        aria-label={`Copy ${r.value}`}
                                    >
                                        <Copy className="size-4" aria-hidden="true" />
                                    </button>
                                </span>
                                {r.why && <span className="text-brand-muted block text-xs">{r.why}</span>}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <p role="status" className="text-brand-muted mt-1 text-xs">
                {copied ? 'Copied.' : ''}
            </p>
        </div>
    );
}

/** Storefront → Domain (Sprint 12.4). */
export default function StorefrontDomain({ allowed, soldlyAddress, live, hosts, records, email, emailRecords }: Props) {
    const add = useForm({ domain: '' });
    const mail = useForm({ email_domain: hosts[0]?.host.replace(/^www\./, '') ?? '', local_part: 'hello' });
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        add.post('/agency/storefront/domain', { preserveScroll: true });
    };
    const saveMail: FormEventHandler = (e) => {
        e.preventDefault();
        mail.post('/agency/storefront/email-domain', { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agency" title="Your domain">
            <PageHeader title="Your storefront" description="Put your storefront on your own domain, and send your emails from it." />
            <StorefrontTabs current="Domain" />
            <FlashStatus />
            {!allowed ? (
                <p className="bg-tone-blue-bg text-tone-blue-fg rounded-xl p-4 text-sm">
                    Your storefront is at {soldlyAddress}. Your own domain is part of the Pro and Network plans.{' '}
                    <a href="/agency/billing" className="font-medium underline">
                        Change plan
                    </a>
                </p>
            ) : (
                <div className="space-y-6">
                    <SectionCard title="Storefront domain">
                        {hosts.length === 0 ? (
                            <form onSubmit={save} noValidate className="max-w-lg">
                                <p className="mb-3 text-sm">
                                    Your storefront is at <span className="font-medium">{soldlyAddress}</span>. Add a domain you own, and that address
                                    will send visitors there.
                                </p>
                                <label className="block text-sm font-medium">
                                    Your domain
                                    <input
                                        className={field}
                                        value={add.data.domain}
                                        onChange={(e) => add.setData('domain', e.target.value)}
                                        placeholder="harbourrealty.com.au"
                                    />
                                    <InputError message={add.errors.domain} />
                                </label>
                                <button type="submit" className={`${solid} mt-3`} disabled={add.processing}>
                                    Add domain
                                </button>
                                <p className="text-brand-muted mt-3 text-xs">
                                    Don't have one? Buy it from any Australian domain registrar, then come back.
                                </p>
                            </form>
                        ) : (
                            <>
                                {live ? (
                                    <p className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                                        Live at{' '}
                                        <a href={`https://${live}`} target="_blank" rel="noreferrer" className="font-medium underline">
                                            {live}
                                            <span className="sr-only"> (opens in a new tab)</span>
                                        </a>
                                        . The certificate is issued and renewed automatically.
                                    </p>
                                ) : (
                                    <p className="bg-tone-blue-bg text-tone-blue-fg mb-4 rounded-xl p-3 text-sm">
                                        Add these records where you manage your domain (your registrar or DNS host). We check them every few minutes
                                        and email you when your storefront is live.
                                    </p>
                                )}
                                <ul className="mb-4 space-y-2">
                                    {hosts.map((h) => (
                                        <li key={h.host} className="text-sm">
                                            <span className="font-medium">{h.host}</span>: {statusText[h.status] ?? h.status}
                                            {h.error && h.status !== 'active' && <span className="text-tone-amber-fg block">{h.error}</span>}
                                        </li>
                                    ))}
                                </ul>
                                <RecordsTable records={records} />
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        className={solid}
                                        onClick={() => router.post('/agency/storefront/domain/check', {}, { preserveScroll: true })}
                                    >
                                        Check now
                                    </button>
                                    <button
                                        type="button"
                                        className={outline}
                                        onClick={() =>
                                            window.confirm('Remove this domain? Your storefront goes back to its SoldSolo address.') &&
                                            router.delete('/agency/storefront/domain', { preserveScroll: true })
                                        }
                                    >
                                        Remove domain
                                    </button>
                                </div>
                                <details className="mt-4 text-sm">
                                    <summary className="cursor-pointer font-medium">Where do I add these?</summary>
                                    <ul className="mt-2 list-disc space-y-1 pl-5">
                                        <li>VentraIP, Crazy Domains, GoDaddy, Netregistry: open the domain, then DNS or DNS records.</li>
                                        <li>Cloudflare: DNS, then Records. Set the proxy to "DNS only" (grey cloud) for www and @.</li>
                                        <li>Some hosts don't allow a CNAME for the bare domain: use the A records, as shown.</li>
                                        <li>Remove any other A or CNAME records for www and @ that point to your old website.</li>
                                    </ul>
                                </details>
                            </>
                        )}
                    </SectionCard>

                    <SectionCard title="Send emails from your domain">
                        {email === null ? (
                            <form onSubmit={saveMail} noValidate className="grid max-w-xl gap-3 sm:grid-cols-[160px_1fr]">
                                <p className="text-sm sm:col-span-2">
                                    Your proposals, vendor reports, campaign emails and replies to buyers can come from your own address instead of
                                    SoldSolo's.
                                </p>
                                <label className="block text-sm font-medium">
                                    Name before @
                                    <input
                                        className={field}
                                        value={mail.data.local_part}
                                        onChange={(e) => mail.setData('local_part', e.target.value)}
                                    />
                                    <InputError message={mail.errors.local_part} />
                                </label>
                                <label className="block text-sm font-medium">
                                    Domain
                                    <input
                                        className={field}
                                        value={mail.data.email_domain}
                                        onChange={(e) => mail.setData('email_domain', e.target.value)}
                                        placeholder="harbourrealty.com.au"
                                    />
                                    <InputError message={mail.errors.email_domain} />
                                </label>
                                <button type="submit" className={`${solid} sm:col-span-2 sm:w-fit`} disabled={mail.processing}>
                                    Set up
                                </button>
                            </form>
                        ) : (
                            <>
                                <p className="mb-3 text-sm">
                                    <span className="font-medium">{email.from}</span>: {statusText[email.status] ?? email.status}
                                    {email.error && email.status !== 'verified' && <span className="text-brand-muted block">{email.error}</span>}
                                </p>
                                {email.status !== 'verified' && <RecordsTable records={emailRecords} />}
                                <p className="text-brand-muted mt-2 text-xs">
                                    For the best delivery, your domain should also have SPF (include:amazonses.com) and a DMARC record. Your IT
                                    provider can add these.
                                </p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {email.status !== 'verified' && (
                                        <button
                                            type="button"
                                            className={solid}
                                            onClick={() => router.post('/agency/storefront/email-domain/check', {}, { preserveScroll: true })}
                                        >
                                            Check now
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        className={outline}
                                        onClick={() =>
                                            window.confirm('Stop sending from your domain?') &&
                                            router.delete('/agency/storefront/email-domain', { preserveScroll: true })
                                        }
                                    >
                                        Stop using it
                                    </button>
                                </div>
                            </>
                        )}
                    </SectionCard>
                </div>
            )}
        </BackOfficeShell>
    );
}
