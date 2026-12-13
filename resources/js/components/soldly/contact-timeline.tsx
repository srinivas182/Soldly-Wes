import { Link } from '@inertiajs/react';

export interface TimelineItem {
    at: string;
    kind: string;
    title: string;
    detail: string | null;
    href: string | null;
}

const dot: Record<string, string> = {
    call: 'bg-tone-green-fg',
    sms: 'bg-tone-green-fg',
    email: 'bg-tone-green-fg',
    meeting: 'bg-tone-green-fg',
    message: 'bg-brand-ink',
    inspection: 'bg-amber-600',
    offer: 'bg-amber-600',
    sale: 'bg-amber-600',
    deal: 'bg-sky-700',
    campaign: 'bg-sky-700',
    plan: 'bg-sky-700',
};

function when(iso: string): string {
    return new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' });
}

/** Every touch with a contact, newest first (Sprint 33.1). */
export function ContactTimeline({ items }: { items: TimelineItem[] }) {
    if (items.length === 0) {
        return <p className="text-brand-muted text-sm">Nothing yet.</p>;
    }

    return (
        <ol className="border-brand-line space-y-4 border-l pl-4 text-sm">
            {items.map((item, i) => (
                <li key={`${item.at}-${i}`} className="relative">
                    <span aria-hidden className={`absolute top-1.5 -left-[21px] size-2.5 rounded-full ${dot[item.kind] ?? 'bg-brand-muted'}`} />
                    <p className="font-medium">
                        {item.href ? (
                            <Link href={item.href} className="underline">
                                {item.title}
                            </Link>
                        ) : (
                            item.title
                        )}
                    </p>
                    <p className="text-brand-muted text-xs">
                        <time dateTime={item.at}>{when(item.at)}</time>
                    </p>
                    {item.detail && <p className="mt-1 break-words whitespace-pre-line">{item.detail}</p>}
                </li>
            ))}
        </ol>
    );
}
