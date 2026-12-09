import { router } from '@inertiajs/react';
import { Bell, Home, Search } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import { type SuburbOption, SuburbPicker } from '@/components/soldly/suburb-picker';
import BackOfficeShell from '@/layouts/back-office-shell';

type Option = { value: string; label: string };

interface Result {
    id: string;
    address: string;
    price: string;
    beds: number | null;
    baths: number | null;
    cars: number | null;
    photo: string | null;
    score: number;
    strength: string;
    reasons: string[];
    link: string;
}

interface SearchProps {
    query: Record<string, unknown> & { suburbs: SuburbOption[] };
    results: Result[];
    total: number;
    options: { types: Option[]; sale_methods: Option[] };
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';
const fetchSuburbs = async (query: string): Promise<SuburbOption[]> => {
    const response = await fetch(`/buyer/suburb-suggestions?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? ((await response.json()) as { data: SuburbOption[] }).data : [];
};
const text = (v: unknown) => (typeof v === 'string' || typeof v === 'number' ? String(v) : '');
const list = (v: unknown) => (Array.isArray(v) ? v.map(String) : []);

/** Search homes inside the account: ranked by how well each matches, with reasons, and "save this search". */
export default function BuyerSearchPage({ query, results, total, options }: SearchProps) {
    const [suburbs, setSuburbs] = useState<SuburbOption[]>(query.suburbs);
    const [types, setTypes] = useState<string[]>(list(query.property_types));
    const [values, setValues] = useState({
        radius_km: text(query.radius_km),
        min_price: text(query.min_price),
        max_price: text(query.max_price),
        min_bedrooms: text(query.min_bedrooms),
        keywords: text(query.keywords),
    });
    const criteria = () => ({
        suburb_ids: suburbs.map((s) => s.id),
        property_types: types,
        ...Object.fromEntries(Object.entries(values).filter(([, v]) => v !== '')),
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/buyer/search', criteria(), { preserveScroll: true });
    };
    const save = () => router.post('/buyer/alerts', { ...criteria(), frequency: 'instant', channels: ['email'] }, { preserveScroll: true });
    const set = (key: keyof typeof values) => (e: { target: { value: string } }) =>
        setValues({ ...values, [key]: e.target.value.replace(/[^0-9a-zA-Z ,]/g, '') });

    return (
        <BackOfficeShell area="buyer" title="Search homes">
            <PageHeader title="Search homes" description="Homes for sale, best matches first, with the reasons each one matches." />
            <FlashStatus />
            <div className="grid gap-5 xl:grid-cols-[22rem_1fr]">
                <SectionCard title="What you want">
                    <form onSubmit={submit} className="grid gap-3" noValidate>
                        <SuburbPicker value={suburbs} onChange={setSuburbs} fetchSuburbs={fetchSuburbs} />
                        <label className="text-sm font-medium">
                            Around these suburbs
                            <select className={field} value={values.radius_km} onChange={set('radius_km')}>
                                <option value="">Just these (and close neighbours)</option>
                                {[2, 5, 10, 20].map((km) => (
                                    <option key={km} value={km}>
                                        Within {km} km
                                    </option>
                                ))}
                            </select>
                        </label>
                        <fieldset>
                            <legend className="text-sm font-medium">Type of home</legend>
                            <div className="mt-1 flex flex-wrap gap-2">
                                {options.types.map((t) => (
                                    <label
                                        key={t.value}
                                        className="border-brand-line flex min-h-10 items-center gap-2 rounded-full border px-3 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={types.includes(t.value)}
                                            onChange={() =>
                                                setTypes(types.includes(t.value) ? types.filter((x) => x !== t.value) : [...types, t.value])
                                            }
                                        />
                                        {t.label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <div className="grid grid-cols-2 gap-3">
                            <label className="text-sm font-medium">
                                Lowest price ($)
                                <input inputMode="numeric" className={field} value={values.min_price} onChange={set('min_price')} />
                            </label>
                            <label className="text-sm font-medium">
                                Highest price ($)
                                <input inputMode="numeric" className={field} value={values.max_price} onChange={set('max_price')} />
                            </label>
                            <label className="text-sm font-medium">
                                Bedrooms, at least
                                <input inputMode="numeric" className={field} value={values.min_bedrooms} onChange={set('min_bedrooms')} />
                            </label>
                        </div>
                        <label className="text-sm font-medium">
                            Words to look for
                            <input className={field} value={values.keywords} onChange={set('keywords')} placeholder="beach, quiet street" />
                        </label>
                        <button
                            type="submit"
                            className="bg-brand-ink inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-5 font-semibold text-white"
                        >
                            <Search className="size-4" aria-hidden /> Search
                        </button>
                        {suburbs.length > 0 && (
                            <button
                                type="button"
                                onClick={save}
                                className="border-brand-ink inline-flex min-h-11 items-center justify-center gap-2 rounded-full border px-5 font-semibold"
                            >
                                <Bell className="size-4" aria-hidden /> Save this search and get alerts
                            </button>
                        )}
                    </form>
                </SectionCard>

                <SectionCard title={query.suburbs.length === 0 ? 'Results' : `${total} ${total === 1 ? 'home matches' : 'homes match'}`}>
                    {query.suburbs.length === 0 ? (
                        <EmptyState icon={Search} title="Choose a suburb to start">
                            Pick one or more suburbs and we will rank the homes for sale by how well they match.
                        </EmptyState>
                    ) : results.length === 0 ? (
                        <EmptyState icon={Home} title="Nothing matches yet">
                            Save this search and we will tell you the moment a matching home is listed.
                        </EmptyState>
                    ) : (
                        <ul className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3" aria-live="polite">
                            {results.map((r) => (
                                <li key={r.id} className="border-brand-line overflow-hidden rounded-xl border">
                                    {r.photo ? (
                                        <img src={r.photo} alt="" className="h-36 w-full object-cover" loading="lazy" />
                                    ) : (
                                        <div className="h-36 bg-gradient-to-br from-[#b9d3c6] to-[#8fb5a3]" aria-hidden />
                                    )}
                                    <div className="grid gap-1 p-4">
                                        <StatusBadge tone={r.score >= 70 ? 'green' : 'blue'} className="justify-self-start">
                                            {r.strength}
                                        </StatusBadge>
                                        <a href={r.link} className="font-semibold underline-offset-2 hover:underline">
                                            {r.address}
                                        </a>
                                        <p className="text-sm font-bold">{r.price}</p>
                                        {r.reasons.length > 0 && <p className="text-brand-muted text-sm">Why: {r.reasons.join(', ')}</p>}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
