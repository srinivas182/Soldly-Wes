import { router, useForm } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import { type SuburbOption, SuburbPicker } from '@/components/soldly/suburb-picker';
import BackOfficeShell from '@/layouts/back-office-shell';

type Option = { value: string; label: string };

interface BriefForm {
    suburbs: SuburbOption[];
    property_types: string[];
    min_bedrooms: number | null;
    max_price: number | null;
    features: string[];
    finance: string;
    timing: string;
    note: string;
    posted_as: string;
    agent_licence: string;
    agent_licence_state: string;
}

interface Reply {
    id: number;
    kind: 'listing' | 'preview' | 'offmarket';
    from: string;
    text: string | null;
    status: string;
    home: { address: string; price: string; type: string; beds: number | null; url: string | null } | null;
}

interface Brief {
    id: number;
    summary: string;
    status: string;
    waiting_for_licence: boolean;
    expires: string;
    form: BriefForm;
    replies: Reply[];
}

interface BriefsProps {
    briefs: Brief[];
    can_post: boolean;
    has_finance_badge: boolean;
    options: { types: Option[]; finance: Option[]; timing: Option[] };
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';
const states = ['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];
const blank: BriefForm = {
    suburbs: [],
    property_types: [],
    min_bedrooms: null,
    max_price: null,
    features: [],
    finance: 'not_yet',
    timing: '3_months',
    note: '',
    posted_as: 'buyer',
    agent_licence: '',
    agent_licence_state: '',
};
const fetchSuburbs = async (query: string): Promise<SuburbOption[]> => {
    const response = await fetch(`/buyer/suburb-suggestions?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? ((await response.json()) as { data: SuburbOption[] }).data : [];
};

type FormData = Omit<BriefForm, 'suburbs' | 'min_bedrooms' | 'max_price'> & { suburb_ids: number[]; min_bedrooms: string; max_price: string };

function BriefEditor({
    initial,
    id,
    options,
    canPost,
    hasBadge,
    onDone,
}: {
    initial: BriefForm;
    id?: number;
    options: BriefsProps['options'];
    canPost: boolean;
    hasBadge: boolean;
    onDone: () => void;
}) {
    const [suburbs, setSuburbs] = useState(initial.suburbs);
    const form = useForm<FormData>({
        ...initial,
        suburb_ids: initial.suburbs.map((s) => s.id),
        min_bedrooms: initial.min_bedrooms === null ? '' : String(initial.min_bedrooms),
        max_price: initial.max_price === null ? '' : String(initial.max_price),
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onDone };
        if (id) {
            form.put(`/buyer/briefs/${id}`, opts);
        } else {
            form.post('/buyer/briefs', opts);
        }
    };
    const agent = form.data.posted_as === 'agent';

    return (
        <form onSubmit={submit} className="grid gap-4" noValidate>
            <fieldset>
                <legend className="text-sm font-medium">Who is looking?</legend>
                <div className="mt-1 grid gap-2 sm:grid-cols-2">
                    {[
                        { value: 'buyer', label: 'Me, for my own home' },
                        { value: 'agent', label: "I'm a licensed buyer's agent, for a client" },
                    ].map((o) => (
                        <label key={o.value} className="border-brand-line flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm">
                            <input
                                type="radio"
                                name="posted_as"
                                value={o.value}
                                checked={form.data.posted_as === o.value}
                                onChange={() => form.setData('posted_as', o.value)}
                            />
                            {o.label}
                        </label>
                    ))}
                </div>
                <InputError message={form.errors.posted_as} />
            </fieldset>
            {!agent && !canPost && (
                <p className="bg-tone-orange-bg text-tone-orange-fg rounded-xl p-3 text-sm">
                    Confirm your mobile under{' '}
                    <a href="/buyer/ready" className="underline">
                        Ready to buy
                    </a>{' '}
                    first. It keeps briefs real.
                </p>
            )}
            {agent && (
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="text-sm font-medium">
                        Licence number
                        <input className={field} value={form.data.agent_licence} onChange={(e) => form.setData('agent_licence', e.target.value)} />
                        <InputError message={form.errors.agent_licence} />
                    </label>
                    <label className="text-sm font-medium">
                        Licence state
                        <select
                            className={field}
                            value={form.data.agent_licence_state}
                            onChange={(e) => form.setData('agent_licence_state', e.target.value)}
                        >
                            <option value="">Choose</option>
                            {states.map((s) => (
                                <option key={s}>{s}</option>
                            ))}
                        </select>
                        <InputError message={form.errors.agent_licence_state} />
                    </label>
                    <p className="text-brand-muted text-sm sm:col-span-2">We check your licence on the state register before your brief goes live.</p>
                </div>
            )}
            <SuburbPicker
                value={suburbs}
                max={6}
                error={form.errors.suburb_ids}
                fetchSuburbs={fetchSuburbs}
                onChange={(next) => {
                    setSuburbs(next);
                    form.setData(
                        'suburb_ids',
                        next.map((s) => s.id),
                    );
                }}
            />
            <fieldset>
                <legend className="text-sm font-medium">Type of home (leave empty for any)</legend>
                <div className="mt-1 flex flex-wrap gap-2">
                    {options.types.map((t) => {
                        const on = form.data.property_types.includes(t.value);

                        return (
                            <label key={t.value} className="border-brand-line flex min-h-10 items-center gap-2 rounded-full border px-3 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={on}
                                    onChange={() =>
                                        form.setData(
                                            'property_types',
                                            on ? form.data.property_types.filter((v) => v !== t.value) : [...form.data.property_types, t.value],
                                        )
                                    }
                                />
                                {t.label}
                            </label>
                        );
                    })}
                </div>
            </fieldset>
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-medium">
                    Budget, up to ($)
                    <input
                        inputMode="numeric"
                        className={field}
                        value={form.data.max_price}
                        onChange={(e) => form.setData('max_price', e.target.value.replace(/[^0-9]/g, ''))}
                    />
                    <InputError message={form.errors.max_price} />
                </label>
                <label className="text-sm font-medium">
                    Bedrooms, at least
                    <input
                        inputMode="numeric"
                        className={field}
                        value={form.data.min_bedrooms}
                        onChange={(e) => form.setData('min_bedrooms', e.target.value.replace(/[^0-9]/g, ''))}
                    />
                </label>
                <label className="text-sm font-medium">
                    Finance
                    <select className={field} value={form.data.finance} onChange={(e) => form.setData('finance', e.target.value)}>
                        {options.finance
                            .filter((o) => o.value !== 'preapproved' || hasBadge || agent)
                            .map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                    </select>
                    <InputError message={form.errors.finance} />
                </label>
                <label className="text-sm font-medium">
                    When
                    <select className={field} value={form.data.timing} onChange={(e) => form.setData('timing', e.target.value)}>
                        {options.timing.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <label className="text-sm font-medium">
                A short note (optional, no contact details)
                <textarea
                    rows={3}
                    maxLength={500}
                    className={field}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                    placeholder="Quiet street, walk to the beach, room for a home office"
                />
                <InputError message={form.errors.note} />
            </label>
            <div className="flex flex-wrap gap-3">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white disabled:opacity-60"
                >
                    {id ? 'Save changes' : 'Post my brief'}
                </button>
                <button type="button" onClick={onDone} className="min-h-11 rounded-full px-5 underline">
                    Cancel
                </button>
            </div>
        </form>
    );
}

function ReplyCard({ reply }: { reply: Reply }) {
    const [phone, setPhone] = useState('');
    const answered = ['accepted', 'declined', 'reported'].includes(reply.status);
    const what = reply.kind === 'preview' ? 'A home not on the market yet' : reply.kind === 'offmarket' ? 'An off-market home' : 'A home for sale';

    return (
        <li className="border-brand-line rounded-xl border p-4 text-sm">
            <p className="font-semibold">
                {what} from {reply.from.toLowerCase()}
            </p>
            {reply.home && (
                <p>
                    {reply.home.url ? (
                        <a href={reply.home.url} className="underline">
                            {reply.home.address}
                        </a>
                    ) : (
                        reply.home.address
                    )}{' '}
                    · {reply.home.type}
                    {reply.home.beds ? `, ${reply.home.beds} bed` : ''} · {reply.home.price}
                </p>
            )}
            {reply.text && <p className="mt-1 whitespace-pre-line">{reply.text}</p>}
            {answered ? (
                <p className="mt-2">
                    <StatusBadge tone={reply.status === 'accepted' ? 'green' : 'gray'}>
                        {reply.status === 'accepted' ? 'You shared your details' : reply.status === 'reported' ? 'Reported' : 'Not for you'}
                    </StatusBadge>
                </p>
            ) : (
                <div className="mt-3 grid gap-2">
                    <label className="font-medium">
                        Phone to share (optional)
                        <input type="tel" className={field} value={phone} onChange={(e) => setPhone(e.target.value)} />
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => router.post(`/buyer/brief-replies/${reply.id}/accept`, { phone }, { preserveScroll: true })}
                            className="bg-brand-ink min-h-11 rounded-full px-4 font-semibold text-white"
                        >
                            I'm interested: share my details
                        </button>
                        <button
                            type="button"
                            onClick={() => router.post(`/buyer/brief-replies/${reply.id}/decline`, {}, { preserveScroll: true })}
                            className="min-h-11 px-3 underline"
                        >
                            Not for me
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                const reason = window.prompt('What is wrong with this reply?');
                                if (reason) {
                                    router.post(`/buyer/brief-replies/${reply.id}/report`, { reason }, { preserveScroll: true });
                                }
                            }}
                            className="text-tone-red-fg min-h-11 px-3 underline"
                        >
                            Report
                        </button>
                    </div>
                </div>
            )}
        </li>
    );
}

/** The buyer's brief: what they want, and the homes sellers and agencies answer with. */
export default function BuyerBriefs({ briefs, can_post, has_finance_badge, options }: BriefsProps) {
    const [editing, setEditing] = useState<number | 'new' | null>(briefs.length === 0 ? 'new' : null);

    return (
        <BackOfficeShell area="buyer" title="My buyer brief">
            <PageHeader
                title="My buyer brief"
                description="Tell sellers and agencies what you want. They see it without your name or contact details, and answer with homes through SoldSolo."
                actions={
                    editing === null ? (
                        <button
                            type="button"
                            onClick={() => setEditing('new')}
                            className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white"
                        >
                            New brief
                        </button>
                    ) : undefined
                }
            />
            <FlashStatus />
            <div className="grid gap-5">
                {editing === 'new' && (
                    <SectionCard title="New brief">
                        <BriefEditor
                            initial={blank}
                            options={options}
                            canPost={can_post}
                            hasBadge={has_finance_badge}
                            onDone={() => setEditing(null)}
                        />
                    </SectionCard>
                )}
                {briefs.length === 0 && editing === null && (
                    <EmptyState icon={Megaphone} title="No brief yet">
                        Post a brief and hear about homes before they are advertised.
                    </EmptyState>
                )}
                {briefs.map((b) => (
                    <SectionCard key={b.id} title={b.status === 'live' ? 'Your brief' : `Your brief (${b.status})`}>
                        {editing === b.id ? (
                            <BriefEditor
                                initial={b.form}
                                id={b.id}
                                options={options}
                                canPost={can_post}
                                hasBadge={has_finance_badge}
                                onDone={() => setEditing(null)}
                            />
                        ) : (
                            <>
                                <p className="font-medium">{b.summary}</p>
                                {b.form.note && <p className="text-brand-muted mt-1 text-sm">{b.form.note}</p>}
                                <p className="text-brand-muted mt-1 text-sm">
                                    {b.waiting_for_licence ? 'Waiting for us to check your licence. ' : ''}
                                    {b.status === 'expired' ? 'Expired.' : `Live until ${b.expires}.`}
                                </p>
                                <div className="mt-2 flex flex-wrap gap-2 text-sm">
                                    <button type="button" onClick={() => setEditing(b.id)} className="min-h-11 px-2 underline">
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/buyer/briefs/${b.id}/renew`, {}, { preserveScroll: true })}
                                        className="min-h-11 px-2 underline"
                                    >
                                        {b.status === 'live' ? 'Keep it for 90 more days' : 'Make it live again'}
                                    </button>
                                    {b.status === 'live' && (
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/buyer/briefs/${b.id}/pause`, {}, { preserveScroll: true })}
                                            className="min-h-11 px-2 underline"
                                        >
                                            Pause
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => router.delete(`/buyer/briefs/${b.id}`, { preserveScroll: true })}
                                        className="text-tone-red-fg min-h-11 px-2 underline"
                                    >
                                        Delete
                                    </button>
                                </div>
                                <h3 className="mt-4 font-semibold">Homes offered ({b.replies.length})</h3>
                                {b.replies.length === 0 ? (
                                    <p className="text-brand-muted text-sm">No answers yet. We email you when a seller or agency answers.</p>
                                ) : (
                                    <ul className="mt-2 grid gap-3">
                                        {b.replies.map((r) => (
                                            <ReplyCard key={r.id} reply={r} />
                                        ))}
                                    </ul>
                                )}
                            </>
                        )}
                    </SectionCard>
                ))}
            </div>
        </BackOfficeShell>
    );
}
