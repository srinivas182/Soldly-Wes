import { Link, useForm, usePage } from '@inertiajs/react';
import { Info } from 'lucide-react';
import { type FormEventHandler, useCallback } from 'react';

import InputError from '@/components/input-error';
import { type Demand, DemandSummary } from '@/components/soldly/demand-summary';
import { Turnstile } from '@/components/soldly/turnstile';
import StorefrontLayout from '@/layouts/storefront-layout';
import { formatDollars } from '@/lib/money';
import { type SharedData } from '@/types';

export interface EstimateData {
    id: string;
    address: string;
    is_street_address: boolean;
    suburb: string | null;
    state: string | null;
    property_type: string;
    property_type_label: string;
    bedrooms: number | null;
    bathrooms: number | null;
    car_spaces: number | null;
    low: number | null;
    mid: number | null;
    high: number | null;
    confidence: 'high' | 'medium' | 'low' | null;
    confidence_label: string | null;
    is_suburb_median: boolean;
    source_label: string | null;
    source_date: string | null;
    needs_review: boolean;
    created_at: string;
}

interface EstimateResultProps {
    estimate: EstimateData;
    propertyTypes: { value: string; label: string }[];
    addressRef: string | null;
    startUrl: string;
    buyers?: Demand | null;
    alertsUrl?: string;
    reviewUrl?: string | null;
    appraisalAgency?: string | null;
}

const confidenceTone: Record<string, string> = {
    high: 'bg-tone-green-bg text-tone-green-fg',
    medium: 'bg-tone-blue-bg text-tone-blue-fg',
    low: 'bg-tone-orange-bg text-tone-orange-fg',
};

const counts = ['', '0', '1', '2', '3', '4', '5', '6'];

function shortMoney(value: number): string {
    if (value >= 1_000_000) {
        return `$${(value / 1_000_000).toFixed(2).replace(/\.?0+$/, '')}m`;
    }

    return value >= 10_000 ? `$${Math.round(value / 1000)}k` : formatDollars(value);
}

function DetailsForm({
    estimate,
    addressRef,
    propertyTypes,
}: {
    estimate: EstimateData;
    addressRef: string;
    propertyTypes: EstimateResultProps['propertyTypes'];
}) {
    const { data, setData, post, processing, errors } = useForm({
        'cf-turnstile-response': '',
        address_ref: addressRef,
        property_type: estimate.property_type,
        bedrooms: estimate.bedrooms?.toString() ?? '',
        bathrooms: estimate.bathrooms?.toString() ?? '',
        car_spaces: estimate.car_spaces?.toString() ?? '',
    });

    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/estimate');
    };

    return (
        <form onSubmit={submit} className="grid grid-cols-2 gap-3 sm:grid-cols-5 sm:items-end">
            <div className="col-span-2 sm:col-span-5">
                <Turnstile onToken={onToken} />
                <InputError message={errors['cf-turnstile-response'] ?? errors.address_ref} />
            </div>
            <div className="col-span-2">
                <label htmlFor="fix-type" className="text-sm font-medium">
                    Type
                </label>
                <select
                    id="fix-type"
                    className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2"
                    value={data.property_type}
                    onChange={(e) => setData('property_type', e.target.value)}
                >
                    {propertyTypes.map((t) => (
                        <option key={t.value} value={t.value}>
                            {t.label}
                        </option>
                    ))}
                </select>
            </div>
            {(
                [
                    ['bedrooms', 'Beds'],
                    ['bathrooms', 'Baths'],
                    ['car_spaces', 'Cars'],
                ] as const
            ).map(([field, label]) => (
                <div key={field}>
                    <label htmlFor={`fix-${field}`} className="text-sm font-medium">
                        {label}
                    </label>
                    <select
                        id={`fix-${field}`}
                        className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2"
                        value={data[field]}
                        onChange={(e) => setData(field, e.target.value)}
                    >
                        {counts.map((c) => (
                            <option key={c} value={c}>
                                {c === '' ? '–' : c === '6' ? '6+' : c}
                            </option>
                        ))}
                    </select>
                </div>
            ))}
            <button
                type="submit"
                disabled={processing}
                className="border-brand-ink col-span-2 min-h-10 rounded-full border px-4 text-sm font-semibold sm:col-span-5 sm:justify-self-start"
            >
                Update my estimate
            </button>
        </form>
    );
}

