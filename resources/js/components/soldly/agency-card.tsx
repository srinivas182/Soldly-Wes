import { Star } from 'lucide-react';
import { type ReactNode } from 'react';

export interface AgencyCardData {
    id: number;
    slug: string;
    name: string;
    logo: string | null;
    licence: string;
    rating: number | null;
    reviews: number;
    jobs: number;
    response: string | null;
    new: boolean;
    agents: { name: string; photo: string | null; licence: string }[];
    prices: { task: string; label: string; price: string }[];
}

/** An agency's Get Help card: rating always with its count, jobs done, response time, licensed agents and prices. */
export function AgencyCard({ agency, highlight, children }: { agency: AgencyCardData; highlight?: string; children?: ReactNode }) {
    return (
        <article className="border-brand-line grid gap-3 rounded-2xl border bg-white p-4" aria-label={agency.name}>
            <div className="flex items-center gap-3">
                {agency.logo ? (
                    <img src={agency.logo} alt="" className="size-12 rounded-lg object-contain" />
                ) : (
                    <span className="bg-brand-mint flex size-12 items-center justify-center rounded-lg font-bold" aria-hidden>
                        {agency.name.slice(0, 1)}
                    </span>
                )}
                <div>
                    <p className="font-semibold">{agency.name}</p>
                    <p className="text-brand-muted text-xs">Licence {agency.licence}</p>
                </div>
            </div>
            <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                {agency.rating !== null ? (
                    <span className="flex items-center gap-1">
                        <Star className="size-4 fill-current text-amber-500" aria-hidden />
                        <span>
                            {agency.rating.toFixed(1)} from {agency.reviews} {agency.reviews === 1 ? 'review' : 'reviews'}
                        </span>
                    </span>
                ) : (
                    <span>No reviews yet</span>
                )}
                <span>
                    {agency.jobs} {agency.jobs === 1 ? 'job' : 'jobs'} on SoldSolo
                </span>
                {agency.response && <span>Usually answers in {agency.response}</span>}
                {agency.new && <span className="bg-tone-blue-bg text-tone-blue-fg rounded px-2 py-0.5 text-xs font-semibold">New on SoldSolo</span>}
            </p>
            {highlight && <p className="text-2xl font-bold">{highlight}</p>}
            {!highlight && agency.prices.length > 0 && (
                <dl className="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm">
                    {agency.prices.map((p) => (
                        <div key={p.task} className="contents">
                            <dt>{p.label}</dt>
                            <dd className="font-semibold">{p.price}</dd>
                        </div>
                    ))}
                </dl>
            )}
            {agency.agents.length > 0 && (
                <p className="text-brand-muted text-xs">
                    Licensed agents: {agency.agents.map((a) => `${a.name}${a.licence ? ` (${a.licence})` : ''}`).join(', ')}
                </p>
            )}
            {children}
        </article>
    );
}
