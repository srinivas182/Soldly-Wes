import { Req } from '@/components/soldly/required-mark';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, CircleAlert, CircleCheck, LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useCallback, useEffect, useMemo, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import { Turnstile } from '@/components/soldly/turnstile';
import { PasswordInput } from '@/components/ui/password-input';
import PlatformLayout from '@/layouts/platform-layout';
import { formatCents, formatPrice } from '@/lib/money';
import { type TierPricing, plusGst, priceUnit, quote } from '@/lib/plan-pricing';
import { cn } from '@/lib/utils';

interface Plan extends TierPricing {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    trial_days: number;
    max_offices: number | null;
    max_members: number | null;
    features: string[];
    highlighted: boolean;
}

interface AbnDetails {
    entity_name: string;
    active: boolean;
    gst_registered: boolean;
    business_names: string[];
}

export interface SignUpTemplate {
    key: string;
    name: string;
    description: string;
    image: string;
    plans: string[];
}

interface JoinProps {
    plans: Plan[];
    selectedPlan: string | null;
    interval: 'month' | 'year';
    states: string[];
    abnLookup: boolean;
    signedIn: boolean;
    refCode?: string | null;
    addressBase?: string;
    templates?: SignUpTemplate[];
    /** Sprint 51.11: chosen from a full-page preview. */
    selectedTemplate?: string | null;
    /** Sprint 69.2: a licensed agent signing up on their own, on a solo plan. */
    solo?: boolean;
}

interface AddressCheck {
    slug: string;
    available: boolean;
    reason: string | null;
    suggestion: string;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

/** The four steps (Sprint 51.6), and which fields each owns, so a server error opens the right step. */
const STEPS = [
    { title: 'Your fees', fields: ['plan', 'interval', 'agents'] },
    { title: 'Your web address', fields: ['agency_name', 'slug'] },
    { title: 'Your website', fields: ['template'] },
    { title: 'Agency and you', fields: [] as string[] },
] as const;

/** A solo agent's step names (Sprint 69.2): the same steps, worded for one person. */
const SOLO_TITLES = ['Your plan', 'Your web address', 'Your website', 'Licence and you'];

/** Lower-case letters, numbers and dashes, as the address will be saved. */
export const toAddress = (value: string): string =>
    value
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/&/g, ' and ')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 40)
        .replace(/-+$/g, '');

const addDays = (days: number): string => {
    const d = new Date();
    d.setDate(d.getDate() + days);
    return d.toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' });
};

/**
 * Agency self sign-up in four clear steps (Sprint 51.6, owner 21 Dec 2026: "clear what their fee is, what they
 * get, what their URL is, and whether it is available"): the fees with a live total, the web address with a live
 * check, the website template, then the agency's details and login. Card-free trial, then a welcome page.
 */
/** A required field's mark (Sprint 53.2, owner test 1a): a red star, read as "required". */

/** The fields the last step needs before anything is sent (Sprint 53.2). */
const REQUIRED: [string, string][] = [
    ['abn', 'Enter your ABN.'],
    ['licence_number', 'Enter your agency licence number.'],
    ['licence_state', 'Choose the state of your licence.'],
    ['phone', 'Enter your office phone.'],
];
const REQUIRED_GUEST: [string, string][] = [
    ['name', 'Enter your name.'],
    ['email', 'Enter your work email.'],
    ['password', 'Choose a password.'],
];

/** The XSRF token Laravel sets as a cookie, for the code request. */
function xsrf(): string {
    const match = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : '';
}

