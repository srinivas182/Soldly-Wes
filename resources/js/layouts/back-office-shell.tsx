import { CoachTip } from '@/components/soldly/coach-tip';
import { CopilotPanel } from '@/components/soldly/copilot';
import { GlobalSearch, type SearchArea } from '@/components/soldly/global-search';
import { GuidedTour, replayTour, type TourKey } from '@/components/soldly/guided-tour';
import { HqAskPanel } from '@/components/soldly/hq-ask';
import { NotificationBell } from '@/components/soldly/notification-bell';
import { QuickAdd } from '@/components/soldly/quick-add';
import { RecognitionPopup } from '@/components/soldly/recognition-popup';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, CircleHelp, LifeBuoy, LogOut, Menu, Sparkles } from 'lucide-react';
import { type ReactNode, useEffect, useLayoutEffect, useRef, useState } from 'react';

import { FeedbackButton } from '@/components/soldly/feedback-button';
import { InitialsAvatar } from '@/components/soldly/initials-avatar';
import { Logo } from '@/components/soldly/logo';
import { McsCardSlot } from '@/components/soldly/mcs-card';
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { areaBadge, type AreaKey, collapsibleAreas, currentHref, navigation, type ShellNavItem } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface BackOfficeShellProps {
    area: AreaKey;
    title: string;
    children: ReactNode;
    /** Use the full width of the screen, for boards (Sprint 50.1). */
    wide?: boolean;
}

/** Where the menu was scrolled to, for this browser tab (Sprint 54.1). */
function savedScroll(area: AreaKey): number {
    try {
        return Number(window.sessionStorage.getItem(`soldly:menu-scroll:${area}`) ?? 0) || 0;
    } catch {
        return 0;
    }
}

function rememberScroll(area: AreaKey, top: number) {
    try {
        window.sessionStorage.setItem(`soldly:menu-scroll:${area}`, String(Math.round(top)));
    } catch {
        // storage can be off: the menu still works
    }
}

/** Which menu groups someone opened or closed, kept in this browser (Sprint 53.3). */
function readOpenGroups(area: AreaKey): Record<string, boolean> {
    try {
        const saved = JSON.parse(window.localStorage.getItem(`soldly:menu:${area}`) ?? '{}') as unknown;
        return saved && typeof saved === 'object' ? (saved as Record<string, boolean>) : {};
    } catch {
        return {};
    }
}

/** The numbers waiting for each menu item (Sprint 53.4), plus What's new. */
function menuCounts(props: SharedData): Record<string, number> {
    const shared = (props.menuCounts ?? {}) as Record<string, unknown>;
    const counts: Record<string, number> = {};
    for (const [key, value] of Object.entries(shared)) {
        const n = Number(value);
        if (Number.isFinite(n) && n > 0) counts[key] = n;
    }
    const whatsNew = Number((props.auth as { whatsNew?: number }).whatsNew ?? 0);
    if (whatsNew > 0) counts.whatsNew = whatsNew;

    return counts;
}

function CountBadge({ count, current = false }: { count: number; current?: boolean }) {
    return (
        <span
            className={cn(
                'ml-auto min-w-6 rounded-full px-1.5 py-0.5 text-center text-[11px] leading-4 font-bold',
                current ? 'text-brand-green bg-white' : 'bg-[#c8a24a] text-[#13231d]',
            )}
        >
            {count > 99 ? '99+' : count}
            <span className="sr-only"> waiting</span>
        </span>
    );
}

function NavLink({ item, current, count, onNavigate }: { item: ShellNavItem; current: boolean; count?: number; onNavigate?: () => void }) {
    const Icon = item.icon;

    if (item.soon) {
        return (
            <li>
                <span
                    className="flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm text-[#a9bdb4]"
                    aria-disabled="true"
                    title="Coming in a later release"
                >
                    <Icon className="size-[18px]" aria-hidden="true" />
                    {item.title}
                    <span className="ml-auto rounded-full border border-[#3b5a50] px-1.5 text-[10px] font-medium">Soon</span>
                </span>
            </li>
        );
    }

    return (
        <li>
            <Link
                href={item.href}
                onClick={onNavigate}
                aria-current={current ? 'page' : undefined}
                className={cn(
                    'relative flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm transition-colors',
                    current ? 'bg-brand-green font-semibold text-white shadow-sm' : 'text-sidebar-foreground hover:bg-white/5 hover:text-white',
                )}
            >
                {current && <span aria-hidden="true" className="absolute top-2 bottom-2 -left-4 w-1 rounded-r-full bg-[#c8a24a]" />}
                <Icon className="size-[18px] shrink-0" aria-hidden="true" />
                <span className="min-w-0">{item.title}</span>
                {count !== undefined && count > 0 && <CountBadge count={count} current={current} />}
            </Link>
        </li>
    );
}

