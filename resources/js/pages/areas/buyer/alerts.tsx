import { router, useForm } from '@inertiajs/react';
import { Bell, BellOff, Smartphone } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import { type SuburbOption, SuburbPicker } from '@/components/soldly/suburb-picker';
import BackOfficeShell from '@/layouts/back-office-shell';
import { enablePush } from '@/lib/push';

type Option = { value: string; label: string };

interface SearchForm {
    name: string;
    suburbs: SuburbOption[];
    radius_km: number | null;
    property_types: string[];
    min_price: number | null;
    max_price: number | null;
    min_bedrooms: number | null;
    min_bathrooms: number | null;
    min_car_spaces: number | null;
    min_land_m2: number | null;
    features: string[];
    keywords: string;
    sale_methods: string[];
    private_only: boolean;
    frequency: string;
    channels: string[];
}

interface SearchRow {
    id: number;
    label: string;
    summary: string;
    live: boolean;
    confirmed: boolean;
    form: SearchForm;
}

interface AlertsProps {
    searches: SearchRow[];
    options: { types: Option[]; features: Option[]; sale_methods: Option[]; max_radius: number };
    push: { key: string | null; devices: number };
    ai?: boolean;
    emails_stopped: boolean;
}

type FormData = Omit<
    SearchForm,
    'suburbs' | 'radius_km' | 'min_price' | 'max_price' | 'min_bedrooms' | 'min_bathrooms' | 'min_car_spaces' | 'min_land_m2'
> & {
    suburb_ids: number[];
    radius_km: string;
    min_price: string;
    max_price: string;
    min_bedrooms: string;
    min_bathrooms: string;
    min_car_spaces: string;
    min_land_m2: string;
};

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';
const frequencies: Option[] = [
    { value: 'instant', label: 'Straight away' },
    { value: 'daily', label: 'Once a day' },
    { value: 'weekly', label: 'Once a week' },
    { value: 'off', label: 'Paused' },
];
const str = (v: number | null) => (v === null ? '' : String(v));

const blank: SearchForm = {
    name: '',
    suburbs: [],
    radius_km: null,
    property_types: [],
    min_price: null,
    max_price: null,
    min_bedrooms: null,
    min_bathrooms: null,
    min_car_spaces: null,
    min_land_m2: null,
    features: [],
    keywords: '',
    sale_methods: [],
    private_only: false,
    frequency: 'instant',
    channels: ['email'],
};

