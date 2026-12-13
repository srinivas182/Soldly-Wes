import { BadgeCheck, Star, UserRound } from 'lucide-react';
import { type ReactNode } from 'react';

export interface AgentCardData {
    id: number;
    url: string;
    name: string;
    title: string | null;
    photo: string | null;
    agency: string | null;
    agency_url: string | null;
    licence_checked: boolean;
    areas: string[];
    for_sale: number;
    sold: number;
    rating: number | null;
    reviews: number;
}

/** An agent in Find an agent (Sprint 29.3): who they are, where they work and how they do. */
export function AgentCard({ agent, brand, action }: { agent: AgentCardData; brand: string; action?: ReactNode }) {
    return (
        <article className="border-brand-line flex flex-col rounded-2xl border bg-white p-5">
            <div className="flex items-start gap-4">
                {agent.photo ? (
                    <img src={agent.photo} alt="" className="size-16 shrink-0 rounded-full object-cover" />
                ) : (
                    <span className="bg-brand-cream flex size-16 shrink-0 items-center justify-center rounded-full" aria-hidden="true">
                        <UserRound className="text-brand-muted size-7" />
                    </span>
                )}
                <div className="min-w-0">
                    <h3 className="text-lg font-bold">
                        <a href={agent.url} className="hover:underline">
                            {agent.name}
                        </a>
                    </h3>
                    {agent.title && <p className="text-brand-muted text-sm">{agent.title}</p>}
                    {agent.agency && (
                        <p className="text-sm">
                            {agent.agency_url ? (
                                <a href={agent.agency_url} className="underline">
                                    {agent.agency}
                                </a>
                            ) : (
                                agent.agency
                            )}
                        </p>
                    )}
                </div>
            </div>
            <ul className="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                <li className="bg-brand-cream inline-flex items-center gap-1 rounded-full px-2.5 py-1">
                    <BadgeCheck className="text-brand-green size-3.5" aria-hidden="true" />
                    {brand} agent
                </li>
                {agent.licence_checked && <li className="bg-brand-cream rounded-full px-2.5 py-1">Agency licence checked</li>}
            </ul>
            {agent.areas.length > 0 && <p className="mt-3 text-sm">Covers {agent.areas.join(', ')}</p>}
            <dl className="mt-3 grid grid-cols-3 gap-2 text-center text-sm">
                <div className="bg-brand-cream rounded-lg p-2">
                    <dt className="text-brand-muted text-xs">For sale</dt>
                    <dd className="font-bold">{agent.for_sale}</dd>
                </div>
                <div className="bg-brand-cream rounded-lg p-2">
                    <dt className="text-brand-muted text-xs">Sold (12 months)</dt>
                    <dd className="font-bold">{agent.sold}</dd>
                </div>
                <div className="bg-brand-cream rounded-lg p-2">
                    <dt className="text-brand-muted text-xs">Reviews</dt>
                    <dd className="font-bold">
                        {agent.rating !== null ? (
                            <span className="inline-flex items-center gap-1">
                                <Star className="size-3.5 fill-current text-amber-500" aria-hidden="true" />
                                {agent.rating} <span className="text-brand-muted font-normal">({agent.reviews})</span>
                            </span>
                        ) : (
                            'None yet'
                        )}
                    </dd>
                </div>
            </dl>
            {action && <div className="mt-4">{action}</div>}
        </article>
    );
}
