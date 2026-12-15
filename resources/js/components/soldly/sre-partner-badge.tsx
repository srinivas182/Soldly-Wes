/** socialrealestate.ai shown as itself: its own logo or name, a "Partner" label and a link to its site (Sprint 43.1). */
import { ExternalLink } from 'lucide-react';

import { useSrePartner } from '@/lib/sre-partner';
import { cn } from '@/lib/utils';

export function SrePartnerBadge({ className }: { className?: string }) {
    const sre = useSrePartner();

    return (
        <a
            href={sre.website}
            target="_blank"
            rel="noopener noreferrer"
            className={cn(
                'inline-flex items-center gap-2 rounded-full border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-800',
                className,
            )}
            title={sre.disclosure}
        >
            {sre.logo ? <img src={sre.logo} alt={sre.name} className="h-4 w-auto" /> : <span className="font-semibold">{sre.name}</span>}
            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] tracking-wide text-slate-600 uppercase">Partner</span>
            <ExternalLink aria-hidden className="size-3" />
            <span className="sr-only">(separate business, opens in a new tab)</span>
        </a>
    );
}

/** Where questions about SRE accounts, plans and SRE invoices go. */
export function SreSupportNote({ className }: { className?: string }) {
    const sre = useSrePartner();

    return (
        <p className={cn('text-xs text-slate-600', className)}>
            {sre.name} is a separate business. Questions about your {sre.name} account, plan or {sre.name} invoices go to{' '}
            {sre.supportEmail ? (
                <a className="underline" href={`mailto:${sre.supportEmail}`}>
                    {sre.supportEmail}
                </a>
            ) : (
                <a className="underline" href={sre.website} target="_blank" rel="noopener noreferrer">
                    {sre.name}
                </a>
            )}
            .
        </p>
    );
}
