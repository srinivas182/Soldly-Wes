import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { type ContactPlans, ContactPlansCard } from '@/components/soldly/contact-plans';
import { ContactTimeline, type TimelineItem } from '@/components/soldly/contact-timeline';
import { type LeadBrief, LeadBriefCard } from '@/components/soldly/lead-brief';
import { LogTouch } from '@/components/soldly/log-touch';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { TagsInput } from '@/components/soldly/tags-input';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface AgentContactProps {
    contact: {
        id: number;
        name: string;
        email: string | null;
        mobile: string | null;
        mobile_e164: string | null;
        phone: string | null;
        address: string | null;
        kind: string;
        tags: string[];
        notes: string | null;
        private: boolean;
        mine: boolean;
        agent: string | null;
        opted_out: boolean;
        sms_opted_out: boolean;
    };
    kinds: Record<string, string>;
    outcomes: Record<string, string>;
    consents: { purpose: string; channel: string | null; source: string; given_at: string; withdrawn_at: string | null }[];
    timeline: TimelineItem[];
    plans?: ContactPlans;
    engagement?: { score: number; reasons: string[] };
    brief?: LeadBrief | null;
    emails?: { id: number; subject: string; sent_at: string; private: boolean }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';

function day(iso: string): string {
    return new Date(iso).toLocaleDateString('en-AU', { dateStyle: 'medium' });
}

/** One contact for an agent: call, text or email in a tap, what happened, and every touch so far (Sprint 33.1). */
export default function AgentContact({ contact, kinds, outcomes, consents, timeline, plans, engagement, emails = [], brief }: AgentContactProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        name: contact.name,
        email: contact.email ?? '',
        mobile: contact.mobile ?? '',
        phone: contact.phone ?? '',
        address: contact.address ?? '',
        kind: contact.kind,
        tags: contact.tags,
        notes: contact.notes ?? '',
        private: contact.private,
    });
    const marketing = consents.some((c) => c.purpose === 'marketing' && c.withdrawn_at === null) && !contact.opted_out;

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.patch(`/agent/contacts/${contact.id}`, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agent" title={contact.name}>
            <PageHeader
                title={contact.name}
                description={[
                    kinds[contact.kind] ?? contact.kind,
                    contact.mine ? 'Yours' : contact.agent ? `Looked after by ${contact.agent}` : 'Shared with the team',
                    contact.private ? 'Private' : null,
                ]
                    .filter(Boolean)
                    .join(' · ')}
                actions={
                    <Link
                        href={`/agent/pipeline?contact=${contact.id}`}
                        className="border-brand-line rounded-xl border bg-white px-4 py-2 text-sm font-semibold"
                    >
                        Make a seller prospect
                    </Link>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}

            <div className="grid gap-5 xl:grid-cols-[1fr_1.2fr]">
                <div className="grid content-start gap-5">
                    <SectionCard title="Get in touch">
                        <LogTouch
                            base={`/agent/contacts/${contact.id}`}
                            name={contact.name}
                            mobile={contact.mobile_e164}
                            email={contact.email}
                            outcomes={outcomes}
                            canText={!contact.sms_opted_out}
                        />
                        <p className="text-brand-muted mt-3 text-xs">
                            {marketing
                                ? 'Agreed to receive marketing.'
                                : contact.opted_out
                                  ? 'Opted out of marketing: service messages and replies only.'
                                  : 'No marketing consent: service messages and replies only.'}
                            {contact.sms_opted_out && ' Replied STOP to texts.'}
                        </p>
                    </SectionCard>

                    <SectionCard title="Details">
                        <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
                            <label className="text-sm font-medium">
                                Name
                                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            </label>
                            <label className="text-sm font-medium">
                                Type
                                <select className={field} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                    {Object.entries(kinds).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-sm font-medium">
                                Mobile
                                <input
                                    type="tel"
                                    className={field}
                                    value={form.data.mobile}
                                    onChange={(e) => form.setData('mobile', e.target.value)}
                                />
                                <InputError message={form.errors.mobile} />
                            </label>
                            <label className="text-sm font-medium">
                                Email
                                <input
                                    type="email"
                                    className={field}
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <InputError message={form.errors.email} />
                            </label>
                            <label className="text-sm font-medium">
                                Other phone
                                <input type="tel" className={field} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                            </label>
                            <label className="text-sm font-medium">
                                Address
                                <input className={field} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                            </label>
                            <div className="text-sm font-medium sm:col-span-2">
                                <label htmlFor="contact-tags">Tags</label>
                                <TagsInput id="contact-tags" className={field} value={form.data.tags} onChange={(t) => form.setData('tags', t)} />
                            </div>
                            <label className="text-sm font-medium sm:col-span-2">
                                Notes
                                <textarea
                                    rows={3}
                                    className={field}
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                />
                            </label>
                            {contact.mine && (
                                <label className="flex items-start gap-2 text-sm sm:col-span-2">
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        checked={form.data.private}
                                        onChange={(e) => form.setData('private', e.target.checked)}
                                    />
                                    Private (only you and your principal see them)
                                </label>
                            )}
                            <div>
                                <button type="submit" className={button} disabled={form.processing}>
                                    Save
                                </button>
                            </div>
                        </form>
                    </SectionCard>

                    {consents.length > 0 && (
                        <SectionCard title="Consent record">
                            <ul className="text-sm">
                                {consents.map((c, i) => (
                                    <li key={i}>
                                        {day(c.given_at)}: {c.channel ? `${c.channel} ` : ''}
                                        {c.purpose}, {c.source}
                                        {c.withdrawn_at && ` (withdrawn ${day(c.withdrawn_at)})`}
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}
                    {engagement && engagement.score > 0 && (
                        <SectionCard title="Interest">
                            <p className="text-sm">
                                Engagement score {engagement.score}
                                {engagement.reasons.length > 0 ? `: in the last 30 days they ${engagement.reasons.join(', ')}.` : '.'}
                            </p>
                        </SectionCard>
                    )}
                    {brief && <LeadBriefCard brief={brief} />}
                    {plans && <ContactPlansCard area="agent" contactId={contact.id} plans={plans} />}
                    {emails.length > 0 && (
                        <SectionCard title="Your emails with them">
                            <ul className="grid gap-2 text-sm">
                                {emails.map((e) => (
                                    <li key={e.id} className="flex flex-wrap items-center justify-between gap-2">
                                        <span>
                                            {e.subject}{' '}
                                            <span className="text-brand-muted">
                                                {new Date(e.sent_at).toLocaleDateString('en-AU', { dateStyle: 'medium' })}
                                            </span>
                                        </span>
                                        <label className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                checked={e.private}
                                                onChange={(ev) =>
                                                    router.post(
                                                        `/contact-emails/${e.id}/private`,
                                                        { private: ev.target.checked },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            />
                                            Private
                                        </label>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-brand-muted mt-2 text-xs">A private thread shows only to you.</p>
                        </SectionCard>
                    )}
                </div>

                <SectionCard title="Timeline">
                    <ContactTimeline items={timeline} />
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
