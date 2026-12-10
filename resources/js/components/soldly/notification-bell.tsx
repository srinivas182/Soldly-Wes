import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Link, router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useState } from 'react';

export interface InAppNotification {
    id: string;
    title: string;
    body: string | null;
    url: string | null;
    read: boolean;
    at: string | null;
}

export const ago = (iso: string | null) => {
    if (!iso) return '';
    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes} min ago`;
    if (minutes < 1440) return `${Math.round(minutes / 60)} h ago`;
    return new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' });
};

/** The notification bell (Sprint 14.7): unread count, the latest few, and a link to them all. */
export function NotificationBell({ unread, compact = false }: { unread: number; compact?: boolean }) {
    const [items, setItems] = useState<InAppNotification[] | null>(null);
    const [count, setCount] = useState(unread);
    const [error, setError] = useState(false);

    const load = async () => {
        setError(false);
        try {
            const response = await fetch('/notifications/latest', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const json = (await response.json()) as { unread: number; items: InAppNotification[] };
            setItems(json.items);
            setCount(json.unread);
        } catch {
            setError(true);
        }
    };

    return (
        <DropdownMenu onOpenChange={(open) => open && void load()}>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    data-tour="bell"
                    className={`relative inline-flex size-11 items-center justify-center rounded-full ${compact ? '' : 'border-brand-line border bg-white'}`}
                    aria-label={count > 0 ? `Notifications, ${count} unread` : 'Notifications'}
                >
                    <Bell className="size-5" aria-hidden="true" />
                    {count > 0 && (
                        <span
                            className="absolute -top-1 -right-1 min-w-5 rounded-full bg-red-600 px-1 text-center text-xs leading-5 font-semibold text-white"
                            aria-hidden="true"
                        >
                            {count > 99 ? '99+' : count}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80 p-0 sm:w-96">
                <div className="border-brand-line flex items-center justify-between border-b px-4 py-3">
                    <p className="font-semibold">Notifications</p>
                    {count > 0 && (
                        <button
                            type="button"
                            className="text-sm underline"
                            onClick={() =>
                                router.post(
                                    '/notifications/read-all',
                                    {},
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setCount(0);
                                            void load();
                                        },
                                    },
                                )
                            }
                        >
                            Mark all as read
                        </button>
                    )}
                </div>
                <div className="max-h-96 overflow-y-auto">
                    {error && <p className="p-4 text-sm">Couldn’t load notifications. Try again.</p>}
                    {items === null && !error && <p className="text-brand-muted p-4 text-sm">Loading…</p>}
                    {items !== null && items.length === 0 && (
                        <p className="p-4 text-sm">Nothing yet. New offers, buyers waiting and other updates will show here.</p>
                    )}
                    {items?.map((n) => (
                        <a
                            key={n.id}
                            href={`/notifications/${n.id}`}
                            className={`border-brand-line hover:bg-brand-cream block border-b px-4 py-3 ${n.read ? '' : 'bg-amber-50'}`}
                        >
                            <p className="text-sm font-semibold">
                                {!n.read && <span className="sr-only">Unread: </span>}
                                {n.title}
                            </p>
                            {n.body && <p className="text-brand-muted line-clamp-2 text-xs">{n.body}</p>}
                            <p className="text-brand-muted mt-1 text-xs">{ago(n.at)}</p>
                        </a>
                    ))}
                </div>
                <Link href="/notifications" className="block px-4 py-3 text-center text-sm font-semibold underline">
                    See all notifications
                </Link>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
