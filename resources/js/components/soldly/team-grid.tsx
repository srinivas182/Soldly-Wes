import { ArrowRight, Phone, UserRound } from 'lucide-react';

import { ReportButton } from '@/components/soldly/report-button';

export interface TeamMember {
    user_id: number;
    name: string;
    title: string | null;
    phone: string | null;
    licence: string | null;
    photo_url: string | null;
    site?: string | null;
}

/** Team members on a storefront: photo, name, title, phone and licence number. */
export function TeamGrid({ team, reportable = false }: { team: TeamMember[]; reportable?: boolean }) {
    return (
        <ul className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            {team.map((member) => (
                <li key={member.user_id} className="border-brand-line rounded-2xl border bg-white p-5">
                    {member.photo_url ? (
                        <img src={member.photo_url} alt="" className="size-20 rounded-full object-cover" />
                    ) : (
                        <span
                            className="bg-brand-mint text-brand-green inline-flex size-20 items-center justify-center rounded-full"
                            aria-hidden="true"
                        >
                            <UserRound className="size-9" />
                        </span>
                    )}
                    <h3 className="mt-4 text-lg font-semibold">
                        {member.site ? (
                            <a href={member.site} className="underline">
                                {member.name}
                            </a>
                        ) : (
                            member.name
                        )}
                    </h3>
                    {member.title && <p className="text-brand-muted text-sm">{member.title}</p>}
                    {member.phone && (
                        <a href={`tel:${member.phone.replace(/\s/g, '')}`} className="mt-2 inline-flex items-center gap-1.5 text-sm underline">
                            <Phone className="size-4" aria-hidden="true" /> {member.phone}
                        </a>
                    )}
                    {member.licence && <p className="text-brand-muted mt-1 text-xs">Licence {member.licence}</p>}
                    {member.site && (
                        <a
                            href={member.site}
                            className="mt-3 inline-flex min-h-11 items-center gap-1 font-semibold text-[var(--site-primary,currentColor)] hover:underline"
                        >
                            See {member.name.split(' ')[0]}’s profile <ArrowRight className="size-4" aria-hidden="true" />
                        </a>
                    )}
                    {reportable && (
                        <div className="mt-2">
                            <ReportButton url={`/our-team/${member.user_id}/report`} what="profile" />
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