const fetchSuburbs = async (query: string): Promise<SuburbOption[]> => {
    const response = await fetch(`/buyer/suburb-suggestions?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? ((await response.json()) as { data: SuburbOption[] }).data : [];
};

function Checks({ legend, options, value, onChange }: { legend: string; options: Option[]; value: string[]; onChange: (v: string[]) => void }) {
    return (
        <fieldset>
            <legend className="text-sm font-medium">{legend}</legend>
            <div className="mt-1 flex flex-wrap gap-2">
                {options.map((o) => {
                    const on = value.includes(o.value);

                    return (
                        <label
                            key={o.value}
                            className={`flex min-h-10 cursor-pointer items-center gap-2 rounded-full border px-3 text-sm ${on ? 'border-brand-ink bg-brand-cream' : 'border-brand-line'}`}
                        >
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={on}
                                onChange={() => onChange(on ? value.filter((v) => v !== o.value) : [...value, o.value])}
                            />
                            {o.label}
                        </label>
                    );
                })}
            </div>
        </fieldset>
    );
}

/**
 * "Must have" in groups (Sprint 71.1): the features under socialrealestate.ai's headings, folded away until opened,
 * with what is already chosen named in the summary.
 */
function MustHave({ options, value, onChange }: { options: (Option & { group?: string })[]; value: string[]; onChange: (v: string[]) => void }) {
    const groups = new Map<string, Option[]>();
    for (const o of options) groups.set(o.group ?? 'Features', [...(groups.get(o.group ?? 'Features') ?? []), o]);
    const chosen = options.filter((o) => value.includes(o.value)).map((o) => o.label);

    return (
        <details className="border-brand-line rounded-xl border p-3" open={chosen.length > 0}>
            <summary className="cursor-pointer text-sm font-medium">Must have{chosen.length > 0 ? `: ${chosen.join(', ')}` : ' (optional)'}</summary>
            <div className="mt-3 space-y-4">
                {[...groups.entries()].map(([group, list]) => (
                    <Checks key={group} legend={group} options={list} value={value} onChange={onChange} />
                ))}
            </div>
        </details>
    );
}

const csrf = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

function SearchEditor({
    initial,
    options,
    pushReady,
    id,
    ai = false,
    onDone,
}: {
    initial: SearchForm;
    options: AlertsProps['options'];
    pushReady: boolean;
    id?: number;
    ai?: boolean;
    onDone: () => void;
}) {
    const [suburbs, setSuburbs] = useState<SuburbOption[]>(initial.suburbs);
    const [words, setWords] = useState('');
    const [reading, setReading] = useState(false);
    const [aiNote, setAiNote] = useState<string | null>(null);
    const form = useForm<FormData>({
        name: initial.name,
        suburb_ids: initial.suburbs.map((s) => s.id),
        radius_km: str(initial.radius_km),
        property_types: initial.property_types,
        min_price: str(initial.min_price),
        max_price: str(initial.max_price),
        min_bedrooms: str(initial.min_bedrooms),
        min_bathrooms: str(initial.min_bathrooms),
        min_car_spaces: str(initial.min_car_spaces),
        min_land_m2: str(initial.min_land_m2),
        features: initial.features,
        keywords: initial.keywords,
        sale_methods: initial.sale_methods,
        private_only: initial.private_only,
        frequency: initial.frequency,
        channels: initial.channels,
    });
    // "Describe what you want": AI fills the form; the buyer checks it before saving.
    const describe = async () => {
        setReading(true);
        setAiNote(null);
        try {
            const response = await fetch('/buyer/alerts/understand', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
                body: JSON.stringify({ words }),
            });
            if (!response.ok) {
                throw new Error();
            }
            const { criteria } = (await response.json()) as {
                criteria: Omit<SearchForm, 'name' | 'radius_km' | 'min_land_m2' | 'sale_methods' | 'private_only' | 'frequency' | 'channels'>;
            };
            if (criteria.suburbs.length > 0) {
                setSuburbs(criteria.suburbs);
            }
            form.setData((d) => ({
                ...d,
                suburb_ids: criteria.suburbs.length > 0 ? criteria.suburbs.map((s) => s.id) : d.suburb_ids,
                property_types: criteria.property_types,
                min_price: str(criteria.min_price),
                max_price: str(criteria.max_price),
                min_bedrooms: str(criteria.min_bedrooms),
                min_bathrooms: str(criteria.min_bathrooms),
                min_car_spaces: str(criteria.min_car_spaces),
                features: criteria.features,
                keywords: criteria.keywords,
            }));
            setAiNote('We filled in the search from your words. Check it, change anything, then save.');
        } catch {
            setAiNote('We could not read that just now. Fill in the search below instead.');
        } finally {
            setReading(false);
        }
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: onDone };
        if (id) {
            form.put(`/buyer/alerts/${id}`, done);
        } else {
            form.post('/buyer/alerts', done);
        }
    };
    const number = (key: keyof FormData, label: string, max?: number) => (
        <label className="text-sm font-medium">
            {label}
            <input
                inputMode="numeric"
                className={field}
                value={form.data[key] as string}
                max={max}
                onChange={(e) => form.setData(key, e.target.value.replace(/[^0-9]/g, '') as never)}
            />
            <InputError message={form.errors[key]} />
        </label>
    );

    return (
        <form onSubmit={submit} className="grid gap-4" noValidate>
            {ai && !id && (
                <div className="bg-brand-mint grid gap-2 rounded-xl p-3">
                    <label className="text-sm font-medium">
                        Describe what you want, in your own words
                        <textarea
                            rows={2}
                            maxLength={600}
                            className={field}
                            value={words}
                            onChange={(e) => setWords(e.target.value)}
                            placeholder="3 bed house near the beach in Manly or Freshwater, under $2.5m, with a pool"
                        />
                    </label>
                    <button
                        type="button"
                        onClick={describe}
                        disabled={reading || words.trim().length < 5}
                        className="border-brand-ink min-h-11 justify-self-start rounded-full border bg-white px-4 text-sm font-semibold disabled:opacity-60"
                    >
                        {reading ? 'Reading…' : 'Fill in the search for me'}
                    </button>
                    {aiNote && (
                        <p role="status" className="text-sm">
                            {aiNote}
                        </p>
                    )}
                </div>
            )}
            <label className="text-sm font-medium">
                Name (optional)
                <input
                    className={field}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    placeholder="Family home near the beach"
                />
            </label>
            <SuburbPicker
                value={suburbs}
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
            <label className="text-sm font-medium">
                Also search around these suburbs
                <select className={field} value={form.data.radius_km} onChange={(e) => form.setData('radius_km', e.target.value)}>
                    <option value="">Just these suburbs (and close neighbours)</option>
                    {[2, 5, 10, 20, options.max_radius].map((km) => (
                        <option key={km} value={km}>
                            Within {km} km
                        </option>
                    ))}
                </select>
            </label>
            <Checks
                legend="Type of home (leave empty for any)"
                options={options.types}
                value={form.data.property_types}
                onChange={(v) => form.setData('property_types', v)}
            />
            <div className="grid gap-3 sm:grid-cols-2">
                {number('min_price', 'Lowest price ($)')}
                {number('max_price', 'Highest price ($)')}
                {number('min_bedrooms', 'Bedrooms, at least', 10)}
                {number('min_bathrooms', 'Bathrooms, at least', 10)}
                {number('min_car_spaces', 'Car spaces, at least', 10)}
                {number('min_land_m2', 'Land, at least (m²)')}
            </div>
            <MustHave options={options.features} value={form.data.features} onChange={(v) => form.setData('features', v)} />
            <label className="text-sm font-medium">
                Words to look for (comma between each)
                <input
                    className={field}
                    value={form.data.keywords}
                    onChange={(e) => form.setData('keywords', e.target.value)}
                    placeholder="walk to beach, quiet street"
                />
                <InputError message={form.errors.keywords} />
            </label>
            <Checks
                legend="Sale method (leave empty for any)"
                options={options.sale_methods}
                value={form.data.sale_methods}
                onChange={(v) => form.setData('sale_methods', v)}
            />
            <label className="flex min-h-11 items-center gap-3 text-sm">
                <input
                    type="checkbox"
                    className="size-5"
                    checked={form.data.private_only}
                    onChange={(e) => form.setData('private_only', e.target.checked)}
                />
                Private sales only (no agents)
            </label>
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-medium">
                    How often
                    <select className={field} value={form.data.frequency} onChange={(e) => form.setData('frequency', e.target.value)}>
                        {frequencies.map((f) => (
                            <option key={f.value} value={f.value}>
                                {f.label}
                            </option>
                        ))}
                    </select>
                </label>
                <Checks
                    legend="How"
                    options={[{ value: 'email', label: 'Email' }, ...(pushReady ? [{ value: 'push', label: 'Phone notification' }] : [])]}
                    value={form.data.channels}
                    onChange={(v) => form.setData('channels', v)}
                />
            </div>
            <InputError message={form.errors.channels} />
            <div className="flex flex-wrap gap-3">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white disabled:opacity-60"
                >
                    {id ? 'Save changes' : 'Save this search'}
                </button>
                <button type="button" onClick={onDone} className="min-h-11 rounded-full px-5 underline">
                    Cancel
                </button>
            </div>
        </form>
    );
}

/** The buyer's saved searches and alerts, and phone notifications for this device. */
export default function BuyerAlerts({ searches, options, push, ai = false, emails_stopped }: AlertsProps) {
    const [editing, setEditing] = useState<number | 'new' | null>(searches.length === 0 ? 'new' : null);
    const [pushError, setPushError] = useState<string | null>(null);
    const pushReady = push.key !== null;

    const turnOnPush = async () => {
        setPushError(null);
        try {
            const subscription = await enablePush(push.key as string);
            router.post('/buyer/push-subscriptions', { ...subscription, label: navigator.userAgent.slice(0, 120) }, { preserveScroll: true });
        } catch (e) {
            setPushError(e instanceof Error ? e.message : 'Phone notifications could not be turned on.');
        }
    };

    return (
        <BackOfficeShell area="buyer" title="Alerts">
            <PageHeader
                title="Alerts"
                description="Hear about matching homes straight away, or in one email a day or a week."
                actions={
                    editing === null ? (
                        <button
                            type="button"
                            onClick={() => setEditing('new')}
                            className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white"
                        >
                            New search
                        </button>
                    ) : undefined
                }
            />
            <FlashStatus />
            {emails_stopped && (
                <p className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl p-3 text-sm">
                    You stopped all alert emails. Turn them back on under{' '}
                    <a className="underline" href="/buyer/ready">
                        Ready to buy
                    </a>
                    .
                </p>
            )}

            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <div className="grid gap-5">
                    {editing === 'new' && (
                        <SectionCard title="New search">
                            <SearchEditor initial={blank} options={options} pushReady={pushReady} ai={ai} onDone={() => setEditing(null)} />
                        </SectionCard>
                    )}
                    <SectionCard title="Your searches">
                        {searches.length === 0 ? (
                            <EmptyState icon={Bell} title="No searches yet">
                                Save a search and we will tell you when a matching home is listed.
                            </EmptyState>
                        ) : (
                            <ul className="divide-brand-line divide-y">
                                {searches.map((s) => (
                                    <li key={s.id} className="py-4">
                                        {editing === s.id ? (
                                            <SearchEditor
                                                initial={s.form}
                                                options={options}
                                                pushReady={pushReady}
                                                id={s.id}
                                                onDone={() => setEditing(null)}
                                            />
                                        ) : (
                                            <div className="flex flex-wrap items-start justify-between gap-3">
                                                <div>
                                                    <p className="font-semibold">{s.label}</p>
                                                    {s.label !== s.summary && <p className="text-brand-muted text-sm">{s.summary}</p>}
                                                    <p className="mt-1 text-sm">
                                                        <StatusBadge tone={s.live ? 'green' : 'gray'}>
                                                            {!s.confirmed
                                                                ? 'Waiting for you to confirm by email'
                                                                : s.live
                                                                  ? frequencies.find((f) => f.value === s.form.frequency)?.label
                                                                  : 'Stopped'}
                                                        </StatusBadge>
                                                    </p>
                                                </div>
                                                <div className="flex flex-wrap gap-2 text-sm">
                                                    <button type="button" onClick={() => setEditing(s.id)} className="min-h-11 px-2 underline">
                                                        Edit<span className="sr-only"> {s.label}</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.post(
                                                                `/buyer/alerts/${s.id}/${s.live ? 'stop' : 'restart'}`,
                                                                {},
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                        className="min-h-11 px-2 underline"
                                                    >
                                                        {s.live ? 'Stop' : 'Turn back on'}
                                                        <span className="sr-only"> {s.label}</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => router.delete(`/buyer/alerts/${s.id}`, { preserveScroll: true })}
                                                        className="text-tone-red-fg min-h-11 px-2 underline"
                                                    >
                                                        Delete<span className="sr-only"> {s.label}</span>
                                                    </button>
                                                </div>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>

                <SectionCard title="Phone notifications">
                    {pushReady ? (
                        <div className="grid gap-3 text-sm">
                            <p className="text-brand-muted">
                                Get instant alerts on this phone or computer. On an iPhone, first add SoldSolo to your Home Screen from the Share
                                menu.
                            </p>
                            <p>
                                {push.devices === 0
                                    ? 'Not turned on yet.'
                                    : `Turned on for ${push.devices} ${push.devices === 1 ? 'device' : 'devices'}.`}
                            </p>
                            <button
                                type="button"
                                onClick={turnOnPush}
                                className="bg-brand-ink inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-5 font-semibold text-white"
                            >
                                <Smartphone className="size-4" aria-hidden /> Turn on for this device
                            </button>
                            {push.devices > 0 && (
                                <button
                                    type="button"
                                    onClick={() => router.delete('/buyer/push-subscriptions', { preserveScroll: true })}
                                    className="inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-5 underline"
                                >
                                    <BellOff className="size-4" aria-hidden /> Turn off everywhere
                                </button>
                            )}
                            {pushError && (
                                <p role="alert" className="text-tone-red-fg">
                                    {pushError}
                                </p>
                            )}
                        </div>
                    ) : (
                        <p className="text-brand-muted text-sm">Phone notifications are not available yet. Alerts come by email.</p>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
