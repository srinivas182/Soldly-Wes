import { Link, usePage } from '@inertiajs/react';
import { Facebook, Instagram, Linkedin, Mail, Youtube } from 'lucide-react';
import { type ComponentType, type ReactNode } from 'react';

import { Logo } from '@/components/soldly/logo';
import { type SharedData } from '@/types';

interface FooterLink {
    label: string;
    href: string;
    /** On another SoldSolo host, so a full page load. */
    external?: boolean;
}

const socialIcons: Record<string, ComponentType<{ className?: string }>> = {
    facebook: Facebook,
    instagram: Instagram,
    linkedin: Linkedin,
    youtube: Youtube,
};

function socialIcon(url: string) {
    const host = url.toLowerCase();
    const key = Object.keys(socialIcons).find((name) => host.includes(name));
    return key ? { Icon: socialIcons[key], label: key.charAt(0).toUpperCase() + key.slice(1) } : null;
}

/**
 * SoldSolo's full site footer (Sprint 19.2): brand, links for sellers, agencies and the company,
 * legal links, ABN and social accounts. Used on the platform site and the sign-in pages.
 */
export function SiteFooter({ notes }: { notes?: ReactNode }) {
    const { brand, storefront, siteTheme, srePartner } = usePage<SharedData>().props;
    const name = brand?.name ?? 'SoldSolo';
    // On SoldSolo's own storefront (homes.) seller links stay on the site and agency links go to the platform.
    const onHouse = storefront?.is_house === true;
    const house = onHouse ? '' : (brand?.houseUrl ?? '');
    const platform = onHouse ? (brand?.platformUrl ?? '') : '';

    // Main-site links: on the platform they stay on the site; elsewhere they go to the platform.
    const main = onHouse ? (brand?.platformUrl ?? '') : '';
    const defaults: { title: string; links: FooterLink[] }[] = [
        {
            title: 'Homes',
            links: [
                { label: 'Buy', href: `${main}/buy`, external: true },
                { label: 'Rent', href: `${main}/rent`, external: true },
                { label: 'Sold', href: `${main}/sold`, external: true },
                ...(brand?.mainPages?.includes('rent-privately')
                    ? [{ label: 'Rent out privately', href: `${main}/rent-out-privately`, external: true }]
                    : []),
                ...(brand?.mainPages?.includes('agents') ? [{ label: 'Find an agent', href: `${main}/agents`, external: true }] : []),
            ],
        },
        {
            title: 'Sellers',
            links: [
                ...(brand?.mainPages?.includes('sell') ? [{ label: 'Three ways to sell', href: `${main}/sell`, external: true }] : []),
                { label: 'Sell privately', href: `${house}/`, external: !onHouse },
                { label: 'Free price estimate', href: `${house}/estimate`, external: !onHouse },
                { label: 'Selling guides', href: `${house}/guides`, external: !onHouse },
                { label: 'Staying safe from scams', href: `${house}/staying-safe`, external: !onHouse },
            ],
        },
        {
            title: 'Agencies and agents',
            links: [
                { label: 'For agencies', href: `${platform}/for-agencies`, external: true },
                { label: 'For agents', href: `${platform}/for-agents`, external: true },
                ...(brand?.mainPages?.includes('websites') ? [{ label: 'Websites for agents', href: `${main}/websites`, external: true }] : []),
                { label: 'Features', href: `${platform}/features`, external: true },
                { label: 'Move to SoldSolo free', href: `${platform}/move`, external: true },
                { label: 'Going independent', href: `${platform}/go-independent`, external: true },
                { label: 'Plans and pricing', href: `${platform}/#pricing`, external: true },
                { label: 'Book a demo', href: `${platform}/demo`, external: onHouse },
                { label: 'Developers', href: brand?.developersUrl ?? '/developers', external: true },
            ],
        },
        {
            title: 'Company',
            links: [
                { label: 'About', href: `${platform}/about`, external: onHouse },
                ...(brand?.mainPages?.includes('pricing') ? [{ label: 'Prices', href: `${main}/pricing`, external: true }] : []),
                { label: 'Help centre', href: `${platform}/help`, external: onHouse },
                onHouse ? { label: 'Contact us', href: '/contact-us' } : { label: 'Contact', href: '/contact' },
            ],
        },
        {
            title: 'Legal',
            links: [
                { label: 'Privacy policy', href: '/privacy' },
                { label: 'Terms of use', href: '/terms' },
                { label: 'Collection notice', href: '/collection-notice' },
            ],
        },
    ];

    // Columns set in the website builder replace the defaults; the legal links always stay.
    const legal = defaults[defaults.length - 1];
    const custom = (siteTheme?.footer ?? []).map((column) => ({
        title: column.title,
        links: column.links.map((l) => ({ label: l.label, href: l.href, external: !l.href.startsWith('/') })),
    }));
    const columns = custom.length > 0 ? [...custom.slice(0, 4), legal] : defaults;

    const social = (brand?.social ?? []).map((url) => ({ url, icon: socialIcon(url) })).filter((s) => s.icon !== null);

    return (
        <footer className="border-brand-line bg-brand-ink/[0.02] border-t" aria-label="Site footer">
            <div className="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-3 lg:grid-cols-[1.4fr_repeat(5,1fr)]">
                <div className="space-y-3">
                    <Logo />
                    <p className="text-brand-muted max-w-xs text-sm leading-relaxed">
                        {brand?.tagline || 'Private sale, made professional.'} Built and hosted in Australia.
                    </p>
                    {brand?.email && (
                        <a
                            href={`mailto:${brand.email}`}
                            className="text-brand-ink inline-flex items-center gap-2 text-sm font-medium hover:underline"
                        >
                            <Mail className="size-4" aria-hidden="true" />
                            {brand.email}
                        </a>
                    )}
                </div>
                {columns.map((column) => (
                    <nav key={column.title} aria-label={column.title}>
                        <p className="text-brand-ink text-sm font-semibold">{column.title}</p>
                        <ul className="mt-3 space-y-2 text-sm">
                            {column.links.map((link) => (
                                <li key={link.label}>
                                    {link.external ? (
                                        <a href={link.href} className="text-brand-muted hover:text-brand-ink">
                                            {link.label}
                                        </a>
                                    ) : (
                                        <Link href={link.href} className="text-brand-muted hover:text-brand-ink">
                                            {link.label}
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </nav>
                ))}
            </div>
            {notes && <div className="text-brand-muted mx-auto max-w-6xl space-y-1 px-4 pb-6 text-xs sm:px-6">{notes}</div>}
            <div className="border-brand-line border-t">
                <div className="text-brand-muted mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-5 text-xs sm:px-6">
                    <span>
                        © {new Date().getFullYear()} {name}
                        {brand?.abn ? ` · ABN ${brand.abn}` : ''} · Your data is stored in Australia
                        <span className="mt-1 block">
                            {srePartner?.disclosure ?? `socialrealestate.ai is a separate business. ${name} is its marketing and listing partner.`}
                        </span>
                    </span>
                    {social.length > 0 && (
                        <ul className="flex items-center gap-3" aria-label="Social media">
                            {social.map(({ url, icon }) => {
                                const Icon = icon!.Icon;
                                return (
                                    <li key={url}>
                                        <a href={url} target="_blank" rel="noreferrer me" className="hover:text-brand-ink inline-flex p-1">
                                            <Icon className="size-4" aria-hidden="true" />
                                            <span className="sr-only">{icon!.label} (opens in a new tab)</span>
                                        </a>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            </div>
        </footer>
    );
}