function TrackForm({ estimateId }: { estimateId: string }) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({ email: '', consent: false as boolean, 'cf-turnstile-response': '' });
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    if (flash.status === 'track-check-email') {
        return (
            <p role="status" className="bg-tone-green-bg text-tone-green-fg rounded-xl px-4 py-3">
                Check your email and confirm, and we'll send your first update next month.
            </p>
        );
    }

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(`/estimate/${estimateId}/track`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="space-y-3" noValidate>
            <div>
                <label htmlFor="track-email" className="font-medium">
                    Email address
                </label>
                <input
                    id="track-email"
                    type="email"
                    autoComplete="email"
                    className="border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                />
                <InputError message={errors.email} className="mt-1" />
            </div>
            <label htmlFor="track-consent" className="flex items-start gap-2 text-sm">
                <input
                    id="track-consent"
                    type="checkbox"
                    className="mt-0.5 size-4"
                    checked={data.consent}
                    onChange={(e) => setData('consent', e.target.checked)}
                />
                Email me an updated price estimate for this property once a month. I can stop at any time.
            </label>
            <InputError message={errors.consent} />
            <Turnstile onToken={onToken} />
            <InputError message={errors['cf-turnstile-response']} />
            <button type="submit" disabled={processing} className="sf-bg min-h-11 rounded-full px-5 font-semibold disabled:opacity-60">
                Track my property
            </button>
        </form>
    );
}

function AppraisalForm({ estimateId, agency }: { estimateId: string; agency: string }) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        phone: '',
        message: '',
        consent: false as boolean,
        'cf-turnstile-response': '',
    });
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);
    const field =
        'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

    if (flash.status === 'appraisal-requested') {
        return (
            <p role="status" className="bg-tone-green-bg text-tone-green-fg rounded-xl px-4 py-3">
                Thanks. An agent from {agency} will be in touch soon.
            </p>
        );
    }

    return (
        <form
            className="space-y-3"
            noValidate
            onSubmit={(e) => {
                e.preventDefault();
                post(`/estimate/${estimateId}/appraisal`, { preserveScroll: true });
            }}
        >
            <label className="block font-medium">
                Your name
                <input autoComplete="name" className={field} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                <InputError message={errors.name} className="mt-1" />
            </label>
            <label className="block font-medium">
                Email address
                <input type="email" autoComplete="email" className={field} value={data.email} onChange={(e) => setData('email', e.target.value)} />
                <InputError message={errors.email} className="mt-1" />
            </label>
            <label className="block font-medium">
                Mobile (optional)
                <input type="tel" autoComplete="tel" className={field} value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
            </label>
            <label className="block font-medium">
                Anything they should know? (optional)
                <textarea className={field} rows={3} maxLength={1000} value={data.message} onChange={(e) => setData('message', e.target.value)} />
            </label>
            <label className="flex items-start gap-2 text-sm">
                <input type="checkbox" className="mt-0.5 size-4" checked={data.consent} onChange={(e) => setData('consent', e.target.checked)} />
                Pass my details to {agency} so an agent can contact me about an appraisal.
            </label>
            <InputError message={errors.consent} />
            <Turnstile onToken={onToken} />
            <InputError message={errors['cf-turnstile-response']} />
            <button type="submit" disabled={processing} className="sf-bg min-h-11 rounded-full px-5 font-semibold disabled:opacity-60">
                Ask for an appraisal
            </button>
        </form>
    );
}