const isSearchArea = (area: AreaKey): area is SearchArea => area === 'agency' || area === 'agent' || area === 'seller' || area === 'admin';
const isTourArea = (area: AreaKey): area is TourKey => area === 'agency' || area === 'agent' || area === 'seller' || area === 'buyer';

function SidebarContent({ area, path, onNavigate }: { area: AreaKey; path: string; onNavigate?: () => void }) {
    // Sprint 54.1 (QA, 22 Dec 2026): the menu stays where it was scrolled to when a page opens,
    // and the current page's item is brought into view if it would be hidden.
    const navRef = useRef<HTMLElement>(null);
    useLayoutEffect(() => {
        const nav = navRef.current;
        if (!nav) return;
        nav.scrollTop = savedScroll(area);
        const current = nav.querySelector<HTMLElement>('[aria-current="page"]');
        if (current && typeof current.scrollIntoView === 'function') {
            const top = current.offsetTop - nav.offsetTop;
            if (top < nav.scrollTop || top + current.offsetHeight > nav.scrollTop + nav.clientHeight) current.scrollIntoView({ block: 'nearest' });
        }
    }, [area, path]);
    const { auth, currentAgency, areas, features } = usePage<SharedData>().props;
    const superAdmin = auth.isSuperAdmin === true;
    const toolsOff: string[] = Array.isArray(auth.toolsOff) ? auth.toolsOff : [];
    // Which menu item is lit (retest 31 Dec 2026): the closest match among the items this person can see.
    const shown = (item: ShellNavItem) =>
        (!item.superAdminOnly || superAdmin) &&
        (!item.tool || !toolsOff.includes(item.tool)) &&
        (!item.roles || (area === 'agency' && item.roles.includes(String(currentAgency?.role ?? '')))) &&
        !(item.teamOnly && currentAgency?.solo === true) &&
        (!item.feature || features?.[item.feature] === true);
    const lit = currentHref(
        navigation[area].flatMap((g) => g.items.filter(shown)),
        path,
    );
    const badge = areaBadge[area];
    const otherAreas = areas.filter((a) => a.key !== area);
    const collapsible = collapsibleAreas.includes(area);
    const [openGroups, setOpenGroups] = useState<Record<string, boolean>>(() => readOpenGroups(area));
    const toggle = (title: string, open: boolean) => {
        const next = { ...openGroups, [title]: open };
        setOpenGroups(next);
        try {
            window.localStorage.setItem(`soldly:menu:${area}`, JSON.stringify(next));
        } catch {
            // storage can be off (private windows): the menu still works for this page
        }
    };
    const counts = menuCounts(usePage<SharedData>().props);

    return (
        <div className="flex h-full flex-col gap-1 px-4 py-5">
            <Link href={`/${area}`} className="mx-2 mb-5 flex items-center gap-2" onClick={onNavigate}>
                <Logo inverted />
                {badge && <span className="bg-tone-green-bg text-tone-green-fg rounded-full px-2 py-0.5 text-[10px] font-semibold">{badge}</span>}
            </Link>

            <nav
                ref={navRef}
                onScroll={(e) => rememberScroll(area, e.currentTarget.scrollTop)}
                aria-label="Main menu"
                data-tour="nav"
                className="scrollbar-menu -mr-2 min-h-0 flex-1 overflow-y-auto pr-1"
            >
                {navigation[area].map((group, index) => {
                    const items = group.items.filter(shown);
                    if (items.length === 0) return null;
                    const list = (
                        <ul className="flex flex-col gap-0.5">
                            {items.map((item) => (
                                <NavLink
                                    key={item.href}
                                    item={item}
                                    current={item.href === lit}
                                    count={counts[item.count ?? '']}
                                    onNavigate={onNavigate}
                                />
                            ))}
                        </ul>
                    );

                    if (collapsible && group.title) {
                        const title = group.title;
                        const holdsCurrent = items.some((item) => item.href === lit);
                        const isOpen = holdsCurrent || (openGroups[title] ?? index === 0);
                        const waiting = items.reduce((sum, item) => sum + (counts[item.count ?? ''] ?? 0), 0);
                        const id = `menu-${area}-${index}`;

                        return (
                            <div key={title} className="mb-1">
                                <button
                                    type="button"
                                    aria-expanded={isOpen}
                                    aria-controls={id}
                                    disabled={holdsCurrent}
                                    onClick={() => toggle(title, !isOpen)}
                                    className="mt-2 flex min-h-11 w-full items-center gap-2 rounded-lg px-2.5 text-left text-[13px] font-semibold text-[#cfe0d8] hover:bg-white/5 hover:text-white disabled:cursor-default disabled:hover:bg-transparent"
                                >
                                    <span className="flex-1">{title}</span>
                                    {!isOpen && waiting > 0 && <CountBadge count={waiting} />}
                                    <ChevronDown
                                        aria-hidden="true"
                                        className={cn(
                                            'size-4 text-[#a9bdb4] transition-transform motion-reduce:transition-none',
                                            isOpen ? 'rotate-180' : '',
                                        )}
                                    />
                                </button>
                                <div id={id} hidden={!isOpen}>
                                    {list}
                                </div>
                            </div>
                        );
                    }

                    return (
                        <div key={group.title ?? index} className="mb-2">
                            {group.title && (
                                <p className="mx-2.5 mt-4 mb-1.5 text-[11px] font-semibold tracking-wider text-[#a9bdb4] uppercase">{group.title}</p>
                            )}
                            {list}
                        </div>
                    );
                })}

                {otherAreas.length > 0 && (
                    <div className="mt-4">
                        <p className="mx-2.5 mb-1.5 text-[11px] font-semibold tracking-wider text-[#a9bdb4] uppercase">Switch to</p>
                        <ul className="flex flex-col gap-0.5">
                            {otherAreas.map((other) => (
                                <li key={other.key}>
                                    <Link
                                        href={other.path}
                                        onClick={onNavigate}
                                        className="text-sidebar-foreground flex min-h-11 items-center rounded-lg px-2.5 text-sm hover:bg-white/5 hover:text-white"
                                    >
                                        {other.label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </nav>

            {area === 'seller' && <PinnedLinks area={area} path={path} onNavigate={onNavigate} />}
            {(area === 'agency' || area === 'agent') && onNavigate && <CreditsStrip onNavigate={onNavigate} />}

            <div className="mt-auto flex shrink-0 items-center gap-2.5 border-t border-[#23443a] px-2 pt-3">
                <InitialsAvatar name={auth.user.name} />
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold text-white">{auth.user.name}</p>
                    <p className="truncate text-xs text-[#a9bdb4]">
                        {currentAgency && (area === 'agency' || area === 'agent') ? `${currentAgency.name}` : auth.user.email}
                    </p>
                </div>
                {isTourArea(area) && (
                    <button
                        type="button"
                        onClick={() => {
                            onNavigate?.();
                            replayTour();
                        }}
                        className="inline-flex size-11 items-center justify-center rounded-lg text-[#a9bdb4] hover:bg-white/5 hover:text-white"
                        aria-label="Show the guided tour"
                        title="Show the guided tour"
                    >
                        <CircleHelp className="size-[18px]" aria-hidden="true" />
                    </button>
                )}
                <button
                    type="button"
                    onClick={() => router.post('/logout')}
                    className="inline-flex size-11 items-center justify-center rounded-lg text-[#a9bdb4] hover:bg-white/5 hover:text-white"
                    aria-label="Sign out"
                >
                    <LogOut className="size-[18px]" aria-hidden="true" />
                </button>
            </div>
        </div>
    );
}

const areaNames: Record<AreaKey, string> = {
    admin: 'SoldSolo HQ',
    agency: 'Agency',
    agent: 'Agent',
    seller: 'My sale',
    buyer: 'My home search',
    designer: 'Designer',
    partner: 'Referral partner',
};

/** Where you are: the area and, for agency staff, which agency. */
/** Sprint 54.4 (owner, 23 Dec 2026): the agency's AI credits left this month, above the person's name. Amber below 20%. */
export function CreditsStrip({ onNavigate }: { onNavigate?: () => void }) {
    const credits = usePage<SharedData>().props.aiCredits;
    if (!credits) {
        return null;
    }
    const pool = credits.left + credits.used;
    const leftPercent = pool > 0 ? Math.round((credits.left * 100) / pool) : 0;
    const low = leftPercent < 20;
    const body = (
        <>
            <span className="flex items-center justify-between text-xs">
                <span className="text-[#cfe0d8]">AI credits</span>
                <span className={cn('font-semibold', low ? 'text-amber-300' : 'text-white')}>{credits.left.toLocaleString('en-AU')} left</span>
            </span>
            <span className="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-white/10" aria-hidden>
                <span className={cn('block h-full rounded-full', low ? 'bg-amber-300' : 'bg-[#7fc8a9]')} style={{ width: `${leftPercent}%` }} />
            </span>
            <span className="mt-1 block text-[11px] text-[#a9bdb4]">
                {credits.used.toLocaleString('en-AU')} used this month{low ? '. Running low.' : ''}
            </span>
        </>
    );
    const label = `AI credits: ${credits.left} left, ${credits.used} used this month`;
    return credits.href ? (
        <Link
            href={credits.href}
            onClick={onNavigate}
            aria-label={label}
            className="mx-2 mb-2 block shrink-0 rounded-lg px-2.5 py-2 hover:bg-white/5"
        >
            {body}
        </Link>
    ) : (
        <div role="group" aria-label={label} className="mx-2 mb-2 shrink-0 px-2.5 py-2">
            {body}
        </div>
    );
}

/**
 * Sprint 61.1 (QA v13): the AI credits left, as a small pill in the top bar on larger screens (the phone menu keeps
 * the strip). Amber when under 20% is left.
 */
export function CreditsPill() {
    const credits = usePage<SharedData>().props.aiCredits;
    if (!credits) return null;
    const pool = credits.left + credits.used;
    const low = pool > 0 && (credits.left * 100) / pool < 20;
    const label = `AI credits: ${credits.left} left, ${credits.used} used this month`;
    const body = (
        <>
            <Sparkles className="size-3.5" aria-hidden />
            {credits.left.toLocaleString('en-AU')} AI credits
        </>
    );
    const cls = cn(
        'inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-xs font-semibold',
        low ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-brand-line text-brand-muted hover:text-brand-ink bg-white',
    );
    return credits.href ? (
        <Link
            href={credits.href}
            aria-label={label}
            title={`${credits.used.toLocaleString('en-AU')} used this month${low ? '. Running low.' : ''}`}
            className={cls}
        >
            {body}
        </Link>
    ) : (
        <span
            role="img"
            aria-label={label}
            title={`${credits.used.toLocaleString('en-AU')} used this month${low ? '. Running low.' : ''}`}
            className={cls}
        >
            {body}
        </span>
    );
}

function AreaLabel({ area }: { area: AreaKey }) {
    const { currentAgency } = usePage<SharedData>().props;
    const agency = currentAgency && (area === 'agency' || area === 'agent') ? currentAgency.name : null;

    return (
        <p className="flex min-w-0 items-center gap-2 text-sm">
            <span className="font-semibold">{areaNames[area]}</span>
            {agency && (
                <>
                    <span aria-hidden="true" className="text-brand-line">
                        /
                    </span>
                    <span className="text-brand-muted truncate">{agency}</span>
                </>
            )}
        </p>
    );
}

/** A slim footer for signed-in areas: help and the legal links, nothing to distract from work. */
export function BackOfficeFooter({ helpUrl }: { helpUrl: string }) {
    const { brand, name } = usePage<SharedData>().props;
    const brandName = brand?.name ?? name ?? 'SoldSolo';
    const links = [
        { label: 'Help centre', href: helpUrl },
        { label: 'Privacy', href: '/privacy' },
        { label: 'Terms', href: '/terms' },
    ];

    return (
        <footer className="border-brand-line text-brand-muted border-t px-4 py-4 text-xs md:px-8">
            <div className="mx-auto flex max-w-[1400px] flex-wrap items-center justify-between gap-3">
                <p>
                    © {new Date().getFullYear()} {brandName}. Hosted in Australia.
                </p>
                <nav aria-label="Footer">
                    <ul className="flex flex-wrap gap-x-4 gap-y-1">
                        {links.map((link) => (
                            <li key={link.label}>
                                <a
                                    href={link.href}
                                    className="hover:text-brand-ink inline-flex min-h-6 items-center underline-offset-2 hover:underline"
                                >
                                    {link.label}
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>
            </div>
        </footer>
    );
}

/**
 * The shell for every back-office area: seller, buyer, agent, agency and platform admin.
 * Sidebar on large screens, slide-out menu on phones.
 */
export default function BackOfficeShell({ area, title, children, wide = false }: BackOfficeShellProps) {
    const page = usePage<SharedData>();
    const path = page.url;
    const [open, setOpen] = useState(false);
    const [celebrating, setCelebrating] = useState(false); // a recognition pop-up showed: today's tip stays a card
    const tourPending = path.split('?')[0] === `/${area}` && !((page.props.toursSeen as string[] | undefined) ?? []).includes(area);
    const helpUrl = `${page.props.brand?.platformUrl ?? ''}/help`;
    const copilotOff = Array.isArray(page.props.auth.toolsOff) && page.props.auth.toolsOff.includes('copilot'); // not on the plan (Sprint 38.2)

    // The menu counts refresh every minute while the page is on screen (Sprint 53.4), and straight away when you come
    // back to the tab, so a new lead's count is never a minute behind (Sprint 61.1, QA).
    useEffect(() => {
        if (area !== 'agency' && area !== 'agent' && area !== 'admin') return;
        const refresh = () => {
            if (document.visibilityState === 'visible') router.reload({ only: ['menuCounts'] });
        };
        const timer = window.setInterval(refresh, 60_000);
        document.addEventListener('visibilitychange', refresh);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', refresh);
        };
    }, [area]);

    return (
        <>
            <Head title={title} />
            <a
                href="#main"
                className="focus:bg-brand-ink sr-only z-50 focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:rounded-lg focus:px-4 focus:py-2 focus:text-white"
            >
                Skip to main content
            </a>
            <div className="bg-brand-cream text-brand-ink flex min-h-screen">
                <aside className="bg-brand-ink hidden w-64 shrink-0 lg:block" aria-label="Sidebar">
                    <div className="sticky top-0 h-[calc(100vh-var(--demo-banner,0px))] supports-[height:100dvh]:h-[calc(100dvh-var(--demo-banner,0px))]">
                        <SidebarContent area={area} path={path} />
                    </div>
                </aside>

                <div className="flex min-w-0 flex-1 flex-col">
                    <header className="border-brand-line flex items-center gap-3 border-b bg-white px-4 py-3 lg:hidden">
                        <Sheet open={open} onOpenChange={setOpen}>
                            <SheetTrigger asChild>
                                <button
                                    type="button"
                                    data-tour="menu"
                                    className="inline-flex size-11 items-center justify-center rounded-lg"
                                    aria-label="Open menu"
                                >
                                    <Menu className="size-6" aria-hidden="true" />
                                </button>
                            </SheetTrigger>
                            <SheetContent side="left" className="bg-brand-ink w-72 border-none p-0 text-white">
                                <SheetTitle className="sr-only">Menu</SheetTitle>
                                <SidebarContent area={area} path={path} onNavigate={() => setOpen(false)} />
                            </SheetContent>
                        </Sheet>
                        <Logo />
                        <div className="ml-auto flex items-center">
                            {isSearchArea(area) && <GlobalSearch area={area} compact />}
                            <NotificationBell unread={Number(page.props.notificationsUnread ?? 0)} compact />
                        </div>
                    </header>

                    <div className="border-brand-line sticky top-0 z-30 hidden items-center gap-3 border-b bg-white/90 px-8 py-3 backdrop-blur lg:flex">
                        <AreaLabel area={area} />
                        <div className="ml-auto flex items-center gap-1">
                            {(area === 'agent' || area === 'agency') && (
                                <span className="mr-1">
                                    <CreditsPill />
                                </span>
                            )}
                            {(area === 'agent' || area === 'agency') && <QuickAdd area={area} />}
                            {isSearchArea(area) && <GlobalSearch area={area} />}
                            <NotificationBell unread={Number(page.props.notificationsUnread ?? 0)} />
                            <a
                                href={helpUrl}
                                className="text-brand-muted hover:text-brand-ink inline-flex min-h-11 items-center gap-1.5 rounded-lg px-3 text-sm font-medium hover:bg-black/5"
                            >
                                <LifeBuoy className="size-[18px]" aria-hidden="true" />
                                Help
                            </a>
                        </div>
                    </div>
                    <SupportBanner />
                    {(area === 'agency' || area === 'agent') && <McsCardSlot area={area} />}
                    {(area === 'agent' || area === 'agency') && (
                        <div className="fixed bottom-4 left-4 z-40 lg:hidden">
                            <QuickAdd area={area} floating />
                        </div>
                    )}
                    <main
                        id="main"
                        tabIndex={-1}
                        data-tour="page"
                        className={`mx-auto w-full flex-1 px-4 pt-6 pb-24 md:px-8 ${wide ? 'max-w-none' : 'max-w-[1400px]'}`}
                    >
                        {(area === 'agent' || area === 'agency') && (
                            <>
                                {!tourPending && <RecognitionPopup area={area} onShown={() => setCelebrating(true)} />}
                                <CoachTip area={area} tourPending={celebrating || tourPending} />
                            </>
                        )}
                        {children}
                    </main>
                    <BackOfficeFooter helpUrl={helpUrl} />
                    <FeedbackButton />
                    {isTourArea(area) && (
                        <GuidedTour
                            tour={area}
                            seen={((page.props.toursSeen as string[] | undefined) ?? []).includes(area)}
                            autoStart={path.split('?')[0] === `/${area}`}
                        />
                    )}
                    {(area === 'agent' || area === 'agency') && !copilotOff && <CopilotPanel area={area} />}
                    {area === 'admin' && page.props.auth?.isSuperAdmin && <HqAskPanel />}
                </div>
            </div>
        </>
    );
}

/** Soldly support working in an agency's back office with its permission (Sprint 34.5): on every page. */
function SupportBanner() {
    const auth = usePage<SharedData>().props.auth as { support?: { agency: string | null; until: string } | null };
    if (!auth.support) return null;
    const until = new Date(auth.support.until).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' });

    return (
        <div
            role="status"
            className="bg-tone-orange-bg text-tone-orange-fg flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm md:px-8"
        >
            <span>
                You’re in {auth.support.agency}’s back office as Soldly support, until {until}. Only the move steps are open to you.
            </span>
            <button type="button" className="font-semibold underline" onClick={() => router.post('/support/leave')}>
                Leave
            </button>
        </div>
    );
}

/** Pinned below the menu in every back office (Sprint 35.1): ideas and problems, and What's new. */
function PinnedLinks({ area, path, onNavigate }: { area: 'seller'; path: string; onNavigate?: () => void }) {
    const auth = usePage<SharedData>().props.auth as { whatsNew?: number };
    const unread = auth.whatsNew ?? 0;
    const link = 'text-sidebar-foreground flex min-h-11 items-center gap-2 rounded-lg px-2.5 text-sm hover:bg-white/5 hover:text-white';

    return (
        <ul className="mt-2 flex shrink-0 flex-col gap-0.5 border-t border-[#23443a] pt-2" aria-label="Help us build">
            <li>
                <Link
                    href={`/${area}/ideas`}
                    onClick={onNavigate}
                    aria-current={path.startsWith(`/${area}/ideas`) ? 'page' : undefined}
                    className={link}
                >
                    Share an idea or report a problem
                </Link>
            </li>
            <li>
                <Link
                    href={`/${area}/whats-new`}
                    onClick={onNavigate}
                    aria-current={path.startsWith(`/${area}/whats-new`) ? 'page' : undefined}
                    className={link}
                >
                    What’s new
                    {unread > 0 && (
                        <span className="bg-tone-green-bg text-tone-green-fg rounded-full px-2 py-0.5 text-[11px] font-semibold">
                            {unread}
                            <span className="sr-only"> new</span>
                        </span>
                    )}
                </Link>
            </li>
        </ul>
    );
}