export default function Join({
    plans,
    selectedPlan,
    interval,
    states,
    abnLookup,
    signedIn,
    refCode = null,
    addressBase = 'soldsolo.com.au',
    templates = [],
    selectedTemplate = null,
    solo = false,
}: JoinProps) {
    const stepTitle = (i: number) => (solo ? SOLO_TITLES[i] : STEPS[i].title);
    const gstPercent = usePage<{ gstPercent?: number }>().props.gstPercent ?? 0;
    const { data, setData, post, processing, errors, setError, clearErrors } = useForm({
        plan: selectedPlan ?? plans[0]?.slug ?? '',
        interval,
        agents: 1,
        agents_pay: 'agency' as 'agency' | 'agent', // Sprint 53.6: who pays for the agents
        agency_name: '',
        slug: '',
        template: templates.some((t) => t.key === selectedTemplate) ? (selectedTemplate as string) : (templates[0]?.key ?? ''),
        abn: '',
        legal_name: '',
        gst_registered: true as boolean,
        licence_number: '',
        licence_state: '',
        phone: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        terms: false as boolean,
        own_licence: false as boolean, // Sprint 69.2: a solo agent confirms they can trade in their own name
        sre_feed: true as boolean, // auto-publish to socialrealestate.ai, on unless they untick it (Sprint 38.1)
        ref: refCode ?? '', // the partner who referred them (Sprint 40.1)
        website: '',
        'cf-turnstile-response': '',
        email_code: '', // Sprint 53.2: the code emailed before the account is made
    });
    const [code, setCode] = useState<{ state: 'idle' | 'sending' | 'sent'; testCode?: boolean; to?: string }>({ state: 'idle' });

    // Sprint 53.2 (owner test 1a): an error goes as soon as its field is changed.
    const previous = useRef(data);
    useEffect(() => {
        const changed = (Object.keys(data) as (keyof typeof data)[]).filter((k) => data[k] !== previous.current[k] && errors[k]);
        previous.current = data;
        if (changed.length > 0) clearErrors(...changed);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data]);
    // A new email needs a new code.
    useEffect(() => {
        if (code.state === 'sent' && code.to !== data.email) setCode({ state: 'idle' });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.email]);
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);
    const [abn, setAbn] = useState<{ state: 'idle' | 'checking' | 'found' | 'invalid' | 'unknown'; details?: AbnDetails }>({ state: 'idle' });
    const [step, setStep] = useState(0);
    const [slugTouched, setSlugTouched] = useState(false);
    const [address, setAddress] = useState<{ state: 'idle' | 'checking' | 'done'; result?: AddressCheck }>({ state: 'idle' });
    const [stepError, setStepError] = useState<string | null>(null);

    // Check the ABN with the Australian Business Register once 11 digits are typed.
    useEffect(() => {
        const digits = data.abn.replace(/\D/g, '');
        if (digits.length !== 11) {
            setAbn({ state: 'idle' });
            return;
        }
        setAbn({ state: 'checking' });
        const controller = new AbortController();
        fetch(`/agencies/abn?abn=${digits}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
            .then((r) => r.json())
            .then((json: { valid: boolean; details: AbnDetails | null }) => {
                if (!json.valid) {
                    setAbn({ state: 'invalid' });
                } else if (json.details) {
                    setAbn({ state: 'found', details: json.details });
                } else {
                    setAbn({ state: 'unknown' });
                }
            })
            .catch(() => undefined);
        return () => controller.abort();
    }, [data.abn]);

    // The web address follows the agency name until they edit it themselves.
    useEffect(() => {
        if (!slugTouched) setData('slug', toAddress(data.agency_name));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.agency_name, slugTouched]);

    // Live "available" check, a moment after they stop typing.
    useEffect(() => {
        if (data.slug === '') {
            setAddress({ state: 'idle' });
            return;
        }
        setAddress({ state: 'checking' });
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`/agencies/address?slug=${encodeURIComponent(data.slug)}&name=${encodeURIComponent(data.agency_name)}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((r) => r.json())
                .then((json: AddressCheck) => setAddress({ state: 'done', result: json }))
                .catch(() => undefined);
        }, 350);
        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [data.slug, data.agency_name]);

    // "Choose this design" on a full-page preview (Sprint 51.11) picks it here.
    useEffect(() => {
        const onMessage = (e: MessageEvent) => {
            if (e.origin !== window.location.origin || (e.data as { type?: string })?.type !== 'soldsolo-design') return;
            const key = String((e.data as { key?: string }).key ?? '');
            if (templates.some((t) => t.key === key)) {
                setData('template', key);
                setStep(2);
            }
        };
        window.addEventListener('message', onMessage);
        return () => window.removeEventListener('message', onMessage);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [templates]);

    // A server error opens the step that has the field.
    useEffect(() => {
        const keys = Object.keys(errors);
        if (keys.length === 0) return;
        const at = STEPS.findIndex((s) => keys.some((k) => (s.fields as readonly string[]).includes(k)));
        setStep(at === -1 ? 3 : at);
    }, [errors]);

    const plan = plans.find((p) => p.slug === data.plan);
    const year = data.interval === 'year';
    const priced = useMemo(
        () => (plan ? quote(plan, data.interval, data.agents_pay === 'agent' ? 0 : data.agents, false, gstPercent) : null),
        [plan, data.interval, data.agents, data.agents_pay, gstPercent],
    );
    // Sprint 53.6: what each agent pays for their own plan, when the agents pay.
    const agentsPayOwn = data.agents_pay === 'agent';
    const perAgentCents = plan ? ((year ? plan.extra_agent_yearly_cents : plan.extra_agent_monthly_cents) ?? 0) : 0;
    const trialEnds = addDays(plan?.trial_days ?? 14);
    const offered = templates.filter((t) => t.plans.includes(data.plan));
    const chosen = templates.find((t) => t.key === data.template);
    const host = `${data.slug || 'your-agency'}.${addressBase}`;

    // A template not on the chosen plan falls back to the first one that is.
    useEffect(() => {
        if (offered.length > 0 && !offered.some((t) => t.key === data.template)) setData('template', offered[0].key);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.plan]);

    const next = () => {
        if (step === 1) {
            if (data.agency_name.trim() === '') return setStepError(solo ? 'Enter your business name.' : 'Enter your agency’s name.');
            if (address.state !== 'done' || !address.result?.available) return setStepError('Choose a web address that is available.');
        }
        setStepError(null);
        setStep((s) => Math.min(STEPS.length - 1, s + 1));
        window.scrollTo({ top: 0 });
    };
    const back = () => {
        setStepError(null);
        setStep((s) => Math.max(0, s - 1));
    };
    /** Checks the last step's fields here first, so empty fields never reach the server (Sprint 53.2). */
    const missing = (): boolean => {
        const found: Record<string, string> = {};
        for (const [k, msg] of [...REQUIRED, ...(signedIn ? [] : REQUIRED_GUEST)]) {
            if (String(data[k as keyof typeof data] ?? '').trim() === '') found[k] = msg;
        }
        if (!signedIn && data.password !== '' && data.password !== data.password_confirmation) found.password = 'The two passwords don’t match.';
        if (!data.terms) found.terms = 'Please accept the terms to start your trial.';
        if (solo && !data.own_licence) found.own_licence = 'Please confirm your licence lets you trade in your own name.';
        if (Object.keys(found).length === 0) return false;
        setError(found as Record<keyof typeof data, string>);
        const first = document.getElementById(Object.keys(found)[0]);
        first?.focus();
        return true;
    };

    const sendCode = async () => {
        setCode({ state: 'sending' });
        try {
            const res = await fetch('/agencies/join/email-code', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
                body: JSON.stringify({ email: data.email, name: data.name }),
            });
            const json = (await res.json()) as { sent?: boolean; test_code?: boolean; errors?: Record<string, string[]>; message?: string };
            if (res.ok && json.sent) {
                setCode({ state: 'sent', testCode: json.test_code === true, to: data.email });
                window.setTimeout(() => document.getElementById('email_code')?.focus(), 50);
                return;
            }
            setCode({ state: 'idle' });
            setError('email', json.errors?.email?.[0] ?? json.message ?? 'We couldn’t send the code. Try again.');
            document.getElementById('email')?.focus();
        } catch {
            setCode({ state: 'idle' });
            setError('email', 'We couldn’t send the code. Check your connection and try again.');
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (step < STEPS.length - 1) return next();
        if (missing()) return;
        if (!signedIn && code.state !== 'sent') {
            void sendCode();
            return;
        }
        if (!signedIn && data.email_code.trim().length < 6) {
            setError('email_code', 'Enter the 6-digit code we emailed you.');
            document.getElementById('email_code')?.focus();
            return;
        }
        post(solo ? '/solo-agents/join' : '/agencies/join');
    };

    const summary = (
        <aside className="border-brand-line h-fit space-y-4 rounded-3xl border bg-white p-6 lg:sticky lg:top-24" aria-label="Your sign-up so far">
            <h2 className="text-lg font-semibold">Your summary</h2>
            <dl className="space-y-3 text-sm">
                <div>
                    <dt className="text-brand-muted">Plan</dt>
                    <dd className="font-semibold">
                        {plan?.name} ·{' '}
                        {solo ? '' : `${agentsPayOwn ? 'agents pay their own' : `${data.agents} ${data.agents === 1 ? 'agent' : 'agents'}`} · `}
                        {year ? 'yearly' : 'monthly'}
                    </dd>
                </div>
                {priced && (
                    <div>
                        <dt className="text-brand-muted">After your free trial, {year ? 'a year' : 'a month'}</dt>
                        {/* Sprint 53.2 (owner test 1b): every part of the price, not only the total. */}
                        <dd>
                            <ul className="mt-1 space-y-1">
                                {priced.lines.map((l) => (
                                    <li key={l.component} className="flex justify-between gap-3">
                                        <span>
                                            {l.component === 'extra_agent' || l.quantity > 1
                                                ? `${l.label}: ${l.quantity} × ${formatPrice(l.unit_cents)}`
                                                : l.label}
                                        </span>
                                        <span className="font-medium">{formatPrice(l.total_cents)}</span>
                                    </li>
                                ))}
                                {gstPercent > 0 && (
                                    <>
                                        <li className="border-brand-line flex justify-between gap-3 border-t pt-1">
                                            <span>Before GST</span>
                                            <span className="font-medium">{formatPrice(priced.subtotal_cents)}</span>
                                        </li>
                                        <li className="text-brand-muted flex justify-between gap-3">
                                            <span>GST ({gstPercent}%)</span>
                                            <span>{formatPrice(priced.gst_cents)}</span>
                                        </li>
                                    </>
                                )}
                                <li className="border-brand-line flex justify-between gap-3 border-t pt-1 text-base font-bold">
                                    <span>Total{gstPercent > 0 ? ', with GST' : ''}</span>
                                    <span>{formatPrice(priced.total_cents)}</span>
                                </li>
                            </ul>
                        </dd>
                        {agentsPayOwn && perAgentCents > 0 && (
                            <dd className="mt-2">
                                Each agent pays {formatPrice(perAgentCents)}
                                {plusGst(gstPercent)} {year ? 'a year' : 'a month'} with their own card.
                            </dd>
                        )}
                        <dd className="text-brand-muted mt-1">Free until {trialEnds}. No card now.</dd>
                    </div>
                )}
                <div>
                    <dt className="text-brand-muted">Web address</dt>
                    <dd className="font-semibold break-all">{data.slug ? host : 'Not chosen yet'}</dd>
                </div>
                <div>
                    <dt className="text-brand-muted">Website</dt>
                    <dd className="font-semibold">{chosen?.name ?? 'Not chosen yet'}</dd>
                </div>
            </dl>
        </aside>
    );

    return (
        <PlatformLayout
            audience="agents"
            title={solo ? 'Start your free trial as a solo agent' : 'Start your free trial'}
            description={
                solo
                    ? 'Start a free trial of SoldSolo in your own name. Choose your plan, web address and website. No card needed.'
                    : 'Start a free trial of SoldSolo for your agency. See your fees, choose your web address and website. No card needed.'
            }
        >
            <form onSubmit={submit} noValidate className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">
                    {solo ? 'Start in your own name: ' : 'Start your '}
                    {plan?.trial_days ?? 14}-day free trial
                </h1>
                <p className="text-brand-muted mt-3 text-lg">No card needed. No setup fee. Cancel any time.</p>
                {/* Sprint 70.6: someone on the wrong sign-up can switch before they start. */}
                <p className="mt-2">
                    {solo ? (
                        <a href="/agencies/join" className="text-brand-green font-semibold underline">
                            Signing up a whole agency? Start an agency trial instead
                        </a>
                    ) : (
                        <a href="/solo-agents/join" className="text-brand-green font-semibold underline">
                            Working on your own? Sign up as a solo agent instead
                        </a>
                    )}
                </p>

                <ol className="mt-8 grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Steps">
                    {STEPS.map((s, i) => (
                        <li key={s.title}>
                            <button
                                type="button"
                                onClick={() => i < step && setStep(i)}
                                disabled={i > step}
                                aria-current={i === step ? 'step' : undefined}
                                className={cn(
                                    'flex min-h-12 w-full items-center gap-2 rounded-2xl border px-3 text-left text-sm font-semibold',
                                    i === step
                                        ? 'border-brand-ink bg-brand-ink text-white'
                                        : i < step
                                          ? 'border-brand-line bg-white'
                                          : 'border-brand-line text-brand-muted bg-transparent',
                                )}
                            >
                                <span
                                    className={cn(
                                        'inline-flex size-7 shrink-0 items-center justify-center rounded-full text-xs',
                                        i === step ? 'text-brand-ink bg-white' : i < step ? 'bg-brand-green text-white' : 'bg-brand-line',
                                    )}
                                    aria-hidden="true"
                                >
                                    {i < step ? <Check className="size-4" /> : i + 1}
                                </span>
                                {stepTitle(i)}
                            </button>
                        </li>
                    ))}
                </ol>

                <div className="mt-8 grid gap-8 lg:grid-cols-[1fr_20rem]">
                    <div className="border-brand-line rounded-3xl border bg-white p-6 sm:p-8">
                        {step === 0 && (
                            <fieldset>
                                <legend className="text-2xl font-semibold">{stepTitle(0)}</legend>
                                <p className="text-brand-muted mt-1">
                                    {solo
                                        ? 'Choose a plan. It’s for you alone, with no team or office costs. Nothing is charged until your trial ends.'
                                        : 'Choose a plan and how many agents. Nothing is charged until your trial ends.'}
                                </p>
                                <div className="mt-5 inline-flex rounded-full border p-1" role="radiogroup" aria-label="Billing period">
                                    {(['month', 'year'] as const).map((i) => (
                                        <button
                                            key={i}
                                            type="button"
                                            role="radio"
                                            aria-checked={data.interval === i}
                                            onClick={() => setData('interval', i)}
                                            className={`min-h-10 rounded-full px-4 text-sm font-medium ${data.interval === i ? 'bg-brand-ink text-white' : ''}`}
                                        >
                                            {i === 'month' ? 'Monthly' : 'Yearly (2 months free)'}
                                        </button>
                                    ))}
                                </div>
                                <div className="mt-4 space-y-3">
                                    {plans.map((p) => (
                                        <label
                                            key={p.slug}
                                            className={`flex cursor-pointer gap-3 rounded-2xl border bg-white p-4 ${data.plan === p.slug ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line'}`}
                                        >
                                            <input
                                                type="radio"
                                                name="plan"
                                                value={p.slug}
                                                checked={data.plan === p.slug}
                                                onChange={() => setData('plan', p.slug)}
                                                className="mt-1 size-4"
                                            />
                                            <span className="flex-1">
                                                <span className="flex flex-wrap items-baseline justify-between gap-2">
                                                    <span className="font-semibold">{p.name}</span>
                                                    <span>
                                                        <span className="font-bold">
                                                            {formatCents(year ? p.yearly_price_cents : p.monthly_price_cents)}
                                                        </span>
                                                        <span className="text-brand-muted text-sm">
                                                            {' '}
                                                            {priceUnit(p, year ? 'year' : 'month', formatCents)}
                                                            {plusGst(gstPercent)}
                                                        </span>
                                                    </span>
                                                </span>
                                                <span className="text-brand-muted block text-sm">{p.summary}</span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.plan} className="mt-2" />

                                {/* Sprint 53.6 (owner, 22 Dec 2026): who pays for the agents, chosen up front. Not for a solo agent. */}
                                <fieldset className={cn('mt-6', solo && 'hidden')}>
                                    <legend className="font-medium">Who pays for your agents?</legend>
                                    <div className="mt-2 grid gap-3 sm:grid-cols-2">
                                        {(
                                            [
                                                ['agency', 'Our agency pays', 'Agents are on your bill. Tell us how many.'],
                                                ['agent', 'Each agent pays their own', 'You pay the agency fee only. Agents add their own card.'],
                                            ] as const
                                        ).map(([value, title, note]) => (
                                            <label
                                                key={value}
                                                className={`flex cursor-pointer gap-3 rounded-2xl border bg-white p-4 ${data.agents_pay === value ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line'}`}
                                            >
                                                <input
                                                    type="radio"
                                                    name="agents_pay"
                                                    value={value}
                                                    checked={data.agents_pay === value}
                                                    onChange={() => setData('agents_pay', value)}
                                                    className="mt-1 size-4"
                                                />
                                                <span>
                                                    <span className="block font-semibold">{title}</span>
                                                    <span className="text-brand-muted block text-sm">{note}</span>
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                    <p className="text-brand-muted mt-2 text-sm">You can change this for any agent later on the Team page.</p>
                                </fieldset>

                                {solo ? null : agentsPayOwn ? (
                                    <p className="bg-brand-mint mt-4 rounded-2xl p-4 text-sm">
                                        After sign-up, invite your agents from the Team page. Each one gets the same free trial, then pays{' '}
                                        <strong>
                                            {formatPrice(perAgentCents)}
                                            {plusGst(gstPercent)} {year ? 'a year' : 'a month'}
                                        </strong>{' '}
                                        for {plan?.name} with their own card. Admins and assistants are free.
                                    </p>
                                ) : (
                                    <div className="mt-6 flex flex-wrap items-end gap-4">
                                        <label htmlFor="agents" className="font-medium">
                                            How many agents?
                                            <input
                                                id="agents"
                                                type="number"
                                                min={1}
                                                max={plan?.max_members ?? 500}
                                                inputMode="numeric"
                                                className={cn(field, 'w-32')}
                                                value={data.agents}
                                                onChange={(e) => setData('agents', Math.max(1, Math.min(500, Number(e.target.value) || 1)))}
                                            />
                                        </label>
                                        <p className="text-brand-muted pb-3 text-sm">
                                            Include yourself if you list homes. You can add or remove agents any time.
                                        </p>
                                    </div>
                                )}
                                <InputError message={errors.agents} className="mt-2" />

                                {priced && (
                                    <div className="bg-brand-cream mt-6 rounded-2xl p-5" aria-live="polite">
                                        <p className="font-semibold">Your total after the free trial</p>
                                        <ul className="mt-3 space-y-1 text-sm">
                                            {priced.lines.map((l) => (
                                                <li key={l.component} className="flex justify-between gap-4">
                                                    <span>
                                                        {l.label}
                                                        {l.quantity > 1 ? ` (${l.quantity} × ${formatPrice(l.unit_cents)})` : ''}
                                                    </span>
                                                    <span>{formatPrice(l.total_cents)}</span>
                                                </li>
                                            ))}
                                            {gstPercent > 0 && (
                                                <li className="text-brand-muted flex justify-between gap-4">
                                                    <span>GST ({gstPercent}%)</span>
                                                    <span>{formatPrice(priced.gst_cents)}</span>
                                                </li>
                                            )}
                                        </ul>
                                        <p className="border-brand-line mt-3 flex justify-between gap-4 border-t pt-3 text-lg font-bold">
                                            <span>{year ? 'A year' : 'A month'}</span>
                                            <span>{formatPrice(priced.total_cents)}</span>
                                        </p>
                                        <p className="text-brand-muted mt-1 text-sm">
                                            Free until {trialEnds}. We remind you before then, and nothing is charged unless you add a card.
                                        </p>
                                    </div>
                                )}

                                <div className="mt-6 grid gap-6 sm:grid-cols-2">
                                    <div>
                                        <h3 className="font-semibold">Included</h3>
                                        <ul className="mt-2 space-y-1.5 text-sm">
                                            {[
                                                ...(plan?.features.slice(0, 5) ?? []),
                                                ...(solo
                                                    ? ['Your own website with your name on it']
                                                    : ['Your agency website and a page for every agent', 'Seller leads from home owners near you']),
                                            ].map((f) => (
                                                <li key={f} className="flex gap-2">
                                                    <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                                    {f}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                    <div>
                                        <h3 className="font-semibold">Not included</h3>
                                        <ul className="text-brand-muted mt-2 space-y-1.5 text-sm">
                                            <li>realestate.com.au and Domain listing fees, which you pay to the portals</li>
                                            <li>Paid ads and boosts you choose to buy</li>
                                            <li>AI use above your plan’s monthly credits</li>
                                        </ul>
                                    </div>
                                </div>
                            </fieldset>
                        )}

                        {step === 1 && (
                            <fieldset className="space-y-5">
                                <legend className="text-2xl font-semibold">Your web address</legend>
                                <div>
                                    <label htmlFor="agency_name" className="font-medium">
                                        {solo ? 'Your business name' : 'Agency name'}
                                        <Req />
                                    </label>
                                    {solo && (
                                        <p className="text-brand-muted mt-1 text-sm">
                                            The name buyers and sellers see. Most agents use their own name, like Alex Morgan Real Estate.
                                        </p>
                                    )}
                                    <input
                                        id="agency_name"
                                        autoComplete="organization"
                                        className={field}
                                        value={data.agency_name}
                                        onChange={(e) => setData('agency_name', e.target.value)}
                                    />
                                    <InputError message={errors.agency_name} className="mt-1" />
                                </div>
                                <div>
                                    <label htmlFor="slug" className="font-medium">
                                        Web address
                                    </label>
                                    <div className="border-brand-line focus-within:ring-brand-green mt-1.5 flex items-center overflow-hidden rounded-xl border bg-white focus-within:ring-2">
                                        <span className="text-brand-muted pl-4">https://</span>
                                        <input
                                            id="slug"
                                            className="min-w-0 flex-1 bg-transparent px-1 py-3 outline-none"
                                            value={data.slug}
                                            aria-describedby="slug-status slug-help"
                                            onChange={(e) => {
                                                setSlugTouched(true);
                                                setData('slug', toAddress(e.target.value));
                                            }}
                                        />
                                        <span className="text-brand-muted pr-4">.{addressBase}</span>
                                    </div>
                                    <p id="slug-status" className="mt-1.5 text-sm" aria-live="polite">
                                        {address.state === 'checking' && (
                                            <span className="text-brand-muted inline-flex items-center gap-1">
                                                <LoaderCircle className="size-4 animate-spin" aria-hidden="true" /> Checking…
                                            </span>
                                        )}
                                        {address.state === 'done' && address.result?.available && (
                                            <span className="text-tone-green-fg inline-flex items-center gap-1 font-semibold">
                                                <CircleCheck className="size-4" aria-hidden="true" /> {host} is available
                                            </span>
                                        )}
                                        {address.state === 'done' && address.result && !address.result.available && (
                                            <span className="text-tone-red-fg inline-flex flex-wrap items-center gap-1">
                                                <CircleAlert className="size-4" aria-hidden="true" /> {address.result.reason}
                                                {address.result.suggestion !== data.slug && (
                                                    <button
                                                        type="button"
                                                        className="ml-1 font-semibold underline"
                                                        onClick={() => {
                                                            setSlugTouched(true);
                                                            setData('slug', address.result!.suggestion);
                                                        }}
                                                    >
                                                        Use {address.result.suggestion}.{addressBase}
                                                    </button>
                                                )}
                                            </span>
                                        )}
                                    </p>
                                    <InputError message={errors.slug} className="mt-1" />
                                    <p id="slug-help" className="text-brand-muted mt-3 text-sm">
                                        This is where buyers and sellers find your website. Pick it carefully: to change it later, ask our support
                                        team. You can also add your own domain, like youragency.com.au, on{' '}
                                        {solo ? 'Solo Pro and Solo Max' : 'Pro and Network'}.
                                    </p>
                                </div>
                            </fieldset>
                        )}

                        {step === 2 && (
                            <fieldset>
                                <legend className="text-2xl font-semibold">Your website</legend>
                                <p className="text-brand-muted mt-1">
                                    Pick a design. Your website goes live with it straight away, with your agency’s name and team. Change anything in
                                    the website builder, or pick another design, any time.
                                </p>
                                <div className="mt-5 grid gap-4 sm:grid-cols-2" role="radiogroup" aria-label="Website design">
                                    {offered.map((t) => (
                                        <label
                                            key={t.key}
                                            className={cn(
                                                'block cursor-pointer overflow-hidden rounded-2xl border bg-white',
                                                data.template === t.key ? 'border-brand-green ring-brand-green ring-2' : 'border-brand-line',
                                            )}
                                        >
                                            <img src={t.image} alt={`${t.name} design`} className="aspect-[4/3] w-full object-cover" loading="lazy" />
                                            <span className="flex items-start gap-3 p-4">
                                                <input
                                                    type="radio"
                                                    name="template"
                                                    value={t.key}
                                                    checked={data.template === t.key}
                                                    onChange={() => setData('template', t.key)}
                                                    className="mt-1 size-4"
                                                />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block font-semibold">{t.name}</span>
                                                    <span className="text-brand-muted block text-sm">{t.description}</span>
                                                    <a
                                                        href={`/agencies/join/designs/${t.key}?name=${encodeURIComponent(data.agency_name)}`}
                                                        target="_blank"
                                                        rel="opener"
                                                        onClick={(e) => e.stopPropagation()}
                                                        className="mt-2 inline-flex min-h-10 items-center gap-1 text-sm font-semibold underline"
                                                    >
                                                        Preview the full page{' '}
                                                        <span className="sr-only">of the {t.name} design (opens in a new tab)</span>
                                                    </a>
                                                </span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.template} className="mt-2" />
                            </fieldset>
                        )}

                        <div className={step === 3 ? '' : 'hidden'}>
                            <div className="space-y-4">
                                <h2 className="text-xl font-semibold">{solo ? 'Your business and licence' : 'Your agency'}</h2>
                                <p className="text-brand-muted text-sm">
                                    Fields marked <span className="text-tone-red-fg font-semibold">*</span> are required.
                                </p>
                                <div>
                                    <label htmlFor="abn" className="font-medium">
                                        ABN
                                        <Req />
                                    </label>
                                    <input
                                        id="abn"
                                        inputMode="numeric"
                                        className={field}
                                        value={data.abn}
                                        onChange={(e) => setData('abn', e.target.value)}
                                        aria-describedby="abn-status"
                                    />
                                    <p id="abn-status" className="text-brand-muted mt-1 text-sm" aria-live="polite">
                                        {abn.state === 'checking' && (
                                            <span className="inline-flex items-center gap-1">
                                                <LoaderCircle className="size-4 animate-spin" aria-hidden="true" /> Checking the ABN…
                                            </span>
                                        )}
                                        {abn.state === 'invalid' && <span className="text-tone-red-fg">That is not a valid ABN.</span>}
                                        {abn.state === 'found' && abn.details && (
                                            <span className={abn.details.active ? 'text-tone-green-fg' : 'text-tone-red-fg'}>
                                                {abn.details.entity_name} · {abn.details.active ? 'Active' : 'Cancelled'} ·{' '}
                                                {abn.details.gst_registered ? 'Registered for GST' : 'Not registered for GST'}
                                            </span>
                                        )}
                                    </p>
                                    <InputError message={errors.abn} className="mt-1" />
                                    <TestAbnHint onUse={(v) => setData('abn', v)} />
                                </div>
                                {(!abnLookup || abn.state === 'unknown') && (
                                    <>
                                        <div>
                                            <label htmlFor="legal_name" className="font-medium">
                                                Legal business name
                                            </label>
                                            <input
                                                id="legal_name"
                                                className={field}
                                                value={data.legal_name}
                                                onChange={(e) => setData('legal_name', e.target.value)}
                                            />
                                            <InputError message={errors.legal_name} className="mt-1" />
                                        </div>
                                        <label htmlFor="gst_registered" className="flex items-center gap-2">
                                            <input
                                                id="gst_registered"
                                                type="checkbox"
                                                className="size-4"
                                                checked={data.gst_registered}
                                                onChange={(e) => setData('gst_registered', e.target.checked)}
                                            />
                                            Registered for GST
                                        </label>
                                    </>
                                )}
                                <div className="grid gap-4 sm:grid-cols-[1fr_9rem]">
                                    <div>
                                        <label htmlFor="licence_number" className="font-medium">
                                            {solo ? 'Your real estate licence number' : 'Agency licence number'}
                                            <Req />
                                        </label>
                                        <input
                                            id="licence_number"
                                            className={field}
                                            value={data.licence_number}
                                            onChange={(e) => setData('licence_number', e.target.value)}
                                        />
                                        <InputError message={errors.licence_number} className="mt-1" />
                                    </div>
                                    <div>
                                        <label htmlFor="licence_state" className="font-medium">
                                            State
                                            <Req />
                                        </label>
                                        <select
                                            id="licence_state"
                                            className={field}
                                            value={data.licence_state}
                                            onChange={(e) => setData('licence_state', e.target.value)}
                                        >
                                            <option value="">Choose</option>
                                            {states.map((s) => (
                                                <option key={s} value={s}>
                                                    {s}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.licence_state} className="mt-1" />
                                    </div>
                                </div>
                                <div>
                                    <label htmlFor="phone" className="font-medium">
                                        {solo ? 'Your phone' : 'Office phone'}
                                        <Req />
                                    </label>
                                    <input
                                        id="phone"
                                        type="tel"
                                        autoComplete="tel"
                                        className={field}
                                        value={data.phone}
                                        onChange={(e) => setData('phone', e.target.value)}
                                    />
                                    <InputError message={errors.phone} className="mt-1" />
                                </div>

                                {!signedIn && (
                                    <>
                                        <h2 className="pt-2 text-xl font-semibold">You</h2>
                                        <div>
                                            <label htmlFor="name" className="font-medium">
                                                Your name
                                                <Req />
                                            </label>
                                            <input
                                                id="name"
                                                autoComplete="name"
                                                className={field}
                                                value={data.name}
                                                onChange={(e) => setData('name', e.target.value)}
                                            />
                                            <InputError message={errors.name} className="mt-1" />
                                        </div>
                                        <div>
                                            <label htmlFor="email" className="font-medium">
                                                Work email
                                                <Req />
                                            </label>
                                            <input
                                                id="email"
                                                type="email"
                                                autoComplete="email"
                                                className={field}
                                                value={data.email}
                                                onChange={(e) => setData('email', e.target.value)}
                                            />
                                            <InputError message={errors.email} className="mt-1" />
                                        </div>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label htmlFor="password" className="font-medium">
                                                    Password
                                                    <Req />
                                                </label>
                                                <PasswordInput
                                                    id="password"
                                                    autoComplete="new-password"
                                                    className={field}
                                                    value={data.password}
                                                    onChange={(e) => setData('password', e.target.value)}
                                                />
                                                <InputError message={errors.password} className="mt-1" />
                                            </div>
                                            <div>
                                                <label htmlFor="password_confirmation" className="font-medium">
                                                    Confirm password
                                                    <Req />
                                                </label>
                                                <PasswordInput
                                                    id="password_confirmation"
                                                    autoComplete="new-password"
                                                    className={field}
                                                    value={data.password_confirmation}
                                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                                />
                                            </div>
                                        </div>
                                    </>
                                )}

                                <div className="hidden" aria-hidden="true">
                                    <label htmlFor="website">Website</label>
                                    <input
                                        id="website"
                                        tabIndex={-1}
                                        autoComplete="off"
                                        value={data.website}
                                        onChange={(e) => setData('website', e.target.value)}
                                    />
                                </div>

                                {solo && (
                                    <>
                                        <label htmlFor="own_licence" className="bg-brand-mint flex items-start gap-2 rounded-2xl p-4 text-sm">
                                            <input
                                                id="own_licence"
                                                type="checkbox"
                                                className="mt-0.5 size-4"
                                                checked={data.own_licence}
                                                onChange={(e) => setData('own_licence', e.target.checked)}
                                            />
                                            <span>
                                                <Req /> <strong>My licence lets me trade in my own name.</strong> A salesperson or agent’s
                                                representative registration must work under a licensed agent, so it isn’t enough for a solo plan. We
                                                check your licence before your listings go to the portals.
                                            </span>
                                        </label>
                                        <InputError message={errors.own_licence} />
                                    </>
                                )}
                                <label htmlFor="terms" className="flex items-start gap-2 text-sm">
                                    <input
                                        id="terms"
                                        type="checkbox"
                                        className="mt-0.5 size-4"
                                        checked={data.terms}
                                        onChange={(e) => setData('terms', e.target.checked)}
                                    />
                                    <span>
                                        <Req /> I agree to the{' '}
                                        <a href="/terms" className="underline">
                                            terms
                                        </a>{' '}
                                        and{' '}
                                        <a href="/privacy" className="underline">
                                            privacy policy
                                        </a>
                                        .
                                    </span>
                                </label>
                                <InputError message={errors.terms} />
                                <label htmlFor="ref" className="block text-sm">
                                    <span className="font-medium">Referral code (optional)</span>
                                    <input
                                        id="ref"
                                        className="border-brand-line mt-1 block min-h-11 w-full max-w-xs rounded-xl border px-3 uppercase"
                                        maxLength={16}
                                        value={data.ref}
                                        onChange={(e) => setData('ref', e.target.value)}
                                    />
                                </label>
                                <label htmlFor="sre_feed" className="flex items-start gap-2 text-sm">
                                    <input
                                        id="sre_feed"
                                        type="checkbox"
                                        className="mt-0.5 size-4"
                                        checked={data.sre_feed}
                                        onChange={(e) => setData('sre_feed', e.target.checked)}
                                    />
                                    <span>
                                        <strong>Auto-publish my listings to socialrealestate.ai</strong>. Free on your plan; switch it off any time in
                                        Billing.
                                    </span>
                                </label>
                                {!signedIn && <Turnstile onToken={onToken} />}
                                <InputError message={errors['cf-turnstile-response']} />
                                {!signedIn && code.state === 'sent' && (
                                    <div className="bg-brand-mint rounded-2xl p-5" role="group" aria-labelledby="email-code-title">
                                        <h3 id="email-code-title" className="font-semibold">
                                            Confirm your email
                                        </h3>
                                        <p className="mt-1 text-sm">
                                            We emailed a 6-digit code to <strong>{code.to}</strong>. Enter it to create your account.
                                        </p>
                                        <label htmlFor="email_code" className="mt-3 block font-medium">
                                            6-digit code
                                            <Req />
                                        </label>
                                        <input
                                            id="email_code"
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            maxLength={6}
                                            className={cn(field, 'max-w-[12rem] text-lg tracking-[0.3em]')}
                                            value={data.email_code}
                                            onChange={(e) => setData('email_code', e.target.value.replace(/\D/g, ''))}
                                            aria-describedby={code.testCode ? 'email-code-test' : undefined}
                                        />
                                        {code.testCode && (
                                            <p id="email-code-test" className="text-brand-muted mt-1 text-sm">
                                                Test site: you can also enter 123456.
                                            </p>
                                        )}
                                        <InputError message={errors.email_code} className="mt-1" />
                                        <p className="mt-3 flex flex-wrap gap-4 text-sm">
                                            <button type="button" className="font-semibold underline" onClick={() => void sendCode()}>
                                                Send a new code
                                            </button>
                                            <button
                                                type="button"
                                                className="font-semibold underline"
                                                onClick={() => {
                                                    setCode({ state: 'idle' });
                                                    document.getElementById('email')?.focus();
                                                }}
                                            >
                                                Change email
                                            </button>
                                        </p>
                                    </div>
                                )}
                            </div>
                        </div>

                        {stepError && (
                            <p role="alert" className="text-tone-red-fg mt-5 font-medium">
                                {stepError}
                            </p>
                        )}
                        <div className="mt-8 flex flex-wrap items-center justify-between gap-3">
                            {step > 0 ? (
                                <button
                                    type="button"
                                    onClick={back}
                                    className="inline-flex min-h-12 items-center gap-2 rounded-full border px-5 font-semibold"
                                >
                                    <ArrowLeft className="size-4" aria-hidden="true" /> Back
                                </button>
                            ) : (
                                <span />
                            )}
                            {step < STEPS.length - 1 ? (
                                <button
                                    key="next"
                                    type="button"
                                    onClick={next}
                                    className="bg-brand-ink inline-flex min-h-12 items-center gap-2 rounded-full px-6 font-semibold text-white"
                                >
                                    Next: {stepTitle(step + 1)} <ArrowRight className="size-4" aria-hidden="true" />
                                </button>
                            ) : (
                                <button
                                    key="submit"
                                    type="submit"
                                    disabled={processing || code.state === 'sending'}
                                    className="bg-brand-ink min-h-12 rounded-full px-6 font-semibold text-white disabled:opacity-60"
                                >
                                    {processing
                                        ? solo
                                            ? 'Setting up your account…'
                                            : 'Setting up your agency…'
                                        : code.state === 'sending'
                                          ? 'Sending your code…'
                                          : !signedIn && code.state !== 'sent'
                                            ? 'Email me a code'
                                            : 'Start my free trial'}
                                </button>
                            )}
                        </div>
                        {!signedIn && step === 0 && (
                            <p className="text-brand-muted mt-4 text-sm">
                                Already on SoldSolo?{' '}
                                <Link href="/login" className="underline">
                                    Sign in first
                                </Link>
                            </p>
                        )}
                    </div>
                    {summary}
                </div>
            </form>
        </PlatformLayout>
    );
}
