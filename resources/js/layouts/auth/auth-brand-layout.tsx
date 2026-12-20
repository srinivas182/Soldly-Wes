import { Link, usePage } from '@inertiajs/react';
import { CircleCheck, ShieldCheck } from 'lucide-react';
import { type CSSProperties, type ReactNode } from 'react';

import { BrandMark } from '@/components/soldly/brand-mark';
import { Rich } from '@/components/soldly/listed-on';
import { Logo } from '@/components/soldly/logo';
import { SiteFooter } from '@/components/soldly/site-footer';
import { readableTextOn } from '@/lib/brand';
import { type SharedData } from '@/types';

export type AuthPanel = 'sign-in' | 'sign-up' | 'secure';

interface AuthBrandLayoutProps {
    children: ReactNode;
    title: string;
    description?: string;
    /** What the brand panel says: welcome back, why join, or how the account is kept safe. */
    panel?: AuthPanel;
}

const panels: Record<AuthPanel, { heading: string; text: string; points: string[] }> = {
    'sign-in': {
        heading: 'Sell your home your way. Keep more of the price.',
        text: 'Listing studio, every major portal, offers and settlement in one place, with local agents when you want help.',
        points: ['Listed on realestate.com.au and Domain', 'Verified buyers and written offers', 'Your data is stored in Australia'],
    },
    'sign-up': {
        heading: 'Start free. Pay only when you are ready to list.',
        text: 'Get a price estimate, see how many buyers are looking, and build your listing with AI that only uses facts you confirm.',
        points: ['Free price estimate, no email needed', 'Every package reaches the major portals', 'Cancel any time, no lock-in'],
    },
    secure: {
        heading: 'Your account, kept safe.',
        text: 'Sign-in links expire, two-step login protects staff, and every sensitive change is recorded.',
        points: ['Passwords are never stored in plain text', 'Data hosted in Sydney, Australia', 'We will never ask for your bank details'],
    },
};

/**
 * The sign-in, sign-up and account pages (Sprint 19.3): a brand panel beside the form, and the
 * full footer underneath. On an agency's storefront the panel uses the agency's name and colour.
 */
export default function AuthBrandLayout({ children, title, description, panel = 'sign-in' }: AuthBrandLayoutProps) {
    const { storefront, brand } = usePage<SharedData>().props;
    const agency = storefront && !storefront.is_house ? storefront : null;
    const colour = agency?.primary_color ?? '#1f5c4a';
    const ink = agency ? readableTextOn(colour) : '#ffffff';
    const copy = panels[panel];
    const brandName = brand?.name ?? 'SoldSolo';
    const style = { '--auth-panel': colour, '--auth-ink': ink } as CSSProperties;

    return (
        <div className="bg-brand-cream flex min-h-svh flex-col" style={style}>
            <a
                href="#auth-main"
                className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-white focus:p-2"
            >
                Skip to the form
            </a>
            <div className="grid flex-1 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
                <aside
                    className="relative flex flex-col gap-6 overflow-hidden bg-[var(--auth-panel)] px-6 py-6 text-[var(--auth-ink)] sm:px-10 lg:py-12"
                    aria-label={agency ? agency.name : brandName}
                >
                    <Link href="/" className="inline-flex w-fit items-center gap-2.5" aria-label={`${agency?.name ?? brandName} home`}>
                        {agency ? (
                            agency.logo_url ? (
                                <img src={agency.logo_url} alt="" className="h-9 w-auto rounded bg-white p-1" />
                            ) : (
                                <span className="text-xl font-bold">{agency.name}</span>
                            )
                        ) : (
                            <Logo inverted />
                        )}
                    </Link>
                    <div className="hidden max-w-md space-y-5 lg:mt-10 lg:block">
                        <p className="text-3xl leading-tight font-semibold">{copy.heading}</p>
                        <p className="text-base leading-relaxed opacity-85">{copy.text}</p>
                        <ul className="space-y-3">
                            {copy.points.map((point) => (
                                <li key={point} className="flex items-center gap-3">
                                    <CircleCheck className="size-5 shrink-0 text-[#e3c677]" aria-hidden="true" />
                                    <span>
                                        <Rich text={point} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div className="mt-auto hidden items-center gap-3 rounded-xl bg-white/10 p-4 text-sm lg:flex">
                        <ShieldCheck className="size-5 shrink-0" aria-hidden="true" />
                        <span className="opacity-90">
                            {agency
                                ? `Private sale service by ${agency.agency_name ?? agency.name}. Powered by ${brandName}.`
                                : 'Private sale, made professional. Built and hosted in Australia.'}
                        </span>
                    </div>
                    {/* Soft brand shape in the corner, purely decorative. */}
                    <BrandMark className="pointer-events-none absolute -right-16 -bottom-16 hidden size-72 opacity-[0.07] lg:block" />
                </aside>
                <main id="auth-main" className="flex items-start justify-center px-5 py-10 sm:px-10 lg:items-center lg:py-14">
                    <div className="w-full max-w-md">
                        <div className="rounded-2xl border border-black/5 bg-white p-6 shadow-[0_1px_2px_rgba(16,36,31,0.06),0_12px_32px_-12px_rgba(16,36,31,0.18)] sm:p-8">
                            <h1 className="text-brand-ink text-2xl font-semibold tracking-tight">{title}</h1>
                            {description && <p className="text-brand-muted mt-1.5 text-sm leading-relaxed">{description}</p>}
                            <div className="mt-6">{children}</div>
                        </div>
                    </div>
                </main>
            </div>
            {agency ? (
                <footer className="border-brand-line text-brand-muted border-t px-6 py-5 text-xs">
                    <div className="mx-auto flex max-w-6xl flex-wrap justify-between gap-3">
                        <span>
                            © {new Date().getFullYear()} {agency.agency_name ?? agency.name} · Powered by {brandName}
                        </span>
                        <span className="flex gap-4">
                            <Link href="/privacy" className="hover:text-brand-ink">
                                Privacy
                            </Link>
                            <Link href="/terms" className="hover:text-brand-ink">
                                Terms
                            </Link>
                            <Link href="/contact-us" className="hover:text-brand-ink">
                                Contact
                            </Link>
                        </span>
                    </div>
                </footer>
            ) : (
                <SiteFooter />
            )}
        </div>
    );
}