/** The estimate: an honest range, where it came from, and the next step. */
export default function EstimateResult({
    estimate,
    propertyTypes,
    addressRef,
    startUrl,
    buyers = null,
    alertsUrl = '/buyer-alerts',
    reviewUrl = null,
    appraisalAgency = null,
}: EstimateResultProps) {
    const hasFigure = estimate.low !== null && estimate.high !== null;
    const details = [
        estimate.property_type_label,
        estimate.bedrooms !== null ? `${estimate.bedrooms} bed` : null,
        estimate.bathrooms !== null ? `${estimate.bathrooms} bath` : null,
        estimate.car_spaces !== null ? `${estimate.car_spaces} car` : null,
    ].filter(Boolean);

    return (
        <StorefrontLayout title={`Estimate for ${estimate.address}`} startUrl={startUrl}>
            <section className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <p className="text-brand-muted">{details.join(' · ')}</p>
                <h1 className="mt-1 text-3xl font-bold tracking-tight sm:text-4xl">{estimate.address}</h1>

                <div className="border-brand-line mt-6 rounded-3xl border bg-white p-6 sm:p-8">
                    {hasFigure ? (
                        <>
                            <p className="text-brand-muted text-sm font-medium">
                                {estimate.is_suburb_median ? 'Suburb price guide' : 'Estimated price range'}
                            </p>
                            <p className="mt-1 text-4xl font-extrabold tracking-tight sm:text-5xl">
                                {shortMoney(estimate.low!)} – {shortMoney(estimate.high!)}
                            </p>
                            {estimate.confidence && (
                                <span
                                    className={`mt-3 inline-block rounded-full px-3 py-1 text-sm font-semibold ${confidenceTone[estimate.confidence]}`}
                                >
                                    {estimate.confidence_label}
                                </span>
                            )}
                            <p className="text-brand-muted mt-4 text-sm">
                                Source: {estimate.source_label}
                                {estimate.source_date
                                    ? `, ${new Date(estimate.source_date).toLocaleDateString('en-AU', { month: 'long', year: 'numeric' })}`
                                    : ''}
                                . An estimate is a guide, not a valuation.
                            </p>
                            {estimate.is_suburb_median && (
                                <p className="bg-tone-blue-bg text-tone-blue-fg mt-4 flex gap-2 rounded-xl px-4 py-3 text-sm">
                                    <Info className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                    This is the typical price in {estimate.suburb ?? 'the suburb'}, not an estimate for your home. Your home could
                                    sell for more or less.
                                </p>
                            )}
                        </>
                    ) : (
                        <>
                            <p className="text-2xl font-bold">We can't give a reliable estimate for this property yet.</p>
                            <p className="text-brand-muted mt-2">
                                There isn't enough recent sales data to be confident. Rather than show a number that could mislead you, we suggest a
                                free price review from a local agent.
                            </p>
                        </>
                    )}
                </div>

                {buyers && (
                    <div
                        className="border-brand-line mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-white p-5"
                        aria-label="Buyers looking"
                    >
                        <DemandSummary demand={buyers} subject="a home like this nearby" />
                        <Link href={alertsUrl} className="sf-text text-sm font-semibold underline">
                            Buying too? Get alerts
                        </Link>
                    </div>
                )}

                {estimate.needs_review && (
                    <div className="bg-tone-orange-bg text-tone-orange-fg mt-4 rounded-2xl p-5">
                        <p className="font-semibold">Want a more accurate price?</p>
                        <p className="mt-1">
                            A local agent can review your home and recent sales nearby. Ask for a free price review when you start your listing.
                        </p>
                    </div>
                )}

                <div className="mt-6 flex flex-wrap gap-3">
                    <Link href={startUrl} className="sf-bg inline-flex min-h-12 items-center rounded-full px-6 font-semibold">
                        Start my free draft listing
                    </Link>
                    <Link href="/estimate" className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold">
                        Try another address
                    </Link>
                </div>

                {addressRef && (
                    <section aria-labelledby="fix-title" className="border-brand-line mt-10 rounded-2xl border bg-white p-6">
                        <h2 id="fix-title" className="text-lg font-semibold">
                            Something not right?
                        </h2>
                        <p className="text-brand-muted mt-1 mb-4 text-sm">Correct the details and we'll work it out again.</p>
                        <DetailsForm estimate={estimate} addressRef={addressRef} propertyTypes={propertyTypes} />
                    </section>
                )}

                {appraisalAgency && (
                    <section aria-labelledby="appraisal-title" className="border-brand-line mt-6 rounded-2xl border bg-white p-6">
                        <h2 id="appraisal-title" className="text-lg font-semibold">
                            Want {appraisalAgency} to appraise it?
                        </h2>
                        <p className="text-brand-muted mt-1 mb-4 text-sm">
                            An agent will look at your home and give you a price and a plan. Free, with no obligation.
                        </p>
                        <AppraisalForm estimateId={estimate.id} agency={appraisalAgency} />
                    </section>
                )}

                {reviewUrl && (
                    <section aria-labelledby="review-title" className="border-brand-line mt-6 rounded-2xl border bg-white p-6">
                        <h2 id="review-title" className="text-lg font-semibold">
                            Want a licensed agent to check this price?
                        </h2>
                        <p className="text-brand-muted mt-1 mb-4 text-sm">
                            Book a price review from a local agent at a fixed price you see first. You pay only when it's done.
                        </p>
                        <a href={reviewUrl} className="underline">
                            Book a price review
                        </a>
                    </section>
                )}

                <section aria-labelledby="track-title" className="border-brand-line mt-6 rounded-2xl border bg-white p-6">
                    <h2 id="track-title" className="text-lg font-semibold">
                        Not ready to sell yet?
                    </h2>
                    <p className="text-brand-muted mt-1 mb-4 text-sm">Get an updated estimate by email once a month, free. Stop any time.</p>
                    <TrackForm estimateId={estimate.id} />
                </section>
            </section>
        </StorefrontLayout>
    );
}
