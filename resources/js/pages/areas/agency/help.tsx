import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { AgencyCard, type AgencyCardData } from '@/components/soldly/agency-card';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type SuburbOption, SuburbPicker } from '@/components/soldly/suburb-picker';
import BackOfficeShell from '@/layouts/back-office-shell';

type Hours = [string, string] | null;

interface HelpProps {
    settings: {
        active: boolean;
        terms_accepted_at: string | null;
        base_suburb: SuburbOption | null;
        radius_km: number | null;
        suburbs: SuburbOption[];
        availability: Record<string, Hours>;
        blocked_dates: string[];
        full_service_terms: string;
    };
    services: { task: string; label: string; help: string; licensed: boolean; price: number | null; includes: string; active: boolean }[];
    agents: { id: number; name: string; licence: string; marketplace: boolean }[];
    checks: Record<'licence_verified' | 'payments_connected' | 'has_service' | 'has_agent' | 'has_area', boolean>;
    card: AgencyCardData;
    fee_percent: number;
    can_edit: boolean;
    is_principal: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2 outline-none focus-visible:ring-2';
const dayNames: Record<string, string> = {
    mon: 'Monday',
    tue: 'Tuesday',
    wed: 'Wednesday',
    thu: 'Thursday',
    fri: 'Friday',
    sat: 'Saturday',
    sun: 'Sunday',
};
const fetchSuburbs = async (query: string): Promise<SuburbOption[]> => {
    const response = await fetch(`/buyer/suburb-suggestions?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? ((await response.json()) as { data: SuburbOption[] }).data : [];
};

function Check({ done, children }: { done: boolean; children: string }) {
    const Icon = done ? CheckCircle2 : Circle;

    return (
        <li className="flex items-center gap-2 text-sm">
            <Icon className={done ? 'text-brand-green size-4' : 'text-brand-muted size-4'} aria-hidden />
            {children}
            <span className="sr-only">{done ? ': done' : ': not done yet'}</span>
        </li>
    );
}

/** Get Help (Sprint 10.1): the agency's fixed-price tasks, area, hours, agents and terms. */
export default function AgencyHelp({ settings, services, agents, checks, card, fee_percent, can_edit, is_principal }: HelpProps) {
    const pageErrors = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
    const [base, setBase] = useState<SuburbOption[]>(settings.base_suburb ? [settings.base_suburb] : []);
    const [suburbs, setSuburbs] = useState<SuburbOption[]>(settings.suburbs);
    const area = useForm({
        base_suburb_id: settings.base_suburb?.id ?? null,
        radius_km: settings.radius_km === null ? '' : String(settings.radius_km),
        suburb_ids: settings.suburbs.map((s) => s.id),
        availability: settings.availability,
        blocked_dates: settings.blocked_dates,
        full_service_terms: settings.full_service_terms,
        active: settings.active,
    });
    const menu = useForm({
        services: services.map((s) => ({ task: s.task, price: s.price === null ? '' : String(s.price), includes: s.includes, active: s.active })),
    });
    const [blocked, setBlocked] = useState('');

    const saveArea: FormEventHandler = (e) => {
        e.preventDefault();
        area.transform((d) => ({ ...d, radius_km: d.radius_km === '' ? null : Number(d.radius_km) }));
        area.put('/agency/help/settings', { preserveScroll: true });
    };
    const saveMenu: FormEventHandler = (e) => {
        e.preventDefault();
        menu.transform((d) => ({ services: d.services.map((s) => ({ ...s, price: s.price === '' ? null : Number(s.price) })) }));
        menu.put('/agency/help/services', { preserveScroll: true });
    };
    const setHours = (day: string, hours: Hours) => area.setData('availability', { ...area.data.availability, [day]: hours });

    return (
        <BackOfficeShell area="agency" title="Get Help">
            <PageHeader
                title="Get Help"
                description={`Fixed-price tasks for private sellers near you. No lead fees and no paid placement: SoldSolo takes ${fee_percent}% of each job you complete.`}
            />
            <FlashStatus />
            <nav aria-label="Get Help" className="flex flex-wrap gap-4">
                <Link href="/agency/help/jobs" className="underline">
                    Jobs
                </Link>
                {can_edit && (
                    <>
                        <Link href="/agency/help/reports" className="underline">
                            Reports
                        </Link>
                        <Link href="/agency/reviews" className="underline">
                            Results and verified reviews
                        </Link>
                        <Link href="/agency/help/full-service" className="underline">
                            Full service requests
                        </Link>
                    </>
                )}
            </nav>

            <div className="grid gap-5 xl:grid-cols-[1.5fr_1fr]">
                <div className="grid content-start gap-5">
                    <SectionCard title="Your prices">
                        <form onSubmit={saveMenu} className="grid gap-4" noValidate>
                            {services.map((s, i) => (
                                <fieldset key={s.task} className="border-brand-line grid gap-2 rounded-xl border p-3" disabled={!can_edit}>
                                    <legend className="px-1 font-semibold">{s.label}</legend>
                                    <p className="text-brand-muted text-sm">{s.help}</p>
                                    <div className="grid gap-3 sm:grid-cols-[10rem_1fr]">
                                        <label className="text-sm font-medium">
                                            Price incl. GST ($)
                                            <input
                                                inputMode="decimal"
                                                className={field}
                                                value={menu.data.services[i].price}
                                                onChange={(e) =>
                                                    menu.setData(
                                                        'services',
                                                        menu.data.services.map((x, j) =>
                                                            j === i ? { ...x, price: e.target.value.replace(/[^0-9.]/g, '') } : x,
                                                        ),
                                                    )
                                                }
                                            />
                                        </label>
                                        <label className="text-sm font-medium">
                                            What's included
                                            <input
                                                className={field}
                                                value={menu.data.services[i].includes}
                                                maxLength={500}
                                                onChange={(e) =>
                                                    menu.setData(
                                                        'services',
                                                        menu.data.services.map((x, j) => (j === i ? { ...x, includes: e.target.value } : x)),
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>
                                    <label className="flex min-h-11 items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={menu.data.services[i].active}
                                            onChange={(e) =>
                                                menu.setData(
                                                    'services',
                                                    menu.data.services.map((x, j) => (j === i ? { ...x, active: e.target.checked } : x)),
                                                )
                                            }
                                        />
                                        Offer this task
                                    </label>
                                    <InputError message={(menu.errors as Record<string, string | undefined>)[`services.${i}.price`]} />
                                </fieldset>
                            ))}
                            {can_edit && (
                                <button
                                    type="submit"
                                    disabled={menu.processing}
                                    className="bg-brand-ink min-h-11 justify-self-start rounded-full px-5 font-semibold text-white"
                                >
                                    Save prices
                                </button>
                            )}
                        </form>
                    </SectionCard>

                    <SectionCard title="Where and when you work">
                        <form onSubmit={saveArea} className="grid gap-4" noValidate>
                            <fieldset disabled={!can_edit} className="grid gap-4">
                                <SuburbPicker
                                    label="Suburbs you work in"
                                    value={suburbs}
                                    max={100}
                                    error={area.errors.suburb_ids}
                                    fetchSuburbs={fetchSuburbs}
                                    onChange={(next) => {
                                        setSuburbs(next);
                                        area.setData(
                                            'suburb_ids',
                                            next.map((s) => s.id),
                                        );
                                    }}
                                />
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <p className="text-sm font-medium">Or a radius from your office suburb</p>
                                        <SuburbPicker
                                            label="Your office suburb"
                                            value={base}
                                            max={1}
                                            error={area.errors.base_suburb_id}
                                            fetchSuburbs={fetchSuburbs}
                                            onChange={(next) => {
                                                setBase(next);
                                                area.setData('base_suburb_id', next[0]?.id ?? null);
                                            }}
                                        />
                                    </div>
                                    <label className="text-sm font-medium">
                                        Radius (km)
                                        <input
                                            inputMode="numeric"
                                            className={field}
                                            value={area.data.radius_km}
                                            onChange={(e) => area.setData('radius_km', e.target.value.replace(/[^0-9]/g, ''))}
                                        />
                                        <InputError message={area.errors.radius_km} />
                                    </label>
                                </div>
                                <fieldset className="grid gap-2">
                                    <legend className="text-sm font-medium">Usual hours</legend>
                                    {Object.keys(dayNames).map((day) => {
                                        const hours = area.data.availability[day] ?? null;

                                        return (
                                            <div key={day} className="flex flex-wrap items-center gap-2 text-sm">
                                                <label className="flex min-h-10 w-36 items-center gap-2">
                                                    <input
                                                        type="checkbox"
                                                        className="size-4"
                                                        checked={hours !== null}
                                                        onChange={(e) => setHours(day, e.target.checked ? ['08:00', '17:00'] : null)}
                                                    />
                                                    {dayNames[day]}
                                                </label>
                                                {hours && (
                                                    <>
                                                        <input
                                                            type="time"
                                                            aria-label={`${dayNames[day]} start`}
                                                            className="border-brand-line rounded-lg border px-2 py-1"
                                                            value={hours[0]}
                                                            onChange={(e) => setHours(day, [e.target.value, hours[1]])}
                                                        />
                                                        to
                                                        <input
                                                            type="time"
                                                            aria-label={`${dayNames[day]} finish`}
                                                            className="border-brand-line rounded-lg border px-2 py-1"
                                                            value={hours[1]}
                                                            onChange={(e) => setHours(day, [hours[0], e.target.value])}
                                                        />
                                                    </>
                                                )}
                                                <InputError message={(area.errors as Record<string, string | undefined>)[`availability.${day}`]} />
                                            </div>
                                        );
                                    })}
                                </fieldset>
                                <div className="text-sm">
                                    <p className="font-medium">Days off</p>
                                    <div className="mt-1 flex flex-wrap items-center gap-2">
                                        {area.data.blocked_dates.map((d) => (
                                            <button
                                                key={d}
                                                type="button"
                                                onClick={() =>
                                                    area.setData(
                                                        'blocked_dates',
                                                        area.data.blocked_dates.filter((x) => x !== d),
                                                    )
                                                }
                                                className="border-brand-line min-h-10 rounded-full border px-3"
                                            >
                                                {d} ×<span className="sr-only"> remove</span>
                                            </button>
                                        ))}
                                        <input
                                            type="date"
                                            aria-label="Add a day off"
                                            className="border-brand-line rounded-lg border px-2 py-1"
                                            value={blocked}
                                            onChange={(e) => setBlocked(e.target.value)}
                                        />
                                        <button
                                            type="button"
                                            disabled={blocked === ''}
                                            onClick={() => {
                                                area.setData('blocked_dates', [...area.data.blocked_dates, blocked]);
                                                setBlocked('');
                                            }}
                                            className="min-h-10 px-2 underline"
                                        >
                                            Add
                                        </button>
                                    </div>
                                </div>
                                <label className="text-sm font-medium">
                                    Full service: your commission and terms (shown to sellers who want to change to full service)
                                    <input
                                        className={field}
                                        maxLength={300}
                                        value={area.data.full_service_terms}
                                        onChange={(e) => area.setData('full_service_terms', e.target.value)}
                                        placeholder="1.6% incl. GST, no marketing fee for sellers moving from SoldSolo"
                                    />
                                </label>
                                <label className="flex min-h-11 items-center gap-2 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        className="size-5"
                                        checked={area.data.active}
                                        onChange={(e) => area.setData('active', e.target.checked)}
                                    />
                                    Take Get Help jobs now
                                </label>
                                <InputError message={area.errors.active} />
                            </fieldset>
                            {can_edit && (
                                <button
                                    type="submit"
                                    disabled={area.processing}
                                    className="bg-brand-ink min-h-11 justify-self-start rounded-full px-5 font-semibold text-white"
                                >
                                    Save
                                </button>
                            )}
                        </form>
                    </SectionCard>
                </div>

                <div className="grid content-start gap-5">
                    <SectionCard title="Ready to take jobs?">
                        <ul className="grid gap-2">
                            <Check done={checks.licence_verified}>Agency licence checked by SoldSolo</Check>
                            <Check done={settings.terms_accepted_at !== null}>Marketplace terms accepted</Check>
                            <Check done={checks.has_service}>At least one task priced</Check>
                            <Check done={checks.has_agent}>A licensed agent doing Get Help jobs</Check>
                            <Check done={checks.has_area}>Suburbs or a radius set</Check>
                            <Check done={checks.payments_connected}>Stripe connected, so sellers can pay you</Check>
                        </ul>
                        {settings.terms_accepted_at === null && (
                            <div className="mt-4 grid gap-2 text-sm">
                                <p className="font-semibold">Marketplace terms</p>
                                <ul className="list-disc pl-5">
                                    <li>
                                        SoldSolo takes {fee_percent}% of each job when the seller confirms it is done. No lead fees, no paid
                                        placement.
                                    </li>
                                    <li>Answer job requests within 4 business hours (1 hour for urgent jobs).</li>
                                    <li>Prices are fixed and include GST; you invoice the seller through Stripe.</li>
                                    <li>Sellers cancel free until 24 hours before; if you cancel, the seller is refunded and your ranking drops.</li>
                                    <li>Only sellers who booked you can review you. You can reply once.</li>
                                    <li>Listing access ends when the job ends. Use seller details only for the job.</li>
                                </ul>
                                {is_principal ? (
                                    <button
                                        type="button"
                                        onClick={() => router.post('/agency/help/terms', { accept: true }, { preserveScroll: true })}
                                        className="bg-brand-ink min-h-11 justify-self-start rounded-full px-5 font-semibold text-white"
                                    >
                                        Accept the terms
                                    </button>
                                ) : (
                                    <p className="text-brand-muted">A principal accepts the terms.</p>
                                )}
                            </div>
                        )}
                        {settings.terms_accepted_at && <p className="text-brand-muted mt-3 text-sm">Terms accepted {settings.terms_accepted_at}.</p>}
                    </SectionCard>

                    <SectionCard title="Agents doing Get Help jobs">
                        <InputError message={pageErrors.marketplace} className="mb-2" />
                        <ul className="grid gap-2 text-sm">
                            {agents.map((a) => (
                                <li key={a.id} className="flex items-center justify-between gap-2">
                                    <span>
                                        <span className="font-medium">{a.name}</span>
                                        <span className="text-brand-muted block">
                                            {a.licence || 'No licence number yet: they add it under My brand'}
                                        </span>
                                    </span>
                                    <label className="flex min-h-11 items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            disabled={!can_edit}
                                            checked={a.marketplace}
                                            onChange={(e) =>
                                                router.put(`/agency/help/agents/${a.id}`, { marketplace: e.target.checked }, { preserveScroll: true })
                                            }
                                        />
                                        Does jobs<span className="sr-only"> ({a.name})</span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>

                    <SectionCard title="What sellers see">
                        <AgencyCard agency={card} />
                    </SectionCard>
                </div>
            </div>
        </BackOfficeShell>
    );
}
