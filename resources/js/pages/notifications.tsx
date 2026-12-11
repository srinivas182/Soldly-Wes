import { Link, router, usePage } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { ago, type InAppNotification } from '@/components/soldly/notification-bell';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';
import { type SharedData } from '@/types';

interface Props {
    notifications: InAppNotification[];
    unread: number;
    pagination: { current: number; last: number };
}

/** Every notification, newest first (Sprint 14.7). */
export default function Notifications({ notifications, unread, pagination }: Props) {
    const { areas } = usePage<SharedData>().props;
    const area = (areas[0]?.key ?? 'buyer') as AreaKey;

    return (
        <BackOfficeShell area={area} title="Notifications">
            <PageHeader
                title="Notifications"
                description={unread > 0 ? `${unread} unread` : 'You’re all caught up.'}
                actions={
                    unread > 0 ? (
                        <button
                            type="button"
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-4 text-sm font-medium"
                            onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}
                        >
                            Mark all as read
                        </button>
                    ) : undefined
                }
            />
            <FlashStatus />
            {notifications.length === 0 ? (
                <p>Nothing yet. New offers, buyers waiting, sale updates and anything else SoldSolo emails you will show here too.</p>
            ) : (
                <ul className="border-brand-line divide-brand-line divide-y rounded-2xl border bg-white">
                    {notifications.map((n) => (
                        <li key={n.id}>
                            <a href={`/notifications/${n.id}`} className={`hover:bg-brand-cream block px-4 py-3 ${n.read ? '' : 'bg-amber-50'}`}>
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <p className="font-semibold">
                                        {!n.read && <span className="sr-only">Unread: </span>}
                                        {n.title}
                                    </p>
                                    <span className="text-brand-muted text-xs">{ago(n.at)}</span>
                                </div>
                                {n.body && <p className="text-brand-muted mt-1 text-sm">{n.body}</p>}
                            </a>
                        </li>
                    ))}
                </ul>
            )}
            {pagination.last > 1 && (
                <nav aria-label="Pages" className="mt-4 flex justify-between text-sm">
                    {pagination.current > 1 ? (
                        <Link href={`/notifications?page=${pagination.current - 1}`} className="underline">
                            Newer
                        </Link>
                    ) : (
                        <span />
                    )}
                    <span>
                        Page {pagination.current} of {pagination.last}
                    </span>
                    {pagination.current < pagination.last ? (
                        <Link href={`/notifications?page=${pagination.current + 1}`} className="underline">
                            Older
                        </Link>
                    ) : (
                        <span />
                    )}
                </nav>
            )}
        </BackOfficeShell>
    );
}
