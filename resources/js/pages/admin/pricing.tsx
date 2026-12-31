import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { type PricingModel, type TierPricing, quote } from '@/lib/plan-pricing';
import { type SharedData } from '@/types';

interface PlanRow {
    /** agency or solo (Sprint 69.1) */
    audience?: string;
    id: number;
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
    active: boolean;
    price_on_application?: boolean;
    pricing_model?: PricingModel;
    included_agents?: number | null;
    extra_agent_monthly_cents?: number;
    extra_agent_yearly_cents?: number;
    sre_feed_monthly_cents?: number;
    sre_feed_yearly_cents?: number;
    page_limit?: number | null;
    ai_allowance?: number | null;
    free_launches?: number;
    allowed_templates?: string[] | null;
}

interface PackageRow {
    id: number;
    slug: string;
    name: string;
    summary: string;
    price_cents: number;
    billing_note: string;
    features: string[];
    highlighted: boolean;
    active: boolean;
    is_addon?: boolean;
    channels?: string[];
    includes_sre?: boolean;
    photo_enhancements?: number;
    line_minutes_month?: number;
    line_texts_month?: number;
    audience?: string;
}

const CHANNEL_LABELS: Record<string, string> = { website: 'Our website', rea: 'realestate.com.au', domain: 'Domain', sre: 'socialrealestate.ai' };

interface SreReport {
    agency_discount_percent: number;
    seller_discount_percent: number;
    package_cost_cents?: number;
    referral_percent?: number;
    members: number;
    linked: number;
    seller_discount_cents: number;
    rows: { id: number; name: string; kind: string; account: string; summary: string; member: boolean; checked_at: string | null }[];
}

/** Sprint 31.1: the launch fee for listings through Soldly's portal accounts. */
interface PortalLaunchRules {
    fee_cents: number;
    recent: { agency: string; address: string; status: string; amount_cents: number; at: string | null }[];
}

