import { CopilotPanel } from '@/components/soldly/copilot';
import { GlobalSearch, type SearchArea } from '@/components/soldly/global-search';
import { GuidedTour, replayTour, type TourKey } from '@/components/soldly/guided-tour';
import { NotificationBell } from '@/components/soldly/notification-bell';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CircleHelp, LogOut, Menu } from 'lucide-react';
import { type ReactNode, useState } from 'react';

import { InitialsAvatar } from '@/components/soldly/initials-avatar';
import { Logo } from '@/components/soldly/logo';
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { areaBadge, type AreaKey, isCurrent, navigation } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface BackOfficeShellProps {
    area: AreaKey;
    title: string;
    children: ReactNode;
}

const isSearchArea = (area: AreaKey): area is SearchArea => area === 'agency' || area === 'agent' || area === 'seller';
const isTourArea = (area: AreaKey): area is TourKey => area === 'agency' || area === 'agent' || area === 'seller' || area === 'buyer';

function SidebarContent({ area, path, onNavigate }: { area: AreaKey; path: string; onNavigate?: () => void }) {
    const { auth, currentAgency, areas } = usePage<SharedData>().props;
    const badge = areaBadge[area];
    const otherAreas = areas.filter((a) => a.key !== area);

    return (
        <div className="flex h-full flex-col gap-1 px-4 py-5">
            <Link href={`/${area}`} className="mx-2 mb-5 flex items-center gap-2" onClick={onNavigate}>
                <Logo inverted />
                {badge && <span className="bg-tone-green-bg text-tone-green-fg rounded-full px-2 py-0.5 text-[10px] font-semibold">{badge}</span>}
            </Link>

            <nav aria-label="Main menu" data-tour="nav" className="flex-1 overflow-y-auto">
                {navigation[area].map((group, index) => (
                    <div key={group.title ?? index} className="mb-2">
                        {group.title && (
                            <p className="mx-2.5 mt-4 mb-1.5 text-[11px] font-semibold tracking-wider text-[#a9bdb4] uppercase">{group.title}</p>
                        )}
                        <ul className="flex flex-col gap-0.5">
                            {group.items.map((item) => {
                                const current = isCurrent(item.href, path);
                                const Icon = item.icon;

                                if (item.soon) {
                                    return (
                                        <li key={item.href}>
                                            <span
                                                className="flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm text-[#a9bdb4]"
                                                aria-disabled="true"
                                                title="Coming in a later release"
                                            >
                                                <Icon className="size-[18px]" aria-hidden="true" />
                                                {item.title}
                                                <span className="ml-auto rounded-full border border-[#3b5a50] px-1.5 text-[10px] font-medium">
                                                    Soon
                                                </span>
                                            </span>
                                        </li>
                                    );
                                }

                                return (
                                    <li key={item.href}>
                                        <Link
                                            href={item.href}
                                            onClick={onNavigate}
                                            aria-current={current ? 'page' : undefined}
                                            className={cn(
                                                'flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm transition-colors',
                                                current
                                                    ? 'bg-brand-green font-semibold text-white'
                                                    : 'text-sidebar-foreground hover:bg-white/5 hover:text-white',
                                            )}
                                        >
                                            <Icon className="size-[18px]" aria-hidden="true" />
                                            {item.title}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                ))}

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

            <div className="mt-auto flex items-center gap-2.5 border-t border-[#23443a] px-2 pt-3">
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

/**
 * The shell for every back-office area: seller, buyer, agent, agency and platform admin.
 * Sidebar on large screens, slide-out menu on phones.
 */
export default function BackOfficeShell({ area, title, children }: BackOfficeShellProps) {
    const page = usePage<SharedData>();
    const path = page.url;
    const [open, setOpen] = useState(false);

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
                    <div className="sticky top-0 h-screen">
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

                    <div className="hidden items-center justify-end gap-2 px-8 pt-4 lg:flex">
                        {isSearchArea(area) && <GlobalSearch area={area} />}
                        <NotificationBell unread={Number(page.props.notificationsUnread ?? 0)} />
                    </div>
                    <main id="main" tabIndex={-1} data-tour="page" className="flex-1 px-4 pt-6 pb-24 md:px-8 lg:pt-3">
                        {children}
                    </main>
                    {isTourArea(area) && (
                        <GuidedTour
                            tour={area}
                            seen={((page.props.toursSeen as string[] | undefined) ?? []).includes(area)}
                            autoStart={path.split('?')[0] === `/${area}`}
                        />
                    )}
                    {(area === 'agent' || area === 'agency') && <CopilotPanel area={area} />}
                </div>
            </div>
        </>
    );
}
