import { Link, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Props {
    settings: { enabled: boolean; name: string; greeting: string; lead_user_id: number | null; faq: string };
    team: { id: number; name: string }[];
    credits: { left: number; included: number; used: number };
    chats: { id: string; at: string; name: string | null; outcome: string | null; messages: number; first: string | null }[];
}

const OUTCOMES: Record<string, string> = { booked: 'Booked a time', handed_over: 'Asked for a person', details_left: 'Left details' };
const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

/**
 * The agency's website bot (Sprint 39.3): on the agency site and every agent's own site, it answers
 * from the agency's listings and answers, books calls and appraisals, and hands people to the team.
 */
export default function WebsiteBot({ settings, team, credits, chats }: Props) {
    const form = useForm({
        enabled: settings.enabled,
        name: settings.name,
        greeting: settings.greeting,
        lead_user_id: settings.lead_user_id ? String(settings.lead_user_id) : '',
        faq: settings.faq,
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, lead_user_id: d.lead_user_id === '' ? null : Number(d.lead_user_id) }));
        form.put('/agency/website-bot', { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agency" title="Website assistant">
            <PageHeader
                title="Website assistant"
                description="Answers visitors on your website and your agents’ sites at any hour, books calls and appraisals into the right calendar, and passes people to your team."
                actions={
                    <Link
                        href="/agency/ai-credits"
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                    >
                        AI credits: {credits.left} left
                    </Link>
                }
            />
            <FlashStatus />
            <div className="grid gap-5 xl:grid-cols-[1.3fr_1fr]">
                <SectionCard title="Settings">
                    <form onSubmit={submit} className="space-y-4 text-sm">
                        <label className="flex items-center gap-2 font-medium">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.enabled}
                                onChange={(e) => form.setData('enabled', e.target.checked)}
                            />
                            Show the bot on our website
                        </label>
                        <label className="block font-medium">
                            Bot name
                            <input className={field} maxLength={40} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            <InputError message={form.errors.name} />
                        </label>
                        <label className="block font-medium">
                            First message
                            <textarea
                                className={field}
                                rows={2}
                                maxLength={300}
                                value={form.data.greeting}
                                onChange={(e) => form.setData('greeting', e.target.value)}
                            />
                        </label>
                        <label className="block font-medium">
                            Bookings and hand-overs from the agency site go to
                            <select className={field} value={form.data.lead_user_id} onChange={(e) => form.setData('lead_user_id', e.target.value)}>
                                <option value="">The principal</option>
                                {team.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                            <span className="text-brand-muted text-xs">On an agent’s own site, they always go to that agent.</span>
                        </label>
                        <label className="block font-medium">
                            Your own answers (optional)
                            <textarea
                                className={field}
                                rows={6}
                                maxLength={8000}
                                placeholder={'Q: Do you charge for appraisals?\nA: No, appraisals are free.'}
                                value={form.data.faq}
                                onChange={(e) => form.setData('faq', e.target.value)}
                            />
                            <span className="text-brand-muted text-xs">
                                The bot also knows your homes for sale, your packages and your verified results. It never values a home or gives legal
                                or finance advice.
                            </span>
                        </label>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white disabled:opacity-60"
                        >
                            Save
                        </button>
                    </form>
                </SectionCard>
                <SectionCard title="Recent chats">
                    <p className="text-brand-muted mb-3 text-sm">
                        Each chat uses one AI credit. With none left, the bot still books times and takes details. Bookings and hand-overs arrive in
                        your inbox.
                    </p>
                    {chats.length === 0 ? (
                        <p className="text-sm">No chats yet.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {chats.map((c) => (
                                <li key={c.id} className="py-2">
                                    <p className="font-medium">
                                        {c.name ?? 'Visitor'} · {new Date(c.at).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' })}
                                    </p>
                                    {c.first && <p className="text-brand-muted line-clamp-2">“{c.first}”</p>}
                                    {c.outcome && <p className="text-brand-green text-xs font-semibold">{OUTCOMES[c.outcome] ?? c.outcome}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