function PortalLaunchEditor({ rules }: { rules: PortalLaunchRules }) {
    const { data, setData, put, processing, errors } = useForm({ fee: String(rules.fee_cents / 100) });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/portal-launches', { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="space-y-3">
            <p className="text-sm">
                Agencies without their own realestate.com.au or Domain account can list through Soldly's. This fee is charged once per listing, when
                it first goes live there, on the agency's next invoice. Each plan can include free launches a month.
            </p>
            <Field id="launch-fee" label="Launch fee ($, before GST)" error={errors.fee}>
                <input
                    id="launch-fee"
                    inputMode="decimal"
                    className={`${input} max-w-40`}
                    value={data.fee}
                    onChange={(e) => setData('fee', e.target.value)}
                />
            </Field>
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save launch fee
            </button>
            {rules.recent.length > 0 && (
                <table className="mt-2 w-full text-left text-sm">
                    <caption className="sr-only">Recent launches through Soldly</caption>
                    <thead>
                        <tr className="text-brand-muted">
                            <th className="py-1 font-medium">Agency</th>
                            <th className="py-1 font-medium">Listing</th>
                            <th className="py-1 font-medium">Charge</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rules.recent.map((l, i) => (
                            <tr key={i} className="border-brand-line border-t">
                                <td className="py-1">{l.agency}</td>
                                <td className="py-1">{l.address}</td>
                                <td className="py-1">{l.status === 'free' ? 'Free launch' : `${formatCents(l.amount_cents)} (${l.status})`}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </form>
    );
}

/** Sprint 70.1: what an agency pays HQ for an assisted seller lead. */
function LeadFeeEditor({ rules }: { rules: { fee_cents: number; credit_days: number; max_agents?: number; wait_hours?: number } }) {
    const { data, setData, put, processing, errors } = useForm({
        fee: String(rules.fee_cents / 100),
        max_agents: String(rules.max_agents ?? 3),
        wait_hours: String(rules.wait_hours ?? 4),
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/lead-fee', { preserveScroll: true });
    };
    const free = Number(data.fee) === 0;
    return (
        <form onSubmit={submit} className="space-y-3">
            <p className="text-sm">
                When a home owner asks for a local agent, they choose the verified agents who cover their suburb, and only those agents are told. If
                none accepts in time, the owner is asked to choose more. With a fee, the first to accept pays it on their agency&rsquo;s next invoice
                and gets the seller to themselves. They can ask for it back within {rules.credit_days} days if the seller can&rsquo;t be reached; you
                decide on the Assisted sellers page. Set $0 to keep leads free, shared by the first three agents.
            </p>
            <Field id="lead-fee" label="Lead fee ($, before GST)" error={errors.fee}>
                <input
                    id="lead-fee"
                    inputMode="decimal"
                    className={`${input} max-w-40`}
                    value={data.fee}
                    onChange={(e) => setData('fee', e.target.value)}
                    aria-describedby="lead-fee-note"
                />
            </Field>
            <p id="lead-fee-note" className="text-brand-muted text-sm">
                {free ? 'Leads are free and shared by up to three agents.' : 'One agency per lead. GST is added on the invoice.'}
            </p>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id="max-agents" label="Agents an owner can choose" error={errors.max_agents}>
                    <select
                        id="max-agents"
                        className={`${input} max-w-40`}
                        value={data.max_agents}
                        onChange={(e) => setData('max_agents', e.target.value)}
                    >
                        {['3', '4', '5'].map((n) => (
                            <option key={n} value={n}>
                                {n}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id="wait-hours" label="Hours before the owner is asked to choose more (business hours)" error={errors.wait_hours}>
                    <input
                        id="wait-hours"
                        inputMode="decimal"
                        className={`${input} max-w-40`}
                        value={data.wait_hours}
                        onChange={(e) => setData('wait_hours', e.target.value)}
                    />
                </Field>
            </div>
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save lead fee
            </button>
        </form>
    );
}

interface PricingProps {
    plans: PlanRow[];
    packages: PackageRow[];
    savings: { commission_rate: number; compare_package: string };
    /** The founding-agency offer on the home page (Sprint 52.2). */
    founding?: { enabled: boolean; places: number; months: number };
    /** HQ's booking page for live demos, such as GoHighLevel or Calendly (Sprint 52.4). */
    liveDemoUrl?: string;
    aiCredits?: {
        included: Record<string, number>;
        pack: { credits: number; price_cents: number };
        report?: {
            period: string;
            by_source: Record<string, number>;
            top: { agency: string; used: number; left: number }[];
            packs: number;
            pack_revenue_cents: number;
            out: number;
        };
    };
    gst?: { percent: number; registered: boolean; old_prices: { agency: string; plan: string; next_bill: string | null }[] };
    portalLaunches?: PortalLaunchRules;
    leadFee?: { fee_cents: number; credit_days: number; max_agents?: number; wait_hours?: number };
    /** Sprint 71.11: Twilio's list prices, for the private number's cost per package. */
    numberCosts?: NumberCosts;
    srePackagesEnabled?: boolean;
    templates?: { key: string; name: string }[];
    channels?: Record<string, string>;
    sre: SreReport;
    messaging: { allowance: Record<string, number>; overage_cents: Record<string, number>; seller_cap: number };
    id_checks?: { allowance: Record<string, number>; overage_cents: number };
    esign?: { allowance: Record<string, number>; overage_cents: number };
    proceeds?: { discharge_fee_cents: Record<string, number | null>; conveyancing_cents: number };
    contracts?: {
        partner_name: string;
        partner_email: string;
        prices_cents: Record<string, number>;
        orders: { id: number; address: string | null; state: string; status: string; label: string; due_at: string | null; overdue: boolean }[];
    };
}

const input =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 outline-none focus-visible:ring-2';

const statusText: Record<string, string> = {
    'lead-fee-saved': 'Lead fee saved.',
    'plan-saved': 'Agency plan saved.',
    'package-saved': 'Seller package saved.',
    'savings-saved': 'Savings calculator saved.',
    'founding-saved': 'Founding-agency offer saved.',
    'live-demo-saved': 'Live demo booking page saved.',
    'ai-credits-saved': 'AI credits saved. Agencies see the new amounts straight away.',
    'gst-saved': 'GST rate saved. New sign-ups pay it now; move existing subscriptions when you are ready.',
    'gst-moved': 'Subscriptions moved to the new prices from their next bill. Their principals have been emailed.',
    'messaging-saved': 'SMS and WhatsApp allowances and prices saved.',
    'id-checks-saved': 'Buyer ID check allowances and price saved.',
    'contracts-saved': 'Contract bundle partner and prices saved.',
    'contract-link-sent': 'A new private link is on its way to the partner. The old one no longer works.',
    'sre-saved': 'socialrealestate.ai member prices saved. Members’ subscriptions move to the new price at their next renewal.',
};

function lines(text: string): string[] {
    return text
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean);
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: React.ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            {children}
            <InputError message={error} className="mt-1" />
        </div>
    );
}

function Toggles({
    id,
    highlighted,
    active,
    set,
}: {
    id: string;
    highlighted: boolean;
    active: boolean;
    set: (k: 'highlighted' | 'active', v: boolean) => void;
}) {
    return (
        <div className="flex flex-wrap gap-5 text-sm">
            <label htmlFor={`${id}-hi`} className="inline-flex items-center gap-2">
                <input
                    id={`${id}-hi`}
                    type="checkbox"
                    className="size-4"
                    checked={highlighted}
                    onChange={(e) => set('highlighted', e.target.checked)}
                />
                Highlight as most popular
            </label>
            <label htmlFor={`${id}-on`} className="inline-flex items-center gap-2">
                <input id={`${id}-on`} type="checkbox" className="size-4" checked={active} onChange={(e) => set('active', e.target.checked)} />
                Shown on the site
            </label>
        </div>
    );
}

function PlanEditor({ plan, templates = [] }: { plan: PlanRow; templates?: { key: string; name: string }[] }) {
    const id = `plan-${plan.slug}`;
    const { data, setData, transform, put, processing, errors } = useForm({
        name: plan.name,
        summary: plan.summary,
        monthly_price: String(plan.monthly_price_cents / 100),
        yearly_price: String(plan.yearly_price_cents / 100),
        trial_days: String(plan.trial_days),
        max_offices: plan.max_offices === null ? '' : String(plan.max_offices),
        max_members: plan.max_members === null ? '' : String(plan.max_members),
        features: plan.features.join('\n'),
        highlighted: plan.highlighted,
        active: plan.active,
        price_on_application: plan.price_on_application ?? false,
        pricing_model: plan.pricing_model ?? 'flat',
        included_agents: plan.included_agents == null ? '' : String(plan.included_agents),
        extra_agent_monthly_price: String((plan.extra_agent_monthly_cents ?? 0) / 100),
        extra_agent_yearly_price: String((plan.extra_agent_yearly_cents ?? 0) / 100),
        sre_feed_monthly_price: String((plan.sre_feed_monthly_cents ?? 0) / 100),
        sre_feed_yearly_price: String((plan.sre_feed_yearly_cents ?? 0) / 100),
        page_limit: plan.page_limit == null ? '' : String(plan.page_limit),
        ai_allowance: plan.ai_allowance == null ? '' : String(plan.ai_allowance),
        free_launches: String(plan.free_launches ?? 0),
        all_templates: plan.allowed_templates == null,
        allowed_templates: plan.allowed_templates ?? [],
    });

    transform((d) => ({
        ...d,
        features: lines(d.features),
        max_offices: d.max_offices || null,
        max_members: d.max_members || null,
        included_agents: d.included_agents || null,
        page_limit: d.page_limit || null,
        ai_allowance: d.ai_allowance === '' ? null : d.ai_allowance,
        free_launches: Number(d.free_launches) || 0,
        allowed_templates: d.all_templates ? null : d.allowed_templates,
    }));

    const cents = (v: string) => Math.round((parseFloat(v) || 0) * 100);
    const preview: TierPricing = {
        name: data.name,
        monthly_price_cents: cents(data.monthly_price),
        yearly_price_cents: cents(data.yearly_price),
        pricing_model: data.pricing_model as PricingModel,
        included_agents: data.included_agents ? Number(data.included_agents) : null,
        extra_agent_monthly_cents: cents(data.extra_agent_monthly_price),
        extra_agent_yearly_cents: cents(data.extra_agent_yearly_price),
        sre_feed_monthly_cents: cents(data.sre_feed_monthly_price),
        sre_feed_yearly_cents: cents(data.sre_feed_yearly_price),
    };
    const unit = data.pricing_model === 'per_agent' ? ' per agent' : '';

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(`/admin/pricing/plans/${plan.id}`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="border-brand-line space-y-3 rounded-xl border p-4" aria-label={`${plan.name} plan`}>
            <div className="flex items-center justify-between">
                <h3 className="font-semibold">
                    {plan.name} · {formatCents(plan.monthly_price_cents)}/month{plan.pricing_model === 'per_agent' ? ' per agent' : ''}
                </h3>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id={`${id}-name`} label="Name" error={errors.name}>
                    <input id={`${id}-name`} className={input} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                </Field>
                <Field id={`${id}-summary`} label="Short description" error={errors.summary}>
                    <input id={`${id}-summary`} className={input} value={data.summary} onChange={(e) => setData('summary', e.target.value)} />
                </Field>
                <Field id={`${id}-model`} label="How it's charged" error={errors.pricing_model}>
                    <select
                        id={`${id}-model`}
                        className={input}
                        value={data.pricing_model}
                        onChange={(e) => setData('pricing_model', e.target.value as PricingModel)}
                    >
                        <option value="flat">One price for the agency</option>
                        <option value="per_agent">Per agent</option>
                        <option value="per_agency">Per agency, some agents included</option>
                    </select>
                </Field>
                {data.pricing_model === 'per_agency' ? (
                    <Field id={`${id}-inc`} label="Agents included" error={errors.included_agents}>
                        <input
                            id={`${id}-inc`}
                            inputMode="numeric"
                            className={input}
                            value={data.included_agents}
                            onChange={(e) => setData('included_agents', e.target.value)}
                        />
                    </Field>
                ) : (
                    <div />
                )}
                <Field id={`${id}-m`} label={`Monthly price${unit} ($, before GST)`} error={errors.monthly_price}>
                    <input
                        id={`${id}-m`}
                        inputMode="decimal"
                        className={input}
                        value={data.monthly_price}
                        onChange={(e) => setData('monthly_price', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-y`} label={`Yearly price${unit} ($, before GST)`} error={errors.yearly_price}>
                    <input
                        id={`${id}-y`}
                        inputMode="decimal"
                        className={input}
                        value={data.yearly_price}
                        onChange={(e) => setData('yearly_price', e.target.value)}
                    />
                </Field>
                {data.pricing_model === 'per_agency' && (
                    <>
                        <Field id={`${id}-xm`} label="Each extra agent, monthly ($)" error={errors.extra_agent_monthly_price}>
                            <input
                                id={`${id}-xm`}
                                inputMode="decimal"
                                className={input}
                                value={data.extra_agent_monthly_price}
                                onChange={(e) => setData('extra_agent_monthly_price', e.target.value)}
                            />
                        </Field>
                        <Field id={`${id}-xy`} label="Each extra agent, yearly ($)" error={errors.extra_agent_yearly_price}>
                            <input
                                id={`${id}-xy`}
                                inputMode="decimal"
                                className={input}
                                value={data.extra_agent_yearly_price}
                                onChange={(e) => setData('extra_agent_yearly_price', e.target.value)}
                            />
                        </Field>
                    </>
                )}
                <Field id={`${id}-sm`} label={`socialrealestate.ai feed, monthly${unit} ($, 0 = none)`} error={errors.sre_feed_monthly_price}>
                    <input
                        id={`${id}-sm`}
                        inputMode="decimal"
                        className={input}
                        value={data.sre_feed_monthly_price}
                        onChange={(e) => setData('sre_feed_monthly_price', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-sy`} label={`socialrealestate.ai feed, yearly${unit} ($)`} error={errors.sre_feed_yearly_price}>
                    <input
                        id={`${id}-sy`}
                        inputMode="decimal"
                        className={input}
                        value={data.sre_feed_yearly_price}
                        onChange={(e) => setData('sre_feed_yearly_price', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-t`} label="Free trial (days)" error={errors.trial_days}>
                    <input
                        id={`${id}-t`}
                        inputMode="numeric"
                        className={input}
                        value={data.trial_days}
                        onChange={(e) => setData('trial_days', e.target.value)}
                    />
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field id={`${id}-o`} label="Offices (empty = unlimited)" error={errors.max_offices}>
                        <input
                            id={`${id}-o`}
                            inputMode="numeric"
                            className={input}
                            value={data.max_offices}
                            onChange={(e) => setData('max_offices', e.target.value)}
                        />
                    </Field>
                    <Field id={`${id}-u`} label="Team (empty = unlimited)" error={errors.max_members}>
                        <input
                            id={`${id}-u`}
                            inputMode="numeric"
                            className={input}
                            value={data.max_members}
                            onChange={(e) => setData('max_members', e.target.value)}
                        />
                    </Field>
                </div>
            </div>
            <Field id={`${id}-f`} label="Features (one per line)" error={errors.features}>
                <textarea id={`${id}-f`} rows={6} className={input} value={data.features} onChange={(e) => setData('features', e.target.value)} />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id={`${id}-pages`} label="Website pages (empty = unlimited)" error={errors.page_limit}>
                    <input
                        id={`${id}-pages`}
                        inputMode="numeric"
                        className={input}
                        value={data.page_limit}
                        onChange={(e) => setData('page_limit', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-ai`} label="AI uses for pages a month (empty = default)" error={errors.ai_allowance}>
                    <input
                        id={`${id}-ai`}
                        inputMode="numeric"
                        className={input}
                        value={data.ai_allowance}
                        onChange={(e) => setData('ai_allowance', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-launches`} label="Free launches through Soldly a month" error={errors.free_launches}>
                    <input
                        id={`${id}-launches`}
                        inputMode="numeric"
                        className={input}
                        value={data.free_launches}
                        onChange={(e) => setData('free_launches', e.target.value)}
                    />
                </Field>
            </div>
            {templates.length > 0 && (
                <fieldset>
                    <legend className="text-sm font-medium">Ready-made websites on this plan</legend>
                    <label className="mt-1 flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={data.all_templates}
                            onChange={(e) => setData('all_templates', e.target.checked)}
                        />
                        All templates
                    </label>
                    {!data.all_templates && (
                        <div className="flex flex-wrap gap-x-5">
                            {templates.map((t) => (
                                <label key={t.key} className="flex min-h-10 items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        checked={data.allowed_templates.includes(t.key)}
                                        onChange={(e) =>
                                            setData(
                                                'allowed_templates',
                                                e.target.checked
                                                    ? [...data.allowed_templates, t.key]
                                                    : data.allowed_templates.filter((k) => k !== t.key),
                                            )
                                        }
                                    />
                                    {t.name}
                                </label>
                            ))}
                        </div>
                    )}
                </fieldset>
            )}
            {data.pricing_model !== 'flat' && (
                <table className="w-full max-w-md text-sm">
                    <caption className="text-left font-medium">Monthly price by number of agents</caption>
                    <thead>
                        <tr className="text-brand-muted">
                            <th scope="col" className="text-left font-normal">
                                Agents
                            </th>
                            <th scope="col" className="text-right font-normal">
                                Website
                            </th>
                            <th scope="col" className="text-right font-normal">
                                With SRE feed
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {[1, 3, 5, 10].map((n) => (
                            <tr key={n}>
                                <th scope="row" className="text-left font-normal">
                                    {n}
                                </th>
                                <td className="text-right">{formatCents(quote(preview, 'month', n, false).total_cents)}</td>
                                <td className="text-right">{formatCents(quote(preview, 'month', n, true).total_cents)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
            <Toggles id={id} highlighted={data.highlighted} active={data.active} set={(k, v) => setData(k, v)} />
            <label htmlFor={`${id}-poa`} className="inline-flex items-center gap-2 text-sm">
                <input
                    id={`${id}-poa`}
                    type="checkbox"
                    className="size-4"
                    checked={data.price_on_application}
                    onChange={(e) => setData('price_on_application', e.target.checked)}
                />
                Price on application: show “Book a call” (the MCS booking link) and never sell it online
            </label>
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save {plan.name}
            </button>
        </form>
    );
}

export interface NumberCosts {
    number_month: number;
    receive_minute: number;
    forward_minute: number;
    text_out: number;
    text_in: number;
}

/**
 * Sprint 71.11 (Srini, 31 Dec 2026): what a package's private-number limits cost us a month per listing, at Twilio's list
 * prices, if every minute is put through to the seller and every text is sent on. The top-up has no number rental.
 */
export function numberCostUsd(c: NumberCosts, minutes: number, texts: number, withNumber = true): number {
    return (withNumber ? c.number_month : 0) + minutes * (c.receive_minute + c.forward_minute) + texts * (c.text_out + c.text_in);
}

function NumberCost({ costs, minutes, texts, topUp = false }: { costs: NumberCosts; minutes: number; texts: number; topUp?: boolean }) {
    const usd = numberCostUsd(costs, minutes, texts, !topUp);
    return (
        <p className="text-brand-muted text-sm" aria-live="polite">
            {topUp ? 'If all of it is used, this costs us about ' : 'This costs us up to about '}
            <strong className="text-brand-ink">US${usd.toFixed(2)}</strong>
            {topUp ? '' : ' a month per listing'}, at Twilio&rsquo;s list prices
            {topUp ? '' : `, including the number (US$${costs.number_month.toFixed(2)})`}.
        </p>
    );
}

function PackageEditor({ pkg, costs }: { pkg: PackageRow; costs?: NumberCosts }) {
    const id = `pkg-${pkg.slug}`;
    const { data, setData, transform, put, processing, errors } = useForm({
        name: pkg.name,
        summary: pkg.summary,
        price: String(pkg.price_cents / 100),
        billing_note: pkg.billing_note,
        features: pkg.features.join('\n'),
        highlighted: pkg.highlighted,
        active: pkg.active,
        channels: pkg.channels ?? [],
        includes_sre: pkg.includes_sre ?? false,
        photo_enhancements: pkg.photo_enhancements ?? 0,
        line_minutes_month: pkg.line_minutes_month ?? 60,
        line_texts_month: pkg.line_texts_month ?? 100,
    });

    transform((d) => ({ ...d, features: lines(d.features) }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(`/admin/pricing/packages/${pkg.id}`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="border-brand-line space-y-3 rounded-xl border p-4" aria-label={`${pkg.name} package`}>
            <h3 className="font-semibold">
                {pkg.name} · {formatCents(pkg.price_cents)}
            </h3>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id={`${id}-name`} label="Name" error={errors.name}>
                    <input id={`${id}-name`} className={input} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                </Field>
                <Field id={`${id}-p`} label="Price ($, before GST)" error={errors.price}>
                    <input
                        id={`${id}-p`}
                        inputMode="decimal"
                        className={input}
                        value={data.price}
                        onChange={(e) => setData('price', e.target.value)}
                    />
                </Field>
                <Field id={`${id}-summary`} label="Short description" error={errors.summary}>
                    <input id={`${id}-summary`} className={input} value={data.summary} onChange={(e) => setData('summary', e.target.value)} />
                </Field>
                <Field id={`${id}-b`} label="Billing note" error={errors.billing_note}>
                    <input id={`${id}-b`} className={input} value={data.billing_note} onChange={(e) => setData('billing_note', e.target.value)} />
                </Field>
            </div>
            <Field id={`${id}-f`} label="Features (one per line)" error={errors.features}>
                <textarea id={`${id}-f`} rows={5} className={input} value={data.features} onChange={(e) => setData('features', e.target.value)} />
            </Field>
            {!pkg.is_addon && (
                <fieldset>
                    <legend className="text-sm font-medium">Listed on (shown to sellers)</legend>
                    <div className="mt-1 flex flex-wrap gap-x-5 gap-y-1">
                        {Object.entries(CHANNEL_LABELS).map(([key, label]) => (
                            <label key={key} className="flex min-h-10 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={data.channels.includes(key)}
                                    onChange={(e) =>
                                        setData('channels', e.target.checked ? [...data.channels, key] : data.channels.filter((c) => c !== key))
                                    }
                                />
                                {label}
                            </label>
                        ))}
                    </div>
                    <label className="mt-1 flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={data.includes_sre}
                            onChange={(e) => setData('includes_sre', e.target.checked)}
                        />
                        Includes SRE FlexSale (counted on the SRE statement)
                    </label>
                    <label className="mt-1 flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="number"
                            min={0}
                            max={200}
                            className="border-brand-line w-20 rounded-lg border px-2 py-1"
                            value={data.photo_enhancements}
                            onChange={(e) => setData('photo_enhancements', Number(e.target.value))}
                        />
                        AI-enhanced photos included per listing
                    </label>
                    <label className="mt-1 flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="number"
                            min={0}
                            max={2000}
                            className="border-brand-line w-20 rounded-lg border px-2 py-1"
                            value={data.line_minutes_month}
                            onChange={(e) => setData('line_minutes_month', Number(e.target.value))}
                        />
                        Private number: call minutes a month
                    </label>
                    <label className="mt-1 flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="number"
                            min={0}
                            max={5000}
                            className="border-brand-line w-20 rounded-lg border px-2 py-1"
                            value={data.line_texts_month}
                            onChange={(e) => setData('line_texts_month', Number(e.target.value))}
                        />
                        Private number: texts a month
                    </label>
                    {costs && <NumberCost costs={costs} minutes={data.line_minutes_month} texts={data.line_texts_month} />}
                </fieldset>
            )}
            {pkg.is_addon && pkg.slug === 'number-top-up' && (
                <fieldset>
                    <legend className="text-sm font-medium">What the seller gets for this month</legend>
                    <label className="mt-1 flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="number"
                            min={0}
                            max={2000}
                            className="border-brand-line w-20 rounded-lg border px-2 py-1"
                            value={data.line_minutes_month}
                            onChange={(e) => setData('line_minutes_month', Number(e.target.value))}
                        />
                        More call minutes
                    </label>
                    <label className="mt-1 flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="number"
                            min={0}
                            max={5000}
                            className="border-brand-line w-20 rounded-lg border px-2 py-1"
                            value={data.line_texts_month}
                            onChange={(e) => setData('line_texts_month', Number(e.target.value))}
                        />
                        More texts
                    </label>
                    {costs && <NumberCost costs={costs} minutes={data.line_minutes_month} texts={data.line_texts_month} topUp />}
                </fieldset>
            )}
            <Toggles id={id} highlighted={data.highlighted} active={data.active} set={(k, v) => setData(k, v)} />
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save {pkg.name}
            </button>
        </form>
    );
}

/** Credits each plan includes a month, and the top-up pack (Sprint 39.1). */
function AiCreditsEditor({ aiCredits, plans }: { aiCredits: NonNullable<PricingProps['aiCredits']>; plans: { slug: string; name: string }[] }) {
    const { data, setData, put, processing, errors } = useForm({
        included: Object.fromEntries(plans.map((p) => [p.slug, String(aiCredits.included[p.slug] ?? 0)])) as Record<string, string>,
        pack_credits: String(aiCredits.pack.credits),
        pack_price: String(aiCredits.pack.price_cents / 100),
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/ai-credits', { preserveScroll: true });
    };

    const r = aiCredits.report;
    const SOURCE_LABELS: Record<string, string> = {
        copilot: 'Ask (back office)',
        website_bot: 'Website bot',
        phone: 'Phone line',
        academy_simulator: 'Academy practice',
        academy_builder: 'Academy course builder',
    };

    return (
        <form onSubmit={submit} className="space-y-3 text-sm">
            {r && (
                <div className="bg-brand-cream rounded-xl p-3">
                    <p className="font-semibold">This month ({r.period})</p>
                    <p>
                        {Object.entries(r.by_source)
                            .map(([k, n]) => `${SOURCE_LABELS[k] ?? k}: ${n.toLocaleString('en-AU')}`)
                            .join(' · ')}
                    </p>
                    <p>
                        Packs sold: {r.packs} ({formatCents(r.pack_revenue_cents)} before GST) · Agencies that ran out: {r.out}
                    </p>
                    {r.top.length > 0 && (
                        <ul className="mt-2 space-y-0.5">
                            {r.top.map((t) => (
                                <li key={t.agency}>
                                    {t.agency}: {t.used.toLocaleString('en-AU')} used, {t.left.toLocaleString('en-AU')} left
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
            <p className="text-brand-muted">
                One website bot conversation or one back-office AI assistant request uses one credit. Included credits renew each month; bought
                credits never expire.
            </p>
            <div className="grid gap-3 sm:grid-cols-3">
                {plans.map((p) => (
                    <Field key={p.slug} id={`credits-${p.slug}`} label={`${p.name}: credits a month`} error={undefined}>
                        <input
                            id={`credits-${p.slug}`}
                            inputMode="numeric"
                            className={input}
                            value={data.included[p.slug] ?? ''}
                            onChange={(e) => setData('included', { ...data.included, [p.slug]: e.target.value })}
                        />
                    </Field>
                ))}
            </div>
            <div className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <Field id="pack-credits" label="Top-up pack: credits" error={errors.pack_credits}>
                    <input
                        id="pack-credits"
                        inputMode="numeric"
                        className={input}
                        value={data.pack_credits}
                        onChange={(e) => setData('pack_credits', e.target.value)}
                    />
                </Field>
                <Field id="pack-price" label="Top-up pack: price ($, before GST)" error={errors.pack_price}>
                    <input
                        id="pack-price"
                        inputMode="decimal"
                        className={input}
                        value={data.pack_price}
                        onChange={(e) => setData('pack_price', e.target.value)}
                    />
                </Field>
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save AI credits
                </button>
            </div>
        </form>
    );
}

/** GST added to Soldly's prices, and moving subscriptions still on older prices (Sprint 38.4). */
function GstEditor({ gst }: { gst: NonNullable<PricingProps['gst']> }) {
    const { data, setData, put, processing, errors } = useForm({ gst_percent: String(gst.percent) });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/gst', { preserveScroll: true });
    };
    const count = gst.old_prices.length;

    return (
        <div className="space-y-4 text-sm">
            <p className="text-brand-muted">
                Plan prices are shown before GST, and GST at this rate is added when agencies pay.
                {!gst.registered && ' The business is set as not registered for GST, so none is added.'}
            </p>
            <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
                <Field id="gst-percent" label="GST rate (%)" error={errors.gst_percent}>
                    <input
                        id="gst-percent"
                        inputMode="decimal"
                        className={input}
                        value={data.gst_percent}
                        onChange={(e) => setData('gst_percent', e.target.value)}
                    />
                </Field>
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save GST rate
                </button>
            </form>
            <div>
                <h3 className="font-semibold">Subscriptions on older prices: {count}</h3>
                {count === 0 ? (
                    <p className="text-brand-muted">Every paying agency is on the current prices.</p>
                ) : (
                    <>
                        <p className="text-brand-muted">
                            These agencies still pay their old price, with GST inside it. Moving them changes nothing today: their next bill is the
                            current price plus GST, and each principal gets an email first.
                        </p>
                        <ul className="mt-2 max-h-48 list-disc overflow-y-auto pl-5">
                            {gst.old_prices.map((o, i) => (
                                <li key={i}>
                                    {o.agency} ({o.plan}){o.next_bill ? `, next bill ${new Date(o.next_bill).toLocaleDateString('en-AU')}` : ''}
                                </li>
                            ))}
                        </ul>
                        <button
                            type="button"
                            className="border-brand-ink mt-3 min-h-10 rounded-full border px-5 font-semibold"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        `Move ${count} subscription${count === 1 ? '' : 's'} to the current prices plus GST from their next bill?`,
                                    )
                                ) {
                                    router.post('/admin/pricing/gst/move', {}, { preserveScroll: true });
                                }
                            }}
                        >
                            Move existing subscriptions
                        </button>
                    </>
                )}
            </div>
        </div>
    );
}

function LiveDemoEditor({ url }: { url: string }) {
    const { data, setData, put, processing, errors } = useForm({ url });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/live-demo', { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <p className="text-brand-muted text-sm">
                Every “Book a demo” and “Schedule a live demo” on the main site opens this page in a new tab, such as your GoHighLevel or Calendly
                booking page. Leave it empty to use the demo page on this site.
            </p>
            <div className="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                <Field id="live-demo-url" label="Booking page (https)" error={errors.url}>
                    <input
                        id="live-demo-url"
                        type="url"
                        inputMode="url"
                        placeholder="https://calendly.com/your-team/demo"
                        className={input}
                        value={data.url}
                        onChange={(e) => setData('url', e.target.value)}
                    />
                </Field>
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save link
                </button>
            </div>
        </form>
    );
}

function FoundingEditor({ founding }: { founding: NonNullable<PricingProps['founding']> }) {
    const { data, setData, put, processing, errors } = useForm({
        enabled: founding.enabled,
        places: String(founding.places),
        months: String(founding.months),
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/founding', { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <p className="text-brand-muted text-sm">
                Shown on the home page while it is on and places are left. Places taken are the agencies live on the platform. Agree the offer before
                switching it on: the page promises the launch price for the months you set.
            </p>
            <label className="flex items-center gap-3">
                <input type="checkbox" className="size-5" checked={data.enabled} onChange={(e) => setData('enabled', e.target.checked)} />
                <span className="font-medium">Show the founding-agency offer on the home page</span>
            </label>
            <div className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <Field id="founding-places" label="Founding places" error={errors.places}>
                    <input
                        id="founding-places"
                        inputMode="numeric"
                        className={input}
                        value={data.places}
                        onChange={(e) => setData('places', e.target.value)}
                    />
                </Field>
                <Field id="founding-months" label="Launch price kept for (months)" error={errors.months}>
                    <input
                        id="founding-months"
                        inputMode="numeric"
                        className={input}
                        value={data.months}
                        onChange={(e) => setData('months', e.target.value)}
                    />
                </Field>
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save offer
                </button>
            </div>
        </form>
    );
}

function SavingsEditor({ savings, packages }: { savings: PricingProps['savings']; packages: PackageRow[] }) {
    const { data, setData, put, processing, errors } = useForm({
        commission_percent: String(Math.round(savings.commission_rate * 10000) / 100),
        compare_package: savings.compare_package,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/savings', { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <Field id="commission" label="Typical agent commission (%)" error={errors.commission_percent}>
                <input
                    id="commission"
                    inputMode="decimal"
                    className={input}
                    value={data.commission_percent}
                    onChange={(e) => setData('commission_percent', e.target.value)}
                />
            </Field>
            <Field id="compare" label="Compare against package" error={errors.compare_package}>
                <select id="compare" className={input} value={data.compare_package} onChange={(e) => setData('compare_package', e.target.value)}>
                    {packages.map((p) => (
                        <option key={p.slug} value={p.slug}>
                            {p.name}
                        </option>
                    ))}
                </select>
            </Field>
            <button
                type="submit"
                disabled={processing}
                className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
            >
                Save calculator
            </button>
        </form>
    );
}

function SreEditor({ sre }: { sre: SreReport }) {
    const { data, setData, put, processing, errors } = useForm({
        agency_discount_percent: String(sre.agency_discount_percent),
        seller_discount_percent: String(sre.seller_discount_percent),
        package_cost: String((sre.package_cost_cents ?? 0) / 100),
        referral_percent: String(sre.referral_percent ?? 0),
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/pricing/socialrealestate', { preserveScroll: true });
    };

    return (
        <div className="grid gap-4">
            <form onSubmit={submit} className="grid gap-3 sm:grid-cols-[1fr_1fr_1fr_1fr_auto] sm:items-end">
                <Field id="sre-agency" label="Off agency subscriptions (%)" error={errors.agency_discount_percent}>
                    <input
                        id="sre-agency"
                        inputMode="numeric"
                        className={input}
                        value={data.agency_discount_percent}
                        onChange={(e) => setData('agency_discount_percent', e.target.value)}
                    />
                </Field>
                <Field id="sre-seller" label="Off seller packages (%)" error={errors.seller_discount_percent}>
                    <input
                        id="sre-seller"
                        inputMode="numeric"
                        className={input}
                        value={data.seller_discount_percent}
                        onChange={(e) => setData('seller_discount_percent', e.target.value)}
                    />
                </Field>
                <Field id="sre-cost" label="Paid to SRE per Soldly package ($)" error={(errors as Record<string, string | undefined>).package_cost}>
                    <input
                        id="sre-cost"
                        inputMode="decimal"
                        className={input}
                        value={data.package_cost}
                        onChange={(e) => setData('package_cost', e.target.value)}
                    />
                </Field>
                <Field
                    id="sre-referral"
                    label="Referral fee from SRE (%, 0 = off)"
                    error={(errors as Record<string, string | undefined>).referral_percent}
                >
                    <input
                        id="sre-referral"
                        inputMode="decimal"
                        className={input}
                        value={data.referral_percent}
                        onChange={(e) => setData('referral_percent', e.target.value)}
                    />
                </Field>
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save member prices
                </button>
            </form>
            <p className="text-sm">
                <a href="/admin/sre-statement" className="text-brand-green font-semibold underline">
                    Monthly SRE statement
                </a>
                : what Soldly owes socialrealestate.ai, checked against their figures.
            </p>
            <p className="text-sm">
                <a href="/admin/partner-statements" className="text-brand-green font-semibold underline">
                    Partner revenue statement
                </a>
                : each month's revenue and the split between the partners, checked against Stripe.
            </p>
            <p className="text-brand-muted text-sm">
                {sre.members} members of {sre.linked} linked accounts · seller packages discounted by {formatCents(sre.seller_discount_cents)} so far
            </p>
            {sre.rows.length > 0 && (
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="text-brand-muted">
                            <th className="py-1 font-medium">Who</th>
                            <th className="py-1 font-medium">socialrealestate.ai account</th>
                            <th className="py-1 font-medium">Plan</th>
                        </tr>
                    </thead>
                    <tbody>
                        {sre.rows.map((r) => (
                            <tr key={r.id} className="border-brand-line border-t">
                                <td className="py-1.5">
                                    {r.name} <span className="text-brand-muted">({r.kind})</span>
                                </td>
                                <td className="py-1.5">{r.account}</td>
                                <td className={`py-1.5 ${r.member ? 'text-tone-green-fg' : ''}`}>{r.summary}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>
    );
}

function IdCheckEditor({
    idChecks,
    plans,
    url = '/admin/pricing/id-checks',
    unit = 'ID checks',
    one = 'ID check',
}: {
    idChecks: NonNullable<PricingProps['id_checks']>;
    plans: PlanRow[];
    url?: string;
    unit?: string;
    one?: string;
}) {
    const { data, setData, put, processing, errors } = useForm({
        allowance: Object.fromEntries(plans.map((p) => [p.slug, String(idChecks.allowance[p.slug] ?? 0)])),
        overage_cents: String(idChecks.overage_cents),
    });

    return (
        <form
            className="grid gap-3 sm:grid-cols-3"
            onSubmit={(e) => {
                e.preventDefault();
                put(url, { preserveScroll: true });
            }}
        >
            {plans.map((p) => (
                <Field key={p.slug} id={`${url}-${p.slug}`} label={`${p.name}: ${unit} a month`} error={undefined}>
                    <input
                        id={`${url}-${p.slug}`}
                        inputMode="numeric"
                        className={input}
                        value={data.allowance[p.slug] ?? '0'}
                        onChange={(e) => setData('allowance', { ...data.allowance, [p.slug]: e.target.value })}
                    />
                </Field>
            ))}
            <Field id={`${url}-over`} label={`Each extra ${one} (cents)`} error={errors.overage_cents}>
                <input
                    id={`${url}-over`}
                    inputMode="numeric"
                    className={input}
                    value={data.overage_cents}
                    onChange={(e) => setData('overage_cents', e.target.value)}
                />
            </Field>
            <div className="sm:col-span-3">
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save {unit}
                </button>
            </div>
        </form>
    );
}

function ProceedsEditor({ proceeds }: { proceeds: NonNullable<PricingProps['proceeds']> }) {
    const states = ['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];
    const { data, setData, put, processing, errors } = useForm({
        discharge_fee_cents: Object.fromEntries(
            states.map((s) => [
                s,
                proceeds.discharge_fee_cents[s] === null || proceeds.discharge_fee_cents[s] === undefined
                    ? ''
                    : String(proceeds.discharge_fee_cents[s]),
            ]),
        ),
        conveyancing_cents: String(proceeds.conveyancing_cents),
    });

    return (
        <form
            className="grid gap-3 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                put('/admin/pricing/proceeds', { preserveScroll: true });
            }}
        >
            {states.map((s) => (
                <Field key={s} id={`discharge-${s}`} label={`${s}: discharge registration (cents)`} error={undefined}>
                    <input
                        id={`discharge-${s}`}
                        inputMode="numeric"
                        className={input}
                        value={data.discharge_fee_cents[s] ?? ''}
                        placeholder="Unknown"
                        onChange={(e) => setData('discharge_fee_cents', { ...data.discharge_fee_cents, [s]: e.target.value })}
                    />
                </Field>
            ))}
            <Field id="conveyancing" label="Typical conveyancing (cents)" error={errors.conveyancing_cents}>
                <input
                    id="conveyancing"
                    inputMode="numeric"
                    className={input}
                    value={data.conveyancing_cents}
                    onChange={(e) => setData('conveyancing_cents', e.target.value)}
                />
            </Field>
            <div className="sm:col-span-4">
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save selling costs
                </button>
            </div>
        </form>
    );
}

/** The contract bundle partner and prices (Sprint 17.1), with the latest jobs. */
function ContractsEditor({ contracts }: { contracts: NonNullable<PricingProps['contracts']> }) {
    const states = ['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];
    const { data, setData, put, processing, errors } = useForm({
        partner_name: contracts.partner_name,
        partner_email: contracts.partner_email,
        prices_cents: Object.fromEntries(states.map((s) => [s, String(contracts.prices_cents[s] ?? 0)])),
    });
    const resend = useForm({});

    return (
        <>
            <form
                className="grid gap-3 sm:grid-cols-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    put('/admin/pricing/contracts', { preserveScroll: true });
                }}
            >
                <div className="sm:col-span-2">
                    <Field id="contract-partner" label="Partner conveyancing firm" error={errors.partner_name}>
                        <input
                            id="contract-partner"
                            className={input}
                            value={data.partner_name}
                            onChange={(e) => setData('partner_name', e.target.value)}
                        />
                    </Field>
                </div>
                <div className="sm:col-span-2">
                    <Field id="contract-email" label="Partner's email (gets each job's private link)" error={errors.partner_email}>
                        <input
                            id="contract-email"
                            type="email"
                            className={input}
                            value={data.partner_email}
                            placeholder="Needed before sellers can order"
                            onChange={(e) => setData('partner_email', e.target.value)}
                        />
                    </Field>
                </div>
                {states.map((s) => (
                    <Field key={s} id={`contract-${s}`} label={`${s} price incl. GST (cents)`} error={undefined}>
                        <input
                            id={`contract-${s}`}
                            inputMode="numeric"
                            className={input}
                            value={data.prices_cents[s] ?? ''}
                            onChange={(e) => setData('prices_cents', { ...data.prices_cents, [s]: e.target.value })}
                        />
                    </Field>
                ))}
                <div className="sm:col-span-4">
                    <button
                        type="submit"
                        disabled={processing}
                        className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                    >
                        Save contract bundle
                    </button>
                </div>
            </form>
            {contracts.orders.length > 0 && (
                <div className="mt-5 overflow-x-auto">
                    <table className="w-full min-w-[560px] text-left text-sm">
                        <caption className="mb-2 text-left font-medium">Latest contract jobs</caption>
                        <thead className="text-brand-muted">
                            <tr>
                                <th scope="col" className="py-2 pr-4 font-medium">
                                    Property
                                </th>
                                <th scope="col" className="py-2 pr-4 font-medium">
                                    Status
                                </th>
                                <th scope="col" className="py-2 pr-4 font-medium">
                                    Due
                                </th>
                                <th scope="col" className="py-2 font-medium">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {contracts.orders.map((o) => (
                                <tr key={o.id} className="border-brand-line border-t">
                                    <td className="py-2 pr-4">
                                        {o.address} ({o.state})
                                    </td>
                                    <td className="py-2 pr-4">
                                        {o.label}
                                        {o.overdue && <span className="text-tone-red-fg"> · overdue</span>}
                                    </td>
                                    <td className="py-2 pr-4">
                                        {o.due_at
                                            ? new Date(o.due_at).toLocaleDateString('en-AU', {
                                                  day: 'numeric',
                                                  month: 'short',
                                                  timeZone: 'Australia/Sydney',
                                              })
                                            : '-'}
                                    </td>
                                    <td className="py-2">
                                        {['ordered', 'in_progress'].includes(o.status) && (
                                            <button
                                                type="button"
                                                disabled={resend.processing}
                                                onClick={() => resend.post(`/admin/contracts/${o.id}/resend`, { preserveScroll: true })}
                                                className="text-brand-green text-sm font-medium underline"
                                            >
                                                Send the partner a new link
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </>
    );
}

function MessagingEditor({ messaging, plans }: { messaging: PricingProps['messaging']; plans: PlanRow[] }) {
    const { data, setData, put, processing, errors } = useForm({
        allowance: Object.fromEntries(plans.map((p) => [p.slug, String(messaging.allowance[p.slug] ?? 0)])),
        overage_cents: { sms: String(messaging.overage_cents.sms ?? 8), whatsapp: String(messaging.overage_cents.whatsapp ?? 10) },
        seller_cap: String(messaging.seller_cap),
    });

    return (
        <form
            className="grid gap-3 sm:grid-cols-3"
            onSubmit={(e) => {
                e.preventDefault();
                put('/admin/pricing/messaging', { preserveScroll: true });
            }}
        >
            {plans.map((p) => (
                <Field key={p.slug} id={`allow-${p.slug}`} label={`${p.name}: messages a month`} error={undefined}>
                    <input
                        id={`allow-${p.slug}`}
                        inputMode="numeric"
                        className={input}
                        value={data.allowance[p.slug] ?? '0'}
                        onChange={(e) => setData('allowance', { ...data.allowance, [p.slug]: e.target.value })}
                    />
                </Field>
            ))}
            <Field id="over-sms" label="Each extra SMS part (cents)" error={(errors as Record<string, string>)['overage_cents.sms']}>
                <input
                    id="over-sms"
                    inputMode="numeric"
                    className={input}
                    value={data.overage_cents.sms}
                    onChange={(e) => setData('overage_cents', { ...data.overage_cents, sms: e.target.value })}
                />
            </Field>
            <Field id="over-wa" label="Each extra WhatsApp (cents)" error={(errors as Record<string, string>)['overage_cents.whatsapp']}>
                <input
                    id="over-wa"
                    inputMode="numeric"
                    className={input}
                    value={data.overage_cents.whatsapp}
                    onChange={(e) => setData('overage_cents', { ...data.overage_cents, whatsapp: e.target.value })}
                />
            </Field>
            <Field id="seller-cap" label="Private sale: messages included" error={errors.seller_cap}>
                <input
                    id="seller-cap"
                    inputMode="numeric"
                    className={input}
                    value={data.seller_cap}
                    onChange={(e) => setData('seller_cap', e.target.value)}
                />
            </Field>
            <div className="sm:col-span-3">
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save messaging
                </button>
            </div>
        </form>
    );
}

/** Super admin: agency plans, seller packages and the savings calculator. */
export default function Pricing({
    plans,
    packages,
    savings,
    founding,
    liveDemoUrl,
    aiCredits,
    gst,
    portalLaunches,
    leadFee,
    numberCosts,
    srePackagesEnabled = false,
    templates,
    sre,
    messaging,
    id_checks,
    esign,
    proceeds,
    contracts,
}: PricingProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="admin" title="Plans and pricing">
            <PageHeader
                title="Plans and pricing"
                description="Changes show on the public sites straight away and are recorded in the audit trail."
                actions={
                    <a href="/admin/pay-later" className="text-brand-green font-medium underline">
                        Pay at settlement
                    </a>
                }
            />
            {flash.status && statusText[flash.status] && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl px-4 py-3 text-sm font-medium">
                    {statusText[flash.status]}
                </p>
            )}
            <div className="space-y-5">
                {gst && (
                    <SectionCard title="GST">
                        <GstEditor gst={gst} />
                    </SectionCard>
                )}
                {aiCredits && (
                    <SectionCard title="AI credits">
                        <AiCreditsEditor aiCredits={aiCredits} plans={plans.map((p) => ({ slug: p.slug, name: p.name }))} />
                    </SectionCard>
                )}
                <SectionCard title="Agency plans (before GST)">
                    <div className="grid gap-4 xl:grid-cols-3">
                        {plans
                            .filter((plan) => plan.audience !== 'solo')
                            .map((plan) => (
                                <PlanEditor key={plan.id} plan={plan} templates={templates} />
                            ))}
                    </div>
                </SectionCard>
                {plans.some((plan) => plan.audience === 'solo') && (
                    <SectionCard title="Solo agent plans (before GST)">
                        <p className="text-brand-muted mb-4 text-sm">
                            For licensed agents who trade in their own name: one person and one office, with no private-sale packages.
                        </p>
                        <div className="grid gap-4 xl:grid-cols-3">
                            {plans
                                .filter((plan) => plan.audience === 'solo')
                                .map((plan) => (
                                    <PlanEditor key={plan.id} plan={plan} templates={templates} />
                                ))}
                        </div>
                    </SectionCard>
                )}
                <SectionCard title="Seller packages (SoldSolo's own storefront)">
                    <div className="grid gap-4 xl:grid-cols-2">
                        {packages
                            .filter((pkg) => pkg.audience !== 'rental')
                            .map((pkg) => (
                                <PackageEditor key={pkg.id} pkg={pkg} costs={numberCosts} />
                            ))}
                    </div>
                </SectionCard>
                {packages.some((pkg) => pkg.audience === 'rental') && (
                    <SectionCard title="Landlord packages (Rent out privately)">
                        <div className="grid gap-4 xl:grid-cols-2">
                            {packages
                                .filter((pkg) => pkg.audience === 'rental')
                                .map((pkg) => (
                                    <PackageEditor key={pkg.id} pkg={pkg} costs={numberCosts} />
                                ))}
                        </div>
                    </SectionCard>
                )}
                {leadFee && (
                    <SectionCard title="Assisted seller lead fee">
                        <LeadFeeEditor rules={leadFee} />
                    </SectionCard>
                )}
                {portalLaunches && (
                    <SectionCard title="Launches through Soldly's portal accounts">
                        <PortalLaunchEditor rules={portalLaunches} />
                    </SectionCard>
                )}
                {liveDemoUrl !== undefined && (
                    <SectionCard title="Live demo booking page">
                        <LiveDemoEditor url={liveDemoUrl} />
                    </SectionCard>
                )}
                {founding && (
                    <SectionCard title="Founding-agency offer">
                        <FoundingEditor founding={founding} />
                    </SectionCard>
                )}
                <SectionCard title="Savings calculator">
                    <SavingsEditor savings={savings} packages={packages.filter((pkg) => pkg.audience !== 'rental')} />
                </SectionCard>
                <SectionCard title="SMS and WhatsApp">
                    <MessagingEditor messaging={messaging} plans={plans} />
                </SectionCard>
                {id_checks && (
                    <SectionCard title="Buyer ID checks">
                        <IdCheckEditor idChecks={id_checks} plans={plans} />
                    </SectionCard>
                )}
                {proceeds && (
                    <SectionCard title="Selling costs (net proceeds calculator)">
                        <ProceedsEditor proceeds={proceeds} />
                    </SectionCard>
                )}
                {contracts && (
                    <SectionCard title="Contract of sale bundle">
                        <ContractsEditor contracts={contracts} />
                    </SectionCard>
                )}
                {esign && (
                    <SectionCard title="Electronic signing">
                        <IdCheckEditor idChecks={esign} plans={plans} url="/admin/pricing/esign" unit="documents for signing" one="document" />
                    </SectionCard>
                )}
                <SectionCard title="socialrealestate.ai member prices">
                    <SreEditor sre={sre} />
                    <label className="mt-4 flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={srePackagesEnabled}
                            onChange={(e) => router.put('/admin/pricing/sre-packages', { enabled: e.target.checked }, { preserveScroll: true })}
                        />
                        Show SRE packages on listings (switch on once socialrealestate.ai's packages API is live)
                    </label>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
