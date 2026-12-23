import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type SuburbOption, SuburbPicker } from '@/components/soldly/suburb-picker';
import { TeamTabs } from '@/components/soldly/team-tabs';
import { FilterTabs, Initials, Pill, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

interface AgentRow {
    user_id: number;
    name: string;
    office_id: number | null;
    suburbs: SuburbOption[];
    property_types: string[];
    working: boolean;
    away_until: string | null;
    cover_user_id: number | null;
    lead_cap: number | null;
    available: boolean;
}

interface RuleRow {
    id?: number;
    name: string;
    sources: string[];
    property_types: string[];
    suburbs: SuburbOption[];
    min_price: number | null;
    max_price: number | null;
    user_ids: number[];
    active: boolean;
}

interface Stat {
    label: string;
    leads: number;
    median_minutes: number | null;
    moved: number;
}

interface RoutingProps {
    agents: AgentRow[];
    rules: RuleRow[];
    offices: { id: number; name: string }[];
    sources: Record<string, string>;
    property_types: Record<string, string>;
    reply_minutes: number;
    recent: {
        id: number;
        type: string;
        lead_id: number;
        source: string;
        agent: string;
        rule: string;
        reason: string;
        assigned: string;
        state: string;
    }[];
    by_source: Stat[];
    by_agent: Stat[];
    /** Appraisal requests sent to the agency on the main site (Sprint 29.6). */
    appraisal_sharing: { mode: string; agent_id: number | null; options: Record<string, string> };
    can_edit: boolean;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

function Checks({
    options,
    value,
    onChange,
    legend,
}: {
    options: Record<string, string>;
    value: string[];
    onChange: (v: string[]) => void;
    legend: string;
}) {
    return (
        <fieldset className="text-sm">
            <legend className="font-medium">{legend}</legend>
            <div className="mt-1 flex flex-wrap gap-3">
                {Object.entries(options).map(([k, label]) => (
                    <label key={k} className="flex items-center gap-1">
                        <input
                            type="checkbox"
                            checked={value.includes(k)}
                            onChange={(e) => onChange(e.target.checked ? [...value, k] : value.filter((x) => x !== k))}
                        />
                        {label}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

function AgentForm({
    agent,
    agents,
    offices,
    types,
    canEdit,
}: {
    agent: AgentRow;
    agents: AgentRow[];
    offices: RoutingProps['offices'];
    types: Record<string, string>;
    canEdit: boolean;
}) {
    const [suburbs, setSuburbs] = useState<SuburbOption[]>(agent.suburbs);
    const form = useForm({
        office_id: agent.office_id ? String(agent.office_id) : '',
        property_types: agent.property_types,
        working: agent.working,
        away_until: agent.away_until ?? '',
        cover_user_id: agent.cover_user_id ? String(agent.cover_user_id) : '',
        lead_cap: agent.lead_cap ? String(agent.lead_cap) : '',
    });

    return (
        <details className="border-brand-line group rounded-xl border bg-white p-3">
            <summary className="flex cursor-pointer list-none flex-wrap items-center gap-3">
                <Initials name={agent.name} />
                <span className="min-w-40 font-semibold">{agent.name}</span>
                <Pill tone={agent.available ? 'green' : 'amber'}>{agent.available ? 'Taking leads' : 'Away'}</Pill>
                <span className="text-brand-muted min-w-0 flex-1 truncate text-sm">
                    {agent.suburbs.length === 0
                        ? 'No suburbs yet'
                        : `${agent.suburbs
                              .slice(0, 3)
                              .map((x) => x.label)
                              .join(', ')}${agent.suburbs.length > 3 ? ` and ${agent.suburbs.length - 3} more` : ''}`}
                    {agent.lead_cap ? ` · at most ${agent.lead_cap} unanswered` : ''}
                </span>
                <span className="text-brand-green text-sm font-semibold group-open:hidden">Edit</span>
                <span className="text-brand-green hidden text-sm font-semibold group-open:inline">Close</span>
            </summary>
            <form
                className="mt-3 grid gap-3 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({
                        ...d,
                        office_id: d.office_id || null,
                        away_until: d.away_until || null,
                        cover_user_id: d.cover_user_id || null,
                        lead_cap: d.lead_cap || null,
                        suburb_ids: suburbs.map((s) => s.id),
                    }));
                    form.put(`/agency/team/routing/agents/${agent.user_id}`, { preserveScroll: true });
                }}
            >
                <fieldset disabled={!canEdit} className="contents">
                    <label className="text-sm font-medium">
                        Office
                        <select className={input} value={form.data.office_id} onChange={(e) => form.setData('office_id', e.target.value)}>
                            <option value="">Any office</option>
                            {offices.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm font-medium">
                        Most unanswered leads at once (optional)
                        <input
                            className={input}
                            inputMode="numeric"
                            value={form.data.lead_cap}
                            onChange={(e) => form.setData('lead_cap', e.target.value)}
                        />
                    </label>
                    <div className="sm:col-span-2">
                        <p className="text-sm font-medium">Territory</p>
                        <SuburbPicker value={suburbs} onChange={setSuburbs} max={200} />
                    </div>
                    <div className="sm:col-span-2">
                        <Checks
                            legend="Property types (none ticked means all)"
                            options={types}
                            value={form.data.property_types}
                            onChange={(v) => form.setData('property_types', v)}
                        />
                    </div>
                    <label className="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" checked={form.data.working} onChange={(e) => form.setData('working', e.target.checked)} />
                        Taking leads
                    </label>
                    <label className="text-sm font-medium">
                        Away until
                        <input
                            type="date"
                            className={input}
                            value={form.data.away_until}
                            onChange={(e) => form.setData('away_until', e.target.value)}
                        />
                    </label>
                    <label className="text-sm font-medium">
                        Covered by
                        <select className={input} value={form.data.cover_user_id} onChange={(e) => form.setData('cover_user_id', e.target.value)}>
                            <option value="">The rest of the team</option>
                            {agents
                                .filter((a) => a.user_id !== agent.user_id)
                                .map((a) => (
                                    <option key={a.user_id} value={a.user_id}>
                                        {a.name}
                                    </option>
                                ))}
                        </select>
                    </label>
                    {canEdit && (
                        <div className="sm:col-span-2">
                            <button type="submit" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                                Save {agent.name}
                            </button>
                        </div>
                    )}
                </fieldset>
            </form>
        </details>
    );
}

function Rules({
    initial,
    agents,
    sources,
    types,
    canEdit,
}: {
    initial: RuleRow[];
    agents: AgentRow[];
    sources: Record<string, string>;
    types: Record<string, string>;
    canEdit: boolean;
}) {
    const [rules, setRules] = useState<RuleRow[]>(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const update = (i: number, patch: Partial<RuleRow>) => setRules(rules.map((r, n) => (n === i ? { ...r, ...patch } : r)));
    const move = (i: number, by: number) => {
        const next = [...rules];
        const [r] = next.splice(i, 1);
        next.splice(i + by, 0, r);
        setRules(next);
    };
    const save = () =>
        router.put(
            '/agency/team/routing/rules',
            { rules: rules.map((r) => ({ ...r, suburb_ids: r.suburbs.map((s) => s.id), suburbs: undefined })) },
            { preserveScroll: true, onError: (e) => setErrors(e) },
        );

    return (
        <div className="grid gap-3">
            <p className="text-sm">
                Rules are checked from the top. The listing's own agent always gets enquiries about their listing first; after the rules, leads go to
                whoever covers the suburb, then in turn to whoever is working.
            </p>
            {rules.map((r, i) => (
                <fieldset key={i} disabled={!canEdit} className="border-brand-line grid gap-3 rounded-xl border p-3">
                    <legend className="px-1 font-semibold">Rule {i + 1}</legend>
                    <label className="text-sm font-medium">
                        Name
                        <input className={input} value={r.name} maxLength={80} onChange={(e) => update(i, { name: e.target.value })} />
                        <InputError message={errors[`rules.${i}.name`]} />
                    </label>
                    <Checks
                        legend="Lead sources (none ticked means all)"
                        options={sources}
                        value={r.sources}
                        onChange={(v) => update(i, { sources: v })}
                    />
                    <Checks
                        legend="Property types (none ticked means all)"
                        options={types}
                        value={r.property_types}
                        onChange={(v) => update(i, { property_types: v })}
                    />
                    <div>
                        <p className="text-sm font-medium">Suburbs (none means all)</p>
                        <SuburbPicker value={r.suburbs} onChange={(v) => update(i, { suburbs: v })} max={200} />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <label className="text-sm font-medium">
                            From price ($)
                            <input
                                className={input}
                                inputMode="numeric"
                                value={r.min_price ?? ''}
                                onChange={(e) => update(i, { min_price: e.target.value ? Number(e.target.value) : null })}
                            />
                        </label>
                        <label className="text-sm font-medium">
                            To price ($)
                            <input
                                className={input}
                                inputMode="numeric"
                                value={r.max_price ?? ''}
                                onChange={(e) => update(i, { max_price: e.target.value ? Number(e.target.value) : null })}
                            />
                        </label>
                    </div>
                    <fieldset className="text-sm">
                        <legend className="font-medium">Who gets them (more than one take turns)</legend>
                        <div className="mt-1 flex flex-wrap gap-3">
                            {agents.map((a) => (
                                <label key={a.user_id} className="flex items-center gap-1">
                                    <input
                                        type="checkbox"
                                        checked={r.user_ids.includes(a.user_id)}
                                        onChange={(e) =>
                                            update(i, {
                                                user_ids: e.target.checked ? [...r.user_ids, a.user_id] : r.user_ids.filter((x) => x !== a.user_id),
                                            })
                                        }
                                    />
                                    {a.name}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors[`rules.${i}.user_ids`]} />
                    </fieldset>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={r.active} onChange={(e) => update(i, { active: e.target.checked })} />
                        On
                    </label>
                    {canEdit && (
                        <div className="flex flex-wrap gap-3 text-sm">
                            {i > 0 && (
                                <button type="button" className="underline" onClick={() => move(i, -1)}>
                                    Move up
                                </button>
                            )}
                            {i < rules.length - 1 && (
                                <button type="button" className="underline" onClick={() => move(i, 1)}>
                                    Move down
                                </button>
                            )}
                            <button type="button" className="underline" onClick={() => setRules(rules.filter((_, n) => n !== i))}>
                                Remove
                            </button>
                        </div>
                    )}
                </fieldset>
            ))}
            {canEdit && (
                <div className="flex flex-wrap gap-3">
                    <button
                        type="button"
                        className="border-brand-line rounded-xl border px-4 py-2"
                        onClick={() =>
                            setRules([
                                ...rules,
                                {
                                    name: '',
                                    sources: [],
                                    property_types: [],
                                    suburbs: [],
                                    min_price: null,
                                    max_price: null,
                                    user_ids: [],
                                    active: true,
                                },
                            ])
                        }
                    >
                        Add a rule
                    </button>
                    <button type="button" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white" onClick={save}>
                        Save the rules
                    </button>
                </div>
            )}
        </div>
    );
}

function Tester({ sources, types }: { sources: Record<string, string>; types: Record<string, string> }) {
    const [source, setSource] = useState(Object.keys(sources)[0] ?? 'storefront');
    const [suburb, setSuburb] = useState<SuburbOption[]>([]);
    const [type, setType] = useState('');
    const [price, setPrice] = useState('');
    const [answer, setAnswer] = useState<{ agent: string | null; reason: string; rule?: string } | null>(null);
    const run = async () => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const response = await fetch('/agency/team/routing/test', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ source, suburb_id: suburb[0]?.id ?? null, property_type: type || null, price: price ? Number(price) : null }),
        });
        setAnswer(response.ok ? await response.json() : { agent: null, reason: 'Check the details and try again.' });
    };

    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <label className="text-sm font-medium">
                Source
                <select className={input} value={source} onChange={(e) => setSource(e.target.value)}>
                    {Object.entries(sources).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label className="text-sm font-medium">
                Property type
                <select className={input} value={type} onChange={(e) => setType(e.target.value)}>
                    <option value="">Not known</option>
                    {Object.entries(types).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <div>
                <p className="text-sm font-medium">Suburb</p>
                <SuburbPicker value={suburb} onChange={setSuburb} max={1} />
            </div>
            <label className="text-sm font-medium">
                Price ($)
                <input className={input} inputMode="numeric" value={price} onChange={(e) => setPrice(e.target.value)} />
            </label>
            <div className="sm:col-span-2">
                <button type="button" className="border-brand-line rounded-xl border px-4 py-2" onClick={run}>
                    Who would get it?
                </button>
                {answer && (
                    <p role="status" className="bg-brand-mint mt-3 rounded-xl p-3 text-sm">
                        {answer.agent ? (
                            <>
                                <strong>{answer.agent}</strong>: {answer.reason}.
                            </>
                        ) : (
                            answer.reason
                        )}
                    </p>
                )}
            </div>
        </div>
    );
}

function StatTable({ rows, caption }: { rows: Stat[]; caption: string }) {
    return (
        <table className="w-full text-left text-sm">
            <caption className="pb-2 text-left font-medium">{caption}</caption>
            <thead>
                <tr>
                    <th className="py-1">Who or where</th>
                    <th>Leads</th>
                    <th>Usual first reply</th>
                    <th>Moved on</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((r) => (
                    <tr key={r.label} className="border-brand-line border-t">
                        <td className="py-1">{r.label}</td>
                        <td>{r.leads}</td>
                        <td>{r.median_minutes === null ? 'No replies yet' : `${r.median_minutes} min`}</td>
                        <td>{r.moved}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/** How appraisal requests sent to the agency (not a named agent) are shared (Sprint 29.6). */
function AppraisalSharing({ initial, agents, canEdit }: { initial: RoutingProps['appraisal_sharing']; agents: AgentRow[]; canEdit: boolean }) {
    const form = useForm({ mode: initial.mode, agent_id: initial.agent_id ? String(initial.agent_id) : '' });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put('/agency/team/routing/appraisals', { preserveScroll: true });
            }}
            className="space-y-3"
        >
            <p className="text-brand-muted text-sm">
                When an owner on the main site asks your agency for an appraisal without picking an agent. Requests to a named agent always go to that
                agent.
            </p>
            <fieldset className="space-y-2" disabled={!canEdit}>
                <legend className="sr-only">How requests are shared</legend>
                {Object.entries(initial.options).map(([key, label]) => (
                    <label key={key} className="flex items-start gap-2 text-sm">
                        <input
                            type="radio"
                            name="mode"
                            className="mt-0.5 size-4"
                            checked={form.data.mode === key}
                            onChange={() => form.setData('mode', key)}
                        />
                        <span>{label}</span>
                    </label>
                ))}
            </fieldset>
            {form.data.mode === 'named' && (
                <label className="block text-sm font-medium">
                    Agent who gets them
                    <select
                        className="border-brand-line mt-1 block w-full max-w-xs rounded-xl border bg-white px-3 py-2"
                        value={form.data.agent_id}
                        disabled={!canEdit}
                        onChange={(e) => form.setData('agent_id', e.target.value)}
                    >
                        <option value="">Choose…</option>
                        {agents.map((a) => (
                            <option key={a.user_id} value={a.user_id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                    {errors.agent_id && <span className="mt-1 block text-red-700">{errors.agent_id}</span>}
                </label>
            )}
            {form.data.mode === 'claim' && (
                <p className="text-brand-muted text-sm">
                    Every agent is emailed. If nobody claims it within your reply time, your lead rules choose an agent.
                </p>
            )}
            {canEdit && (
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                >
                    Save
                </button>
            )}
        </form>
    );
}

type Section = 'agents' | 'rules' | 'test' | 'recent' | 'report' | 'appraisal';

/** Lead routing: agents, rules, a tester, recent leads and reports. */
export default function Routing({
    agents,
    rules,
    offices,
    sources,
    property_types,
    reply_minutes,
    recent,
    by_source,
    by_agent,
    can_edit,
    appraisal_sharing,
}: RoutingProps) {
    // Sprint 57.3 (owner, 23 Dec 2026): one part at a time, with the numbers above, instead of one long page.
    const [section, setSection] = useState<Section>('agents');
    return (
        <BackOfficeShell area="agency" title="Lead routing">
            <PageHeader
                title="Lead routing"
                description={`Every enquiry and seller lead goes to one agent, who has ${reply_minutes} business minutes to reply before it moves to the next agent and the principal is told.`}
            />
            <TeamTabs current="Lead routing" />
            <FlashStatus />
            <StatStrip
                stats={[
                    { label: 'Agents taking leads', value: agents.filter((x) => x.available).length },
                    { label: 'Rules', value: rules.length },
                    { label: 'Leads in the last 30 days', value: recent.length },
                    { label: 'Time to reply', value: `${reply_minutes} min` },
                ]}
            />
            <div className="mb-4">
                <FilterTabs<Section>
                    label="Lead routing"
                    value={section}
                    onChange={setSection}
                    tabs={[
                        { key: 'agents', label: 'Agents' },
                        { key: 'rules', label: 'Rules' },
                        { key: 'test', label: 'Test the rules' },
                        { key: 'recent', label: 'Recent leads' },
                        { key: 'report', label: 'Last 30 days' },
                        { key: 'appraisal', label: 'Appraisal requests' },
                    ]}
                />
            </div>
            {section === 'agents' && (
                <SectionCard title="Agents">
                    <div className="grid gap-3">
                        {agents.map((a) => (
                            <AgentForm key={a.user_id} agent={a} agents={agents} offices={offices} types={property_types} canEdit={can_edit} />
                        ))}
                    </div>
                </SectionCard>
            )}
            {section === 'rules' && (
                <SectionCard title="Rules">
                    <Rules initial={rules} agents={agents} sources={sources} types={property_types} canEdit={can_edit} />
                </SectionCard>
            )}
            {section === 'test' && (
                <SectionCard title="Test the rules">
                    <Tester sources={sources} types={property_types} />
                </SectionCard>
            )}
            {section === 'recent' && (
                <SectionCard title="Recent leads">
                    {recent.length === 0 ? (
                        <p className="text-brand-muted text-sm">No leads in the last 30 days.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {recent.map((r) => (
                                <li key={r.id} className="py-2">
                                    <span className="font-medium">{r.agent}</span> · {r.source} · {r.assigned} · {r.state}
                                    <p className="text-brand-muted">
                                        {r.rule}: {r.reason}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            )}
            {section === 'report' && (
                <SectionCard title="Last 30 days">
                    <div className="grid gap-6">
                        <StatTable rows={by_source} caption="By source" />
                        <StatTable rows={by_agent} caption="By agent" />
                    </div>
                </SectionCard>
            )}
            {section === 'appraisal' && (
                <SectionCard title="Appraisal requests sent to the agency">
                    <AppraisalSharing initial={appraisal_sharing} agents={agents} canEdit={can_edit} />
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
