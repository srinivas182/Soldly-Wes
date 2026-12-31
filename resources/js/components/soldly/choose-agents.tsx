import { BadgeCheck, Star, UserRound } from 'lucide-react';

import { type AgentCardData } from '@/components/soldly/agent-card';

/**
 * Sprint 71.6 (Wes's minutes, point 8): the owner chooses which local agents get their request, up to the number HQ
 * sets. Each card shows the agent, their agency, sales in the last year and their rating.
 */
export function ChooseAgents({
    agents,
    max,
    chosen,
    onChange,
    legend,
}: {
    agents: AgentCardData[];
    max: number;
    chosen: number[];
    onChange: (ids: number[]) => void;
    legend: string;
}) {
    const full = chosen.length >= max;
    const toggle = (id: number) => onChange(chosen.includes(id) ? chosen.filter((c) => c !== id) : full ? chosen : [...chosen, id]);

    return (
        <fieldset>
            <legend className="font-semibold">{legend}</legend>
            <p className="text-brand-muted text-sm" aria-live="polite">
                Choose up to {max}. {chosen.length} chosen.
            </p>
            <ul className="mt-3 grid gap-3 sm:grid-cols-2">
                {agents.map((a) => {
                    const on = chosen.includes(a.id);
                    return (
                        <li key={a.id}>
                            <label
                                className={`flex min-h-11 cursor-pointer items-start gap-3 rounded-xl border p-3 ${on ? 'border-brand-green bg-brand-mint' : 'border-brand-line bg-white'} ${!on && full ? 'opacity-60' : ''}`}
                            >
                                <input
                                    type="checkbox"
                                    className="mt-1 size-5 shrink-0"
                                    checked={on}
                                    disabled={!on && full}
                                    onChange={() => toggle(a.id)}
                                    aria-label={`Choose ${a.name}${a.agency ? `, ${a.agency}` : ''}`}
                                />
                                {a.photo ? (
                                    <img src={a.photo} alt="" className="size-12 shrink-0 rounded-full object-cover" />
                                ) : (
                                    <span
                                        className="bg-brand-cream flex size-12 shrink-0 items-center justify-center rounded-full"
                                        aria-hidden="true"
                                    >
                                        <UserRound className="text-brand-muted size-6" />
                                    </span>
                                )}
                                <span className="min-w-0 text-sm">
                                    <span className="flex items-center gap-1 font-semibold">
                                        {a.name}
                                        {a.licence_checked && <BadgeCheck className="text-brand-green size-4" aria-label="Licence checked" />}
                                    </span>
                                    {a.agency && <span className="block">{a.agency}</span>}
                                    <span className="text-brand-muted block">
                                        {a.sold} sold in the last year, {a.for_sale} for sale now
                                    </span>
                                    {a.rating !== null && (
                                        <span className="text-brand-muted flex items-center gap-1">
                                            <Star className="size-3.5" aria-hidden="true" /> {a.rating.toFixed(1)} from {a.reviews}{' '}
                                            {a.reviews === 1 ? 'review' : 'reviews'}
                                        </span>
                                    )}
                                </span>
                            </label>
                        </li>
                    );
                })}
            </ul>
        </fieldset>
    );
}
