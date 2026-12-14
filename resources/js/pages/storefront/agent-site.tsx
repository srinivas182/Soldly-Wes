import { useForm, usePage } from '@inertiajs/react';
import { Languages, MapPin, Phone, UserRound } from 'lucide-react';
import { type CSSProperties, type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import { type PublicReview, ReviewList, Stars } from '@/components/soldly/results-figures';
import StorefrontLayout from '@/layouts/storefront-layout';
import { readableTextOn } from '@/lib/brand';
import { type SharedData } from '@/types';

export type AgentSiteProps = {
    agent: {
        slug: string;
        name: string;
        title: string | null;
        headline: string | null;
        bio: string | null;
        areas: string[];
        languages: string[];
        phone: string | null;
        licence: string | null;
        photo_url: string | null;
        hero_url: string | null;
        accent_color: string | null;
        path: string;
    };
    listings: PropertyCardData[];
    sold: PropertyCardData[];
    figures: { sold: number; median_days: number | null } | null;
    reviews: { count: number; average: number | null; items: PublicReview[] };
    own_domain: boolean;
};

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 font-normal outline-none focus-visible:ring-2';

type ContactForm = { kind: string; name: string; email: string; phone: string; address: string; message: string; website: string };

/** A network agent's own page (Sprint 18.2): listings, sales, verified reviews, contact and appraisal. */
export default function AgentSite({
    agent,
    listings,
    sold,
    figures,
    reviews,
    own_domain,
    booking_url = null,
}: AgentSiteProps & { booking_url?: string | null }) {
    const { flash, storefront } = usePage<SharedData>().props;
    const form = useForm<ContactForm>({ kind: 'message', name: '', email: '', phone: '', address: '', message: '', website: '' });
    const first = agent.name.split(' ')[0];
    const accent = agent.accent_color ?? storefront?.primary_color ?? '#1F5C4A';
    const sent = typeof flash.status === 'string' && flash.status.startsWith('Thanks');
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/agents/${agent.slug}/contact`, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <StorefrontLayout title={agent.name} bot={{ agent: agent.slug }}>
            <section
                className="bg-cover bg-center"
                style={
                    {
                        backgroundImage: agent.hero_url ? `linear-gradient(rgba(0,0,0,.45),rgba(0,0,0,.45)), url(${agent.hero_url})` : undefined,
                        backgroundColor: agent.hero_url ? undefined : accent,
                    } as CSSProperties
                }
            >
                <div
                    className="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-12 sm:flex-row sm:items-center sm:px-6"
                    style={{ color: agent.hero_url ? '#fff' : readableTextOn(accent) }}
                >
                    {agent.photo_url ? (
                        <img src={agent.photo_url} alt="" className="size-32 rounded-full border-4 border-white object-cover" />
                    ) : (
                        <span
                            className="inline-flex size-32 items-center justify-center rounded-full border-4 border-white bg-white/20"
                            aria-hidden="true"
                        >
                            <UserRound className="size-14" />
                        </span>
                    )}
                    <div>
                        <h1 className="text-4xl font-bold tracking-tight">{agent.name}</h1>
                        {(agent.headline ?? agent.title) && <p className="mt-1 text-lg">{agent.headline ?? agent.title}</p>}
                        {reviews.average !== null && (
                            <p className="mt-2 flex items-center gap-2">
                                <Stars rating={Math.round(reviews.average)} /> {reviews.average} from {reviews.count} verified{' '}
                                {reviews.count === 1 ? 'review' : 'reviews'}
                            </p>
                        )}
                        {booking_url && (
                            <a
                                href={booking_url}
                                className="mt-4 inline-flex min-h-11 items-center rounded-full bg-white px-5 font-semibold text-black"
                            >
                                Book a time with {first}
                            </a>
                        )}
                        <div className="mt-3 flex flex-wrap gap-4 text-sm">
                            {agent.phone && (
                                <a href={`tel:${agent.phone.replace(/\s/g, '')}`} className="inline-flex items-center gap-1.5 underline">
                                    <Phone className="size-4" aria-hidden="true" /> {agent.phone}
                                </a>
                            )}
                            {agent.areas.length > 0 && (
                                <span className="inline-flex items-center gap-1.5">
                                    <MapPin className="size-4" aria-hidden="true" /> {agent.areas.join(', ')}
                                </span>
                            )}
                            {agent.languages.length > 1 && (
                                <span className="inline-flex items-center gap-1.5">
                                    <Languages className="size-4" aria-hidden="true" /> Speaks {agent.languages.join(', ')}
                                </span>
                            )}
                        </div>
                    </div>
                </div>
            </section>

            <div className="mx-auto grid max-w-5xl gap-10 px-4 py-10 sm:px-6">
                {agent.bio && (
                    <section aria-labelledby="about">
                        <h2 id="about" className="text-2xl font-semibold">
                            About {first}
                        </h2>
                        <p className="mt-3 whitespace-pre-line">{agent.bio}</p>
                        {agent.licence && <p className="text-brand-muted mt-2 text-sm">Licence {agent.licence}</p>}
                    </section>
                )}

                <section aria-labelledby="for-sale">
                    <h2 id="for-sale" className="text-2xl font-semibold">
                        For sale with {first}
                    </h2>
                    {listings.length === 0 ? (
                        <p className="text-brand-muted mt-2">Nothing on the market right now. Ask {first} about homes coming up.</p>
                    ) : (
                        <div className="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {listings.map((p) => (
                                <PropertyCard key={p.id} property={p} />
                            ))}
                        </div>
                    )}
                </section>

                {sold.length > 0 && (
                    <section aria-labelledby="sold">
                        <h2 id="sold" className="text-2xl font-semibold">
                            Recently sold
                        </h2>
                        {figures && (
                            <p className="mt-2">
                                {figures.sold} homes sold in the last 12 months
                                {figures.median_days !== null ? `, typically in ${figures.median_days} days` : ''}.
                            </p>
                        )}
                        <div className="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {sold.map((p) => (
                                <PropertyCard key={p.id} property={p} />
                            ))}
                        </div>
                    </section>
                )}

                <section aria-labelledby="reviews">
                    <h2 id="reviews" className="text-2xl font-semibold">
                        Verified reviews
                    </h2>
                    <div className="mt-4">
                        <ReviewList reviews={reviews.items} replyName={agent.name} />
                    </div>
                </section>

                <section aria-labelledby="contact" className="border-brand-line rounded-2xl border bg-white p-6">
                    <h2 id="contact" className="text-2xl font-semibold">
                        Talk to {first}
                    </h2>
                    {sent ? (
                        <p role="status" className="bg-brand-cream mt-4 rounded-xl p-4 font-semibold">
                            {String(flash.status)}
                        </p>
                    ) : (
                        <form onSubmit={submit} className="mt-4 grid gap-4" noValidate>
                            <fieldset className="flex flex-wrap gap-4">
                                <legend className="sr-only">What would you like?</legend>
                                <label className="flex min-h-11 items-center gap-2">
                                    <input
                                        type="radio"
                                        name="kind"
                                        checked={form.data.kind === 'message'}
                                        onChange={() => form.setData('kind', 'message')}
                                    />{' '}
                                    Send a message
                                </label>
                                <label className="flex min-h-11 items-center gap-2">
                                    <input
                                        type="radio"
                                        name="kind"
                                        checked={form.data.kind === 'appraisal'}
                                        onChange={() => form.setData('kind', 'appraisal')}
                                    />{' '}
                                    Ask for an appraisal
                                </label>
                            </fieldset>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <label className="font-medium">
                                    Name
                                    <input
                                        className={field}
                                        autoComplete="name"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                    <InputError message={form.errors.name} />
                                </label>
                                <label className="font-medium">
                                    Email
                                    <input
                                        type="email"
                                        className={field}
                                        autoComplete="email"
                                        value={form.data.email}
                                        onChange={(e) => form.setData('email', e.target.value)}
                                    />
                                    <InputError message={form.errors.email} />
                                </label>
                                <label className="font-medium">
                                    Phone (optional)
                                    <input
                                        type="tel"
                                        className={field}
                                        autoComplete="tel"
                                        value={form.data.phone}
                                        onChange={(e) => form.setData('phone', e.target.value)}
                                    />
                                    <InputError message={form.errors.phone} />
                                </label>
                            </div>
                            {form.data.kind === 'appraisal' && (
                                <label className="font-medium">
                                    Address of the home
                                    <input
                                        className={field}
                                        autoComplete="street-address"
                                        value={form.data.address}
                                        onChange={(e) => form.setData('address', e.target.value)}
                                    />
                                    <InputError message={form.errors.address} />
                                </label>
                            )}
                            <label className="font-medium">
                                {form.data.kind === 'appraisal' ? 'Anything else (optional)' : 'Message'}
                                <textarea
                                    rows={4}
                                    className={field}
                                    value={form.data.message}
                                    onChange={(e) => form.setData('message', e.target.value)}
                                />
                                <InputError message={form.errors.message} />
                            </label>
                            <input
                                type="text"
                                name="website"
                                className="hidden"
                                tabIndex={-1}
                                autoComplete="off"
                                value={form.data.website}
                                onChange={(e) => form.setData('website', e.target.value)}
                                aria-hidden="true"
                            />
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-ink min-h-11 w-fit rounded-full px-6 font-semibold text-white"
                            >
                                {form.data.kind === 'appraisal' ? 'Ask for an appraisal' : 'Send message'}
                            </button>
                        </form>
                    )}
                    <p className="text-brand-muted mt-4 text-sm">
                        Selling without an agent?{' '}
                        <a href="/register" className="underline">
                            Sell privately
                        </a>
                        , and ask {first} for help with just the parts you want.
                        {own_domain ? ` ${first} works with ${storefront?.name}.` : ''}
                    </p>
                </section>
            </div>
        </StorefrontLayout>
    );
}
